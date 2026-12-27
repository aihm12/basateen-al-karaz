<?php

namespace Tests\Feature;

use App\Models\BranchProductVariant;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OdooKeyStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class OdooStagingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_production_stages_the_reviewed_catalog_only_once_and_does_not_publish(): void
    {
        Http::preventStrayRequests();
        $branch = BranchProductVariant::firstOrFail()->branch_id;
        $before = Product::where('is_active', true)->count();
        $this->app->instance('env', 'production');
        config(['odoo.key_store' => 'database', 'odoo.company_id' => 1, 'odoo.warehouse_id' => 1,
            'odoo.branch_id' => $branch, 'odoo.quote_user_id' => 6, 'odoo.kg_categories' => []]);
        OdooKeyStore::locked(fn () => OdooKeyStore::save(['url' => 'https://najmsuhaill.odoo.com',
            'key' => 'test-only', 'database' => '', 'renewed' => now()->timestamp]));
        $this->artisan('odoo:stage-catalog')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseCount('odoo_product_links', 0);
        $products = [];
        foreach (json_decode(file_get_contents(database_path('odoo-store.json')), true) as $section) {
            foreach ($section['products'] as $id => $name) {
                $products[$id] = ['id' => $id, 'display_name' => $name, 'product_tmpl_id' => [$id, $name],
                    'type' => 'consu', 'image_1024' => false, 'uom_id' => [1, 'Units'], 'taxes_id' => [5],
                    'company_id' => false, 'currency_id' => [151, 'SAR'], 'lst_price' => 11.5, 'free_qty' => 0,
                    'is_storable' => false, 'write_date' => '2026-12-26 21:00:00'];
            }
        }
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/stock.warehouse/search_read' => Http::response([['id' => 1, 'name' => 'مستودع', 'company_id' => [1, 'الشركة']]]),
            '*/product.template/search_read' => Http::response([]),
            '*/product.product/search_read' => function ($r) use ($products) {
                $ids = collect($r['domain'])->first(fn ($d) => $d[0] === 'id')[2];

                return Http::response(array_values(array_intersect_key($products, array_flip($ids))));
            },
            '*/account.tax/search_read' => Http::response([['id' => 5, 'type_tax_use' => 'sale', 'amount_type' => 'percent', 'price_include' => true, 'amount' => 15]]),
        ]);
        $this->artisan('odoo:stage-catalog --apply')->assertSuccessful();
        $this->assertDatabaseCount('odoo_product_links', 56);
        $this->assertSame($before, Product::where('is_active', true)->count());
        $unit = fn ($id) => ProductVariant::findOrFail(DB::table('odoo_product_links')->where('remote_id', $id)->value('variant_id'))->name_ar;
        $this->assertSame('1 كيلو', $unit(115));
        $this->assertSame('وحدة', $unit(114));
        $sent = count(Http::recorded());
        $this->artisan('odoo:stage-catalog --apply')->assertSuccessful();
        Http::assertSentCount($sent);
        $this->assertDatabaseCount('odoo_product_links', 56);
        $this->app->instance('env', 'testing');
    }
}
