<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\BouquetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BouquetTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BouquetSeeder::class);
        Sanctum::actingAs(User::create(['name' => 'Test Customer', 'phone' => '+966500001203', 'phone_verified_at' => now()]));
    }

    private function payload(): array
    {
        return [
            'branch_id' => 1, 'quantity' => 2,
            'variant_id' => ProductVariant::where('sku', 'BK-BOUQUET-spiral-s')->firstOrFail()->id,
            'bouquet' => ['shape' => 'spiral', 'size' => 's', 'top' => 'card', 'occasion' => 'ملكة',
                'fruits' => ['mango', 'kiwi', 'cherry'], 'card' => 'ألف مبروك'],
        ];
    }

    public function test_bouquet_prices_and_details_survive_the_normal_checkout(): void
    {
        $this->seed(BouquetSeeder::class);
        $variants = ProductVariant::where('sku', 'like', 'BK-BOUQUET-%')->get();
        $this->assertCount(12, $variants);
        $this->assertEquals([150, 250, 400], $variants->pluck('price')->unique()->values()->all());
        $this->getJson('/store-api/products/'.$variants->first()->product_id)->assertOk()->assertJsonCount(12, 'data.variants');
        $this->getJson('/api/products/'.$variants->first()->product_id)->assertNotFound();
        $data = $this->payload();
        $cart = $this->postJson('/api/cart/items', $data + ['unit_price' => 1])->assertCreated()
            ->assertJsonPath('subtotal', '300.00')->assertJsonPath('data.items.0.bouquet.summary', 'مانجو، كيوي، كرز · كرت · «ألف مبروك» · ملكة');
        $id = $cart->json('data.items.0.id');
        $this->patchJson('/api/cart/items/'.$id, ['quantity' => 1])->assertOk()->assertJsonPath('subtotal', '150.00');
        $this->postJson('/api/orders', ['delivery_type' => 'pickup', 'payment_method' => 'cash'], ['Idempotency-Key' => 'test-bouquet-01'])
            ->assertCreated()->assertJsonPath('data.items.0.bouquet.card', 'ألف مبروك')
            ->assertJsonPath('data.items.0.bouquet.fruits', $data['bouquet']['fruits'])
            ->assertJsonPath('data.items.0.unit_price', '150.00');
    }

    public function test_invalid_shapes_limits_and_cart_injection_are_rejected(): void
    {
        $data = $this->payload();
        foreach ([['size' => 'l'], ['shape' => 'tower'], ['fruits' => ['apple']], ['fruits' => ['kiwi', 'kiwi']],
            ['fruits' => ['mango', 'cherry', 'orange', 'kiwi', 'melon']], ['top' => 'invalid'], ['card' => ''],
            ['card' => str_repeat('a', 33)], ['summary' => 'injected'], ['occasion' => 'invalid']] as $change) {
            $this->postJson('/api/cart/items', array_replace($data, ['bouquet' => $change + $data['bouquet']]))->assertUnprocessable();
        }
        $this->postJson('/api/cart/items', array_diff_key($data, ['bouquet' => null]))->assertUnprocessable();
        $data['variant_id'] = ProductVariant::where('sku', 'BK-DEMO-2-01')->firstOrFail()->id;
        $this->postJson('/api/cart/items', $data)->assertUnprocessable();
        $this->assertDatabaseCount('cart_items',0);
    }
}
