<?php

namespace Tests\Feature;

use App\Models\BranchProductVariant;
use App\Models\Category;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Staff;
use App\Models\User;
use App\Services\OdooException;
use App\Services\OdooQuotation;
use App\Services\OdooSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OdooSyncTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private array $row;

    private int $branch;

    private Staff $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['odoo.url' => 'https://company.example.test', 'odoo.key' => 'test-only', 'odoo.database' => 'sample',
            'odoo.company_id' => 3, 'odoo.warehouse_id' => 9, 'odoo.branch_id' => $this->branch = BranchProductVariant::firstOrFail()->branch_id,
            'odoo.send_quotes' => false, 'odoo.partner_id' => 0]);
        $this->manager = Staff::factory()->create()->fresh();
        $this->actingAs($this->manager, 'staff');
        $this->row = ['id' => 91, 'display_name' => 'خوخ', 'default_code' => false, 'product_tmpl_id' => [70, 'خوخ'], 'type' => 'consu', 'image_1024' => false,
            'uom_id' => [1, 'Units'], 'taxes_id' => [5], 'company_id' => false, 'currency_id' => [151, 'SAR'], 'lst_price' => 10, 'free_qty' => 0, 'is_storable' => false];
        $this->row['write_date'] = '2026-12-26 21:00:00';
        Http::preventStrayRequests();
        Http::fake([
            '*/product.template/search_read' => fn () => Http::response([['id' => 70, 'write_date' => hash('sha256', json_encode($this->row['image_1024']))]]),
            '*/stock.warehouse/search_read' => Http::response([['id' => 9, 'name' => 'مستودع', 'company_id' => [3, 'الشركة']]]),
            '*/product.product/search_read' => fn () => Http::response([$this->row]),
            '*/account.tax/search_read' => Http::response([['id' => 5, 'type_tax_use' => 'sale', 'amount_type' => 'percent', 'price_include' => true, 'amount' => 15]]),
        ]);
    }

    private function add(): ProductVariant
    {
        app(OdooSync::class)->run($this->branch, 9, [91 => ['name' => 'خوخ', 'category' => Category::firstOrFail()->id]]);

        return ProductVariant::findOrFail(DB::table('odoo_product_links')->value('variant_id'));
    }

    private function order(ProductVariant $v): Order
    {
        $order = Order::create(['branch_id' => $this->branch, 'user_id' => User::create(['phone' => '+966500000123', 'name' => 'عميل تجريبي'])->id,
            'order_number' => 'BK-TEST', 'status' => 'confirmed', 'payment_method' => 'cash', 'delivery_type' => 'pickup', 'subtotal' => 30,
            'discount' => 1, 'tax' => 3.78, 'total' => 29, 'idempotency_key' => 'sample-order', 'request_hash' => 'test']);
        $order->items()->create(['product_id' => $v->product_id, 'variant_id' => $v->id, 'product_name' => 'خوخ', 'variant_name' => 'وحدة', 'quantity' => 3,
            'unit_price' => 10, 'total_price' => 30, 'tax_rate' => 15, 'tax' => 3.78, 'stock_reserved' => true]);

        return $order->refresh();
    }

    public function test_a_mixed_order_cannot_be_partially_exported_without_a_bouquet_link(): void
    {
        $order = $this->order($this->add());
        $this->seed(\Database\Seeders\BouquetSeeder::class);
        $variant = ProductVariant::where('sku', 'BK-BOUQUET-box-s')->firstOrFail();
        $order->items()->create([
            'product_id' => $variant->product_id, 'variant_id' => $variant->id,
            'product_name' => $variant->product->name_ar, 'variant_name' => $variant->name_ar,
            'quantity' => 1, 'unit_price' => 150, 'total_price' => 150, 'tax_rate' => 15, 'tax' => 19.57,
            'bouquet' => ['summary' => 'مانجو، كيوي · كرت · «مبروك»'],
        ]);
        $order->update(['subtotal' => 180, 'total' => 179, 'tax' => 23.35]);
        config(['odoo.send_quotes' => true, 'odoo.partner_id' => 13]);
        $service = app(OdooQuotation::class);
        $review = $service->review($order->fresh());
        $this->assertStringContainsString('باقة فواكه', implode(' ', $review['errors']));
        $this->assertStringContainsString('مانجو، كيوي', collect($review['values']['order_line'])->last()[2]['name']);
        try {
            $service->approve($order, $this->manager, $review['token']);
            $this->fail('The unlinked line must block the whole quotation.');
        } catch (OdooException $e) {
            $this->assertDatabaseCount('odoo_quotations', 0);
        }
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/sale.order/create'));
    }

    public function test_manager_selects_only_reviewed_goods_and_refresh_does_not_duplicate(): void
    {
        $page = $this->post('/admin/odoo/preview', ['branch' => $this->branch, 'warehouse' => 9])->assertOk()->assertSee('خوخ');
        $body = ['sections' => [91 => Category::first()->id], 'confirm' => 1, 'token' => $page->viewData('token')];
        $this->post('/admin/odoo/add', array_replace($body, ['sections' => [7 => 1]]))->assertSessionHasErrors();
        $this->post('/admin/odoo/add', $body)->assertRedirect('/admin/odoo')->assertSessionHas('success');
        $this->post('/admin/odoo/add', $body)->assertSessionHasErrors();
        $v = ProductVariant::findOrFail(DB::table('odoo_product_links')->value('variant_id'));
        $this->assertFalse($v->product->is_active);
        $this->assertSame('وحدة', $v->name_ar);
        $this->assertNull(BranchProductVariant::where('product_variant_id', $v->id)->firstOrFail()->stock_quantity);
        $this->get('/admin/odoo')->assertOk()->assertSee('خوخ')->assertSee('مسودة');
        $this->post('/admin/odoo/preview', ['branch' => $this->branch, 'warehouse' => 9])->assertSee('مرتبط بالمعرّف');
        $this->row['lst_price'] = 12.5;
        $this->post('/admin/odoo/refresh', ['branch' => $this->branch, 'warehouse' => 9])->assertSessionHas('success');
        $this->assertDatabaseCount('odoo_product_links', 1);
        $this->assertSame('12.50', $v->fresh()->price);
        $this->assertFalse($v->product->fresh()->is_active);
    }

    public function test_odoo_image_takes_priority_and_invalid_or_removed_images_keep_a_fallback(): void
    {
        $disk = Storage::fake('catalog_test');
        config(['filesystems.catalog_disk' => 'catalog_test']);
        $v = $this->add();
        $product = $v->product;
        $product->update(['main_image' => '/images/original.jpg']);
        $this->row['image_1024'] = ['content' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1kAAAAASUVORK5CYII=', 'size' => 68];
        $this->artisan('odoo:refresh')->assertSuccessful();
        $photo = $product->fresh()->main_image;
        $this->assertStringContainsString('/odoo-', $photo);
        $disk->assertExists('catalog/'.basename($photo));
        $this->artisan('odoo:refresh')->assertSuccessful();
        $this->assertCount(2, $product->images()->get());
        $this->assertCount(2, Http::recorded(fn (Request $r) => in_array('image_1024', $r['fields'] ?? [], true)));
        $this->row['image_1024'] = base64_encode('<svg/>');
        $this->row['lst_price'] = 16;
        $this->artisan('odoo:refresh')->assertFailed();
        $this->assertSame('16.00', $v->fresh()->price);
        $this->assertSame($photo, $product->fresh()->main_image);
        $this->row['image_1024'] = false;
        $this->artisan('odoo:refresh')->assertSuccessful();
        $this->assertSame('/images/original.jpg', $product->fresh()->main_image);
    }

    public function test_kilogram_maps_one_to_one_in_approved_sections_and_preserves_the_actual_remote_unit(): void
    {
        config(['odoo.kg_categories' => [Category::firstOrFail()->id]]);
        $v = $this->add();
        $this->assertSame('1 كيلو', $v->name_ar);
        $this->assertSame('kg', $v->weight_unit);
        $this->assertSame('1.000', $v->weight);
        $order = $this->order($v);
        $order->items()->update(['variant_name' => $v->name_ar]);
        $lines = app(OdooQuotation::class)->review($order)['values']['order_line'];
        $this->assertSame(1, $lines[0][2]['product_uom_id']);
        $this->assertSame(3, collect($lines)->sum(fn ($l) => $l[2]['product_uom_qty']));
        $this->assertStringContainsString('1 كيلو', $lines[0][2]['name']);
        config(['odoo.kg_categories' => []]);
        $this->artisan('odoo:refresh')->assertSuccessful();
        $this->assertSame('وحدة', $v->fresh()->name_ar);
    }

    public function test_new_items_preview_limits_scope_without_publishing(): void
    {
        config(['odoo.new_after' => 90]);
        $this->post('/admin/odoo/preview', ['branch' => $this->branch, 'warehouse' => 9, 'new_only' => '1'])->assertOk()->assertSee('خوخ');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'product.product/search_read')
            && in_array(['id', '>', 90], $request['domain'], true) && in_array(['type', '=', 'consu'], $request['domain'], true));
        $this->assertDatabaseCount('odoo_product_links', 0);
        $this->add();
        $this->row['id'] = 92;
        app(OdooSync::class)->run($this->branch, 9, [92 => ['name' => 'خوخ', 'category' => Category::firstOrFail()->id]]);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'product.product/search_read')
            && in_array(['id', 'not in', [91]], $request['domain'], true));
        $this->assertDatabaseCount('odoo_product_links', 2);
    }

    public function test_stock_reservations_are_not_reintroduced_and_changes_to_units_suspend_sale(): void
    {
        $this->row['is_storable'] = true;
        $this->row['free_qty'] = 10.5;
        $v = $this->add();
        $this->order($v);
        $this->artisan('odoo:refresh')->assertSuccessful();
        $this->artisan('odoo:refresh')->assertSuccessful();
        $this->assertDatabaseHas('branch_product_variants', ['product_variant_id' => $v->id, 'stock_quantity' => 7]);
        $this->row['uom_id'] = [6, 'kg'];
        $this->row['lst_price'] = 42;
        $this->artisan('odoo:refresh')->assertFailed();
        $this->assertSame('10.00', $v->fresh()->price);
        $this->assertDatabaseHas('branch_product_variants', ['product_variant_id' => $v->id, 'is_available' => false]);
    }

    public function test_unapproved_service_or_currency_cannot_enter_catalog(): void
    {
        foreach (['currency_id' => [2, 'USD'], 'type' => 'service', 'company_id' => [4, 'other'], 'display_name' => 'غسيل'] as $key => $bad) {
            $old = $this->row[$key];
            $this->row[$key] = $bad;
            try {
                $this->add();
                $this->fail('unexpected product');
            } catch (OdooException) {
            }
            $this->row[$key] = $old;
        }
        $this->assertDatabaseCount('odoo_product_links', 0);
        $order = $this->order($this->add());
        $this->actingAs(Staff::factory()->create(['role' => 'staff']), 'staff');
        foreach (['/admin/odoo/add', '/admin/odoo/refresh', '/admin/orders/'.$order->id.'/odoo'] as $url) {
            $this->post($url)->assertForbidden();
        }
    }

    public function test_disabled_orders_and_missing_approval_cannot_reach_odoo(): void
    {
        $order = $this->order($this->add());
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('الإرسال الفعلي معطّل')->assertDontSee('إنشاء مسودة عرض السعر');
        $url = '/admin/orders/'.$order->id.'/odoo';
        $token = app(OdooQuotation::class)->review($order)['token'];
        $this->post($url, ['token' => $token, 'approval' => 1])->assertSessionHasErrors();
        config(['odoo.send_quotes' => true, 'odoo.partner_id' => 22]);
        $this->post($url, ['token' => $token])->assertSessionHasErrors();
        $this->post($url, ['token' => $token, 'approval' => 1])->assertSessionHasErrors();
        $order->update(['status' => 'cancelled']);
        $this->post($url, ['token' => app(OdooQuotation::class)->review($order)['token'], 'approval' => 1])->assertSessionHasErrors();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sale.order'));
        $this->assertDatabaseCount('odoo_quotations', 0);
    }

    private function simulate(bool $timeout): void
    {
        config(['odoo.send_quotes' => true, 'odoo.partner_id' => 22, 'odoo.partner_name' => 'Store']);
        $order = $this->order($this->add());
        Http::fake([
            '*/res.partner/search_read' => Http::response([['id' => 22, 'name' => 'Store']]),
            '*/sale.order/search_read' => Http::sequence()->push([])->push([['id' => 144, 'state' => 'draft', 'amount_total' => 29, 'amount_tax' => 3.78, 'currency_id' => [151, 'SAR'], 'partner_id' => [22, 'Store'], 'warehouse_id' => [9, 'WH']]]),
            '*/sale.order/create' => $timeout ? Http::failedConnection() : Http::response([144]),
        ]);
        $page = $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('إنشاء مسودة عرض السعر');
        $body = ['token' => $page->viewData('quotation')['token'], 'approval' => 1];
        $url = '/admin/orders/'.$order->id.'/odoo';
        $response = $this->post($url, $body);
        if ($timeout) {
            $response->assertSessionHasErrors();
        } else {
            $response->assertSessionHas('success');
        }
        $this->post($url, $body)->assertSessionHasErrors();
        $this->assertDatabaseHas('odoo_quotations', ['order_id' => $order->id, 'status' => $timeout ? 'review' : 'draft']);
        $this->assertSame('confirmed', $order->fresh()->status);
        if (! $timeout) {
            $requests = Http::recorded(fn (Request $r) => str_ends_with($r->url(), 'sale.order/create'));
            $this->assertCount(1, $requests);
            $values = $requests->first()[0]->data()['vals_list'][0];
            $this->assertSame(29.0, array_sum(array_map(fn ($line) => $line[2]['price_unit'] * $line[2]['product_uom_qty'], $values['order_line'])));
            $this->assertSame(91, $values['order_line'][0][2]['product_id']);
            $this->assertStringNotContainsString('966500000123', json_encode($values));
        }
    }

    public function test_confirmation_creates_exactly_one_draft_without_personal_data(): void
    {
        $this->simulate(false);
    }

    public function test_only_a_denied_creation_can_be_approved_again_but_a_denied_read_blocks_duplicates(): void
    {
        config(['odoo.send_quotes' => true, 'odoo.partner_id' => 22]);
        $order = $this->order($this->add());
        $forbidden = ['name' => 'odoo.exceptions.AccessError'];
        Http::fake([
            '*/res.partner/search_read' => Http::response([['id' => 22]]),
            '*/sale.order/search_read' => Http::sequence()->push([])->push([])->push($forbidden, 403),
            '*/sale.order/create' => Http::sequence()->push($forbidden, 403)->push([99]),
        ]);
        $page = '/admin/orders/'.$order->id;
        $post = fn ($token) => $this->post($page.'/odoo', ['token' => $token, 'approval' => 1])->assertSessionHasErrors();
        $token = $this->get($page)->viewData('quotation')['token'];
        $post($token);
        $this->assertDatabaseHas('odoo_quotations', ['order_id' => $order->id, 'status' => 'denied']);
        $post($token);
        $fresh = $this->get($page)->assertSee('رفض Odoo إنشاء المسودة')->viewData('quotation');
        $this->assertNotSame($fresh['token'], $token);
        $post($fresh['token']);
        $this->assertDatabaseHas('odoo_quotations', ['order_id' => $order->id, 'status' => 'review', 'remote_id' => 99]);
        $post($fresh['token']);
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_ends_with($r->url(), 'sale.order/create')));
    }

    public function test_wrong_cashier_key_cannot_claim_or_submit_an_order(): void
    {
        config(['odoo.send_quotes' => true, 'odoo.partner_id' => 22, 'odoo.quote_user_id' => 6]);
        Http::fake(['*/res.users/context_get' => Http::response(['uid' => 5])]);
        $order = $this->order($this->add());
        $token = app(OdooQuotation::class)->review($order)['token'];
        $this->post('/admin/orders/'.$order->id.'/odoo', ['approval' => 1, 'token' => $token])->assertSessionHasErrors();
        $this->assertDatabaseCount('odoo_quotations', 0);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sale.order'));
    }

    public function test_uncertain_result_blocks_repeated_submission(): void
    {
        $this->simulate(true);
    }
}
