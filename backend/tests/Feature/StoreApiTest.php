<?php

namespace Tests\Feature;

use App\Models\BranchProductVariant;
use App\Services\DeliveryHours;
use App\Models\OtpChallenge;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\FoodicsIntegration;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreApiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function customer(string $phone = '+966500000001'): User
    {
        $user = User::create(['name' => 'Test Customer', 'phone' => $phone, 'phone_verified_at' => now()]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function addTomatoes(int $quantity = 2)
    {
        return $this->postJson('/api/cart/items', ['branch_id' => 1, 'variant_id' => ProductVariant::where('sku', 'BK-DEMO-2-01')->value('id'), 'quantity' => $quantity]);
    }

    private function checkout(string $key = 'test-order-0001', array $extra = [])
    {
        return $this->postJson('/api/orders', array_merge(['delivery_type' => 'pickup', 'payment_method' => 'cash'], $extra), ['Idempotency-Key' => $key]);
    }

    public function test_hiding_products_hides_empty_sections_but_preserves_their_records(): void
    {
        $product = Product::where('sku', 'BK-DEMO-1')->firstOrFail();
        Product::where('category_id', $product->category_id)->update(['is_active' => false]);
        $this->getJson('/api/products/'.$product->id)->assertNotFound();
        $this->getJson('/api/products?category_id='.$product->category_id)->assertJsonCount(0, 'data');
        $this->getJson('/api/categories')->assertJsonMissing(['id' => $product->category_id]);
        $product->refresh()->update(['is_active' => true]);
        $this->getJson('/api/categories')->assertJsonFragment(['id' => $product->category_id]);
    }

    public function test_catalog_and_seed_are_complete_and_repeatable(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(6, 'data');
        $this->getJson('/api/products')->assertOk()->assertJsonCount(6, 'data');
        $this->getJson('/api/products/1')->assertOk()->assertJsonCount(2, 'data.variants')->assertJsonCount(1, 'data.option_groups');
        $this->getJson('/api/products?search=Mango')->assertJsonCount(1, 'data');
        $this->getJson('/api/products?per_page=500')->assertUnprocessable();
        Product::find(1)->update(['is_active' => false]);
        $this->getJson('/api/products/1')->assertNotFound();
    }

    public function test_private_routes_require_authentication(): void
    {
        $this->getJson('/api/cart')->assertUnauthorized();
        $this->checkout()->assertUnauthorized();
    }

    public function test_otp_issues_real_token_and_prevents_replay_and_revokes_logout(): void
    {
        $phone = '+966500000010';
        $code = $this->postJson('/api/auth/send-otp', compact('phone'))->assertStatus(202)->json('development_code');
        $this->assertNotSame($code, OtpChallenge::first()->code_hash);
        $token = $this->postJson('/api/auth/verify-otp', compact('phone', 'code'))->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('phone', $phone);
        $this->postJson('/api/auth/verify-otp', compact('phone', 'code'))->assertUnprocessable();
        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_otp_wrong_attempt_is_persisted_and_expired_code_fails(): void
    {
        OtpChallenge::create(['phone' => '+966500000011', 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(5)]);
        $this->postJson('/api/auth/verify-otp', ['phone' => '+966500000011', 'code' => '654321'])->assertUnprocessable();
        $this->assertSame(1, OtpChallenge::first()->attempts);
        OtpChallenge::first()->update(['expires_at' => now()->subMinute()]);
        $this->postJson('/api/auth/verify-otp', ['phone' => '+966500000011', 'code' => '123456'])->assertUnprocessable();
    }

    public function test_otp_rate_limit_and_local_provider_fails_closed_in_production(): void
    {
        $this->postJson('/api/auth/send-otp', ['phone' => '+966500000012'])->assertStatus(202);
        $this->postJson('/api/auth/send-otp', ['phone' => '+966500000012'])->assertStatus(429);
        $this->app->instance('env', 'production');
        $this->postJson('/api/auth/send-otp', ['phone' => '+966500000013'])->assertStatus(503)->assertJsonMissingPath('development_code');
    }

    public function test_required_duplicate_and_foreign_options_are_rejected(): void
    {
        $this->customer();
        $base = ['branch_id' => 1, 'variant_id' => 1, 'quantity' => 1];
        $this->postJson('/api/cart/items', $base)->assertUnprocessable();
        $this->postJson('/api/cart/items', $base + ['option_value_ids' => [1, 1]])->assertUnprocessable();
        $this->postJson('/api/cart/items', $base + ['option_value_ids' => [4]])->assertUnprocessable();
        $this->postJson('/api/cart/items', $base + ['option_value_ids' => [1], 'unit_price' => '0.01'])->assertCreated()->assertJsonPath('subtotal', '24.95');
    }

    public function test_cart_update_delete_and_ownership(): void
    {
        $first = $this->customer();
        $id = $this->addTomatoes()->assertCreated()->json('data.items.0.id');
        $this->patchJson('/api/cart/items/'.$id, ['quantity' => 3])->assertOk()->assertJsonPath('subtotal', '22.50');
        $this->customer('+966500000002');
        $this->deleteJson('/api/cart/items/'.$id)->assertNotFound();
        Sanctum::actingAs($first);
        $this->deleteJson('/api/cart/items/'.$id)->assertNoContent();
        $this->getJson('/api/cart')->assertJsonPath('subtotal', '0.00');
    }

    public function test_checkout_reprices_and_snapshots_and_is_idempotent(): void
    {
        $this->customer();
        $this->addTomatoes()->assertCreated();
        ProductVariant::where('sku', 'BK-DEMO-2-01')->update(['price' => '9.00']);
        $first = $this->checkout()->assertCreated()->assertJsonPath('data.total', '18.00')->assertJsonPath('data.payment_status', 'pending')->json('data');
        $this->checkout()->assertCreated()->assertJsonPath('data.id', $first['id']);
        $this->checkout('test-order-0001', ['customer_notes' => 'changed'])->assertStatus(409);
        ProductVariant::where('sku', 'BK-DEMO-2-01')->update(['price' => '20.00']);
        $this->getJson('/api/orders/'.$first['id'])->assertOk()->assertJsonPath('data.items.0.unit_price', '9.00');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertDatabaseHas('integration_logs', ['provider' => 'foodics', 'status' => 'deferred']);
    }

    public function test_order_privacy_and_empty_cart(): void
    {
        $this->customer();
        $this->checkout()->assertUnprocessable();
        $this->addTomatoes();
        $id = $this->checkout()->assertCreated()->json('data.id');
        $this->customer('+966500000002');
        $this->getJson('/api/orders/'.$id)->assertNotFound();
        $this->getJson('/api/orders')->assertJsonCount(0, 'data');
    }

    public function test_coupon_discount_and_per_customer_limit(): void
    {
        $this->customer();
        $this->addTomatoes(10);
        $this->checkout('coupon-order-1', ['coupon_code' => 'WELCOME20'])->assertCreated()->assertJsonPath('data.discount', '15.00')->assertJsonPath('data.total', '60.00')->assertJsonPath('data.tax', '7.83');
        $this->addTomatoes(10);
        $this->checkout('coupon-order-2', ['coupon_code' => 'WELCOME20'])->assertUnprocessable();
    }

    public function test_finite_stock_checks_aggregate_cart_and_checkout(): void
    {
        $this->customer();
        BranchProductVariant::where('product_variant_id', 2)->update(['stock_quantity' => 3]);
        $this->addTomatoes(2)->assertCreated();
        $this->addTomatoes(2)->assertUnprocessable();
        $this->checkout()->assertCreated();
        $this->assertDatabaseHas('branch_product_variants', ['product_variant_id' => 2, 'stock_quantity' => 1]);
    }

    public function test_immediate_delivery_saves_pin_without_a_slot_and_retries_after_closing(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 00:59:59', 'Asia/Riyadh'));
        $this->customer();
        $address = ['label' => 'Home', 'district' => 'حي تجريبي', 'street' => 'Street', 'delivery_zone_id' => 1];
        $this->postJson('/api/addresses', $address + ['latitude' => 24.7])->assertUnprocessable();
        $id = $this->postJson('/api/addresses', $address + ['latitude' => 24.7123456, 'longitude' => 46.7654321])->assertCreated()->json('data.id');
        $this->addTomatoes(8);
        $details = ['delivery_type' => 'delivery', 'address_id' => $id];
        $this->checkout('old-schedule', $details + ['delivery_date' => '2026-12-29', 'delivery_slot_id' => 2])->assertUnprocessable();
        $order = $this->checkout('delivery-order-1', $details)->assertCreated()
            ->assertJsonPath('data.delivery_fee', '10.00')->assertJsonPath('data.total', '70.00')
            ->assertJsonPath('data.address_snapshot.street', 'Street')
            ->assertJsonPath('data.delivery_date', null)->assertJsonPath('data.delivery_slot_id', null);
        $this->assertSame(24.7123456, (float) $order->json('data.address_snapshot.latitude'));
        $this->assertSame(46.7654321, (float) $order->json('data.address_snapshot.longitude'));
        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 01:00:00', 'Asia/Riyadh'));
        $this->checkout('delivery-order-1', $details)->assertCreated()->assertJsonPath('data.id', $order->json('data.id'));
        $this->addTomatoes(8);
        $this->checkout('delivery-order-2', $details)->assertUnprocessable()->assertJsonValidationErrors('delivery_type');
        $this->checkout('pickup-closed')->assertCreated();
        $this->assertDatabaseCount('deliveries', 1);
    }

    private function enableRiyadh(): array
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 12:00:00', 'Asia/Riyadh'));
        $p = ['free_km'=>2, 'near_km'=>5, 'near_fee'=>7, 'far_km'=>10, 'far_fee'=>12,
            'extra_fee'=>1, 'minimum'=>50, 'free_above'=>150, 'max_km'=>null];
        \App\Models\Branch::findOrFail(1)->update(['latitude'=>24.801834, 'longitude'=>46.5929671, 'delivery_pricing'=>$p]);

        return $p;
    }

    public function test_distance_bands_use_raw_meters_and_minimum_after_coupon(): void
    {
        $p = $this->enableRiyadh();
        foreach ([[0,0],[2000,0],[2000.01,700],[5000,700],[5000.01,1200],[10000,1200],[10000.01,1300],[11000,1300],[11000.01,1400]] as [$meters,$fee]) {
            $this->assertSame($fee, \App\Services\RiyadhDelivery::fee($p, $meters, 5000));
        }
        $this->assertSame(0, \App\Services\RiyadhDelivery::fee($p, 25000, 15000));
        $this->customer();
        $point = ['branch_id'=>1, 'latitude'=>24.801834, 'longitude'=>46.5929671];
        $this->postJson('/api/delivery/location', $point)->assertOk()->assertJsonPath('data.district', 'حي الملقا')->assertJsonPath('data.delivery_fee','0.00');
        $id = $this->postJson('/api/addresses', $point + ['label'=>'Home','street'=>'test'])->assertCreated()->json('data.id');
        $this->addTomatoes(8);
        $this->postJson('/api/delivery/quote',['address_id'=>$id,'coupon_code'=>'WELCOME20'])->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->postJson('/api/delivery/quote',['address_id'=>$id])->assertOk()->assertJsonPath('data.total','60.00');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_distance_quote_is_checked_again_on_submission(): void
    {
        $this->enableRiyadh();
        $this->customer();
        $address = ['branch_id'=>1,'label'=>'Home','street'=>'test'];
        $this->postJson('/api/addresses', $address)->assertUnprocessable();
        $this->postJson('/api/addresses', $address + ['latitude'=>24.19,'longitude'=>47.3])->assertUnprocessable();
        $id = $this->postJson('/api/addresses', $address + ['latitude'=>24.7136,'longitude'=>46.6753,'district'=>'wrong'])->assertCreated()
            ->assertJsonPath('data.district','حي الورود')->json('data.id');
        $this->addTomatoes(10);
        $q = $this->postJson('/api/delivery/quote',['address_id'=>$id, 'coupon_code'=>'WELCOME20'])->assertOk()->assertJsonPath('data.discount','15.00')->json('data');
        $this->assertGreaterThan(10000,$q['distance_m']);
        $this->assertGreaterThan(12,(float)$q['delivery_fee']);
        $data = ['delivery_type'=>'delivery', 'address_id'=>$id, 'coupon_code'=>'WELCOME20', 'expected_total'=>$q['total']];
        $this->checkout('wrongfee1', $data + ['expected_fee'=>'0.00'])->assertUnprocessable()->assertJsonValidationErrors('expected_fee');
        $this->assertDatabaseCount('orders', 0);
        $this->checkout('rightfee1', $data + ['expected_fee'=>$q['delivery_fee']])->assertCreated()
            ->assertJsonPath('data.total',$q['total'])->assertJsonPath('data.delivery_fee',$q['delivery_fee'])
            ->assertJsonPath('data.address_snapshot.distance_m',$q['distance_m']);
    }

    public function test_coverage_precedes_free_shipping(): void
    {
        $p = $this->enableRiyadh();
        $p['max_km'] = 5;
        \App\Models\Branch::findOrFail(1)->update(['delivery_pricing'=>$p]);
        $this->customer();
        $this->postJson('/api/delivery/location',['branch_id'=>1,'latitude'=>24.7136,'longitude'=>46.6753])->assertUnprocessable();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Services\RiyadhDelivery::fee($p, 5001, 20000);
    }

    public function test_saudi_delivery_hours_and_branch_status_are_consistent(): void
    {
        foreach (['00:00:00'=>true, '00:59:59'=>true, '01:00:00'=>false, '06:59:59'=>false, '07:00:00'=>true, '23:59:59'=>true] as $time=>$open) {
            $this->travelTo(\Carbon\Carbon::parse('2026-12-28 '.$time, 'Asia/Riyadh')->utc());
            $this->assertSame($open, DeliveryHours::status()['open']);
            $this->assertGreaterThan(0, DeliveryHours::status()['seconds_to_change']);
            $this->getJson('/api/branches')->assertOk()->assertJsonPath('data.0.immediate_delivery.open', $open);
        }
    }

    public function test_delivery_cannot_use_other_customers_address(): void
    {
        $first = $this->customer();
        $address = $first->addresses()->create(['label' => 'Home', 'district' => 'حي تجريبي', 'street' => 'Street', 'delivery_zone_id' => 1]);
        $this->customer('+966500000002');
        $this->addTomatoes(8);
        $this->checkout('foreign-address', ['delivery_type' => 'delivery', 'address_id' => $address->id])->assertNotFound();
    }

    public function test_integration_failure_rolls_back_order_payment_stock_and_cart(): void
    {
        $this->customer();
        BranchProductVariant::where('product_variant_id', 2)->update(['stock_quantity' => 10]);
        $this->addTomatoes(2);
        $this->mock(FoodicsIntegration::class)->shouldReceive('queueOrder')->once()->andThrow(new \RuntimeException('Simulated outbox failure'));
        $this->checkout()->assertStatus(500);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('branch_product_variants', ['product_variant_id' => 2, 'stock_quantity' => 10]);
    }

    public function test_disabled_customer_cannot_use_existing_token(): void
    {
        $user = $this->customer();
        $user->forceFill(['is_active' => false])->save();
        $this->getJson('/api/cart')->assertForbidden();
    }
}
