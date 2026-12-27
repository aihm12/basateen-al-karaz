<?php

namespace Tests\Feature;

use App\Models\BranchProductVariant;
use App\Models\ProductVariant;
use App\Models\Staff;
use App\Services\OdooClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OdooTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['odoo.url' => 'https://company.example.test/', 'odoo.key' => 'test-only-key', 'odoo.database' => 'sample', 'odoo.company_id' => 3, 'odoo.branch_id' => 0, 'odoo.warehouse_id' => 0]);
    }

    public function test_local_setup_encrypts_verified_settings_and_does_not_replace_them_on_failure(): void
    {
        Storage::fake('local');
        Http::fake(['*/res.users/context_get' => Http::sequence()->push(['uid' => 55])->push([], 401)->push(['uid' => 55])]);
        config(['odoo.url' => null, 'odoo.database' => null, 'odoo.key' => null]);
        $this->artisan('odoo:connect')->assertFailed();
        $this->app->instance('env', 'local');
        $run = fn (string $key) => $this->artisan('odoo:connect')
            ->expectsQuestion('Odoo HTTPS origin (e.g. https://company.odoo.com)', 'https://shop.example.test')
            ->expectsQuestion('Database name (optional)', 'db-test')
            ->expectsConfirmation('Check the key with https://shop.example.test and save locally only on success?', 'yes')
            ->expectsQuestion('Odoo API key (hidden)', $key);
        $run('test-secret-1')->assertSuccessful();
        $encrypted = Storage::disk('local')->get(OdooClient::LOCAL_FILE);
        $this->assertNotEmpty($encrypted);
        $this->assertStringNotContainsString('test-secret-1', $encrypted);
        $run('bad-test-key')->assertFailed();
        $this->assertSame($encrypted, Storage::disk('local')->get(OdooClient::LOCAL_FILE));
        $this->assertSame(55, app(OdooClient::class)->check());
        $this->assertTrue(Http::recorded()->last()[0]->hasHeader('Authorization', 'Bearer test-secret-1'));
        $this->app->instance('env', 'testing');
        $this->assertFalse(app(OdooClient::class)->configured());
    }

    public function test_store_key_replacement_requires_the_selected_user_and_preserves_the_existing_key_on_mismatch(): void
    {
        Storage::fake('local');
        $this->app->instance('env', 'local');
        config(['odoo.url' => null, 'odoo.database' => null, 'odoo.key' => null, 'odoo.quote_user_id' => 6]);
        $old = Crypt::encryptString(json_encode(['url' => 'https://najmsuhaill.odoo.com', 'key' => 'old', 'database' => '']));
        Storage::disk('local')->put(OdooClient::LOCAL_FILE, $old);
        Http::fake(['*/res.users/context_get' => Http::sequence()->push(['uid' => 5])->push(['uid' => 6])]);
        $run = fn () => $this->artisan('odoo:connect --replace-store-key')
            ->expectsConfirmation('Check the key with https://najmsuhaill.odoo.com and save locally only on success?', 'yes')
            ->expectsQuestion('Odoo API key (hidden)', 'replacement');
        $run()->assertFailed();
        $this->assertSame($old, Storage::disk('local')->get(OdooClient::LOCAL_FILE));
        $run()->assertSuccessful();
        $this->assertSame('replacement', json_decode(Crypt::decryptString(Storage::disk('local')->get(OdooClient::LOCAL_FILE)), true)['key']);
        $this->app->instance('env', 'testing');
    }

    public function test_permission_and_missing_configuration_do_not_trigger_requests(): void
    {
        Http::fake();
        $this->get('/admin/odoo')->assertRedirect('/admin/login');
        $this->actingAs(Staff::factory()->create(['role' => 'staff']), 'staff');
        $this->post('/admin/odoo/check')->assertForbidden();
        $this->post('/admin/odoo/preview')->assertForbidden();
        $this->flushSession();
        $this->actingAs(Staff::factory()->create(), 'staff');
        config(['odoo.url' => 'http://company.example.test']);
        $this->get('/admin/odoo')->assertOk()->assertSee('بانتظار إعداد الاتصال')->assertDontSee('test-only-key');
        $this->post('/admin/odoo/check')->assertRedirect('/admin/odoo')->assertSessionHasErrors();
        config(['odoo.url' => 'https://company.example.test', 'odoo.key' => '']);
        $this->artisan('odoo:check')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_connection_sends_json_object_and_restricts_warehouse_to_company(): void
    {
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 77]),
            '*/stock.warehouse/search_read' => Http::response([$this->warehouse()]),
        ]);
        $this->seed();
        $this->actingAs(Staff::factory()->create(), 'staff');
        $this->post('/admin/odoo/check')->assertOk()->assertSee('نجح الاتصال')->assertSee('المستودع الأول')->assertDontSee('test-only-key');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://company.example.test/json/2/res.users/context_get'
            && $r->method() === 'POST' && $r->body() === '{}' && $r->hasHeader('Authorization', 'Bearer test-only-key')
            && $r->hasHeader('X-Odoo-Database', 'sample') && $r->hasHeader('Content-Type', 'application/json'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'stock.warehouse/search_read')
            && $r->data()['context']['allowed_company_ids'] === [3]);
    }

    private function warehouse(): array
    {
        return ['id' => 9, 'company_id' => [3, 'شركة الاختبار'], 'name' => 'المستودع الأول'];
    }

    public function test_preview_matches_variant_sku_not_name_and_never_changes_stock_or_price(): void
    {
        $this->seed();
        $variant = ProductVariant::firstOrFail();
        $stock = BranchProductVariant::where('product_variant_id', $variant->id)->firstOrFail();
        $rows = [];
        foreach ([$variant->sku, 'DUP', 'NEW', false] as $i => $sku) {
            $rows[] = ['id' => 10 + $i, 'type' => 'consu', 'display_name' => 'صنف تجريبي', 'default_code' => $sku, 'currency_id' => [1, 'SAR'], 'uom_id' => [1, 'علبة'], 'free_qty' => 4.5, 'is_storable' => true, 'lst_price' => 123.45];
        }
        $refs = [['id' => 10, 'default_code' => $variant->sku], ['id' => 11, 'default_code' => 'DUP'], ['id' => 12, 'default_code' => 'NEW'], ['id' => 75, 'default_code' => 'DUP']];
        Http::fake([
            '*/stock.warehouse/search_read' => Http::response([$this->warehouse()]),
            '*/product.product/search_read' => Http::sequence()->push($rows)->push($refs),
        ]);
        $this->actingAs(Staff::factory()->create(), 'staff');
        $this->post('/admin/odoo/preview', ['branch' => $stock->branch_id, 'warehouse' => 9])
            ->assertOk()->assertSee($variant->product->name_ar)->assertSee('123.45 SAR')->assertSee('4.5 علبة')
            ->assertSee('تطابق الرمز')->assertSee('رمز مكرر')->assertSee('غير موجود في المتجر')->assertSee('بدون رمز');
        $this->assertSame($variant->price, $variant->fresh()->price);
        $this->assertSame($stock->stock_quantity, $stock->fresh()->stock_quantity);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/json/2/product.product/search_read')
            && $r->data()['context'] === ['allowed_company_ids' => [3], 'warehouse_id' => 9]
            && in_array('free_qty', $r->data()['fields']));
    }

    public function test_missing_warehouse_model_allows_price_preview_without_quantities(): void
    {
        $this->seed();
        $branchId = BranchProductVariant::firstOrFail()->branch_id;
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 77]),
            '*/stock.warehouse/search_read' => Http::response([
                'name' => 'werkzeug.exceptions.NotFound', 'message' => "the model 'stock.warehouse' does not exist", 'debug' => 'test-only-key',
            ], 404),
            '*/product.product/search_read' => Http::response([[
                'id' => 10, 'type' => 'consu', 'display_name' => 'عنصر تجريبي', 'default_code' => false, 'currency_id' => [1, 'SAR'], 'uom_id' => [1, 'كيلو'], 'lst_price' => 22.5,
            ]]),
        ]);
        $this->actingAs(Staff::factory()->create(), 'staff');
        $this->post('/admin/odoo/check')->assertOk()->assertSee('نموذج المستودعات غير موجود')->assertDontSee('test-only-key')->assertSee('الأصناف والأسعار فقط');
        $this->post('/admin/odoo/preview', ['branch' => $branchId, 'warehouse' => 0])->assertOk()
            ->assertSee('22.5 SAR')->assertSee('سلعة')->assertSee('كيلو')->assertSee('بدون رمز')->assertDontSee('المتاح في المستودع')->assertDontSee('مخزون الفرع');
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'product.product/search_read')
            && $r->data()['context'] === ['allowed_company_ids' => [3]]
            && in_array(['company_id', 'in', [false, 3]], $r->data()['domain'], true)
            && ! in_array('free_qty', $r->data()['fields']));
    }

    public function test_fixed_warehouse_cannot_be_bypassed_and_server_errors_are_not_masked(): void
    {
        $this->seed();
        $branchId = BranchProductVariant::firstOrFail()->branch_id;
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 77]),
            '*/stock.warehouse/search_read' => Http::sequence()->push([], 500)->push([], 403)->push([$this->warehouse()]),
        ]);
        $this->actingAs(Staff::factory()->create(), 'staff');
        $this->post('/admin/odoo/check')->assertRedirect('/admin/odoo')->assertSessionHasErrors();
        config(['odoo.warehouse_id' => 9]);
        $this->post('/admin/odoo/check')->assertRedirect('/admin/odoo')->assertSessionHasErrors();
        $this->post('/admin/odoo/preview', ['branch' => $branchId, 'warehouse' => 0])->assertRedirect('/admin/odoo')->assertSessionHasErrors();
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), 'product.product/search_read'));
    }

    public function test_warehouse_not_in_scope_never_requests_catalog(): void
    {
        $this->seed();
        Http::fake(['*/stock.warehouse/search_read' => Http::response([$this->warehouse()])]);
        $this->actingAs(Staff::factory()->create(), 'staff');
        $branchId = BranchProductVariant::firstOrFail()->branch_id;
        $this->post('/admin/odoo/preview', ['branch' => $branchId, 'warehouse' => 500])->assertRedirect('/admin/odoo')->assertSessionHasErrors();
        Http::assertSentCount(1);
    }

    public function test_errors_and_redirects_do_not_expose_secrets_or_retry_requests(): void
    {
        Http::fake(['*/res.users/context_get' => Http::sequence()
            ->push(['debug' => 'test-only-key'], 403)
            ->push([], 302, ['Location' => 'https://other.example.test'])
            ->pushFailedConnection()]);
        $this->actingAs(Staff::factory()->create(), 'staff');
        foreach (['الصلاحية', 'HTTP 302', 'تعذر الاتصال'] as $message) {
            $this->followingRedirects()->post('/admin/odoo/check')->assertOk()->assertSee($message)->assertDontSee('test-only-key');
        }
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'other.example.test'));
    }
}
