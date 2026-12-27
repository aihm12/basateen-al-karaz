<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['store.otp_driver' => 'authentica', 'services.authentica.api_key' => 'fake-secret']);
        Http::preventStrayRequests();
    }

    private function loginCustomer(): User
    {
        Http::fake(['*/send-otp' => Http::response(['success' => true]), '*/verify-otp' => Http::response(['status' => true])]);
        $this->postJson('/store-api/auth/send-otp', ['phone' => '+966500001234'])->assertStatus(202);
        $this->postJson('/store-api/auth/verify-otp', ['phone' => '+966500001234', 'code' => '123456'])
            ->assertOk()->assertJsonMissingPath('token')->assertJsonStructure(['user', 'csrf_token']);

        return User::where('phone', '+966500001234')->firstOrFail();
    }

    public function test_website_login_survives_new_request_without_bearer_and_logout_keeps_staff_session(): void
    {
        $staff = Staff::create(['name' => 'Manager', 'email' => 'manager@example.test', 'password' => 'testing-password', 'role' => 'manager', 'is_active' => true]);
        Auth::guard('staff')->login($staff);
        $user = $this->loginCustomer();
        Auth::forgetGuards();
        $this->getJson('/store-api/session')->assertOk()->assertJsonPath('user.id', $user->id)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/store-api/me')->assertOk()->assertJsonPath('id', $user->id);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/store-api/auth/logout')->assertNoContent();
        Auth::forgetGuards();
        $this->getJson('/store-api/me')->assertUnauthorized();
        $this->getJson('/store-api/session')->assertJsonPath('user', null);
        $this->assertAuthenticatedAs($staff, 'staff');
    }

    public function test_staff_session_cannot_read_customer_cart_and_disabled_customer_is_rejected(): void
    {
        $staff = Staff::create(['name' => 'Manager', 'email' => 'manager@example.test', 'password' => 'testing-password', 'role' => 'manager', 'is_active' => true]);
        $this->actingAs($staff, 'staff');
        $this->getJson('/store-api/cart')->assertUnauthorized();
        $user = $this->loginCustomer();
        $user->forceFill(['is_active' => false])->save();
        Auth::forgetGuards();
        $this->getJson('/store-api/cart')->assertForbidden();
        $this->getJson('/store-api/session')->assertJsonPath('user', null);
    }

    public function test_browser_mutations_require_csrf_and_cannot_send_sms_without_it(): void
    {
        $this->app->instance('env', 'local');
        Http::fake(['*/send-otp' => Http::response(['success' => true])]);
        $csrf = $this->getJson('/store-api/session')->assertOk()->json('csrf_token');
        $this->postJson('/store-api/auth/send-otp', ['phone' => '+966500001234'])->assertStatus(419);
        Http::assertNothingSent();
        $this->postJson('/store-api/auth/send-otp', ['phone' => '+966500001234'], ['X-CSRF-TOKEN' => $csrf])->assertStatus(202);
        Http::assertSentCount(1);
    }

    public function test_web_order_uses_existing_cart_and_payment_redirect_keeps_order_context(): void
    {
        $this->seed();
        config(['payments.enabled' => true, 'payments.secret_key' => 'sk_test_fake']);
        $this->loginCustomer();
        $this->postJson('/store-api/cart/items', ['branch_id' => 1, 'variant_id' => 2, 'quantity' => 2])->assertCreated();
        $id = $this->postJson('/store-api/orders', ['delivery_type' => 'pickup', 'payment_method' => 'moyasar'], ['Idempotency-Key' => 'website-payment-test'])->assertCreated()->json('data.id');
        $order = Order::findOrFail($id);
        $invoice = ['id' => 'website-invoice', 'url' => 'https://moyasar.com/invoices/test', 'amount' => 1500, 'currency' => 'SAR', 'description' => $order->order_number, 'status' => 'initiated'];
        Http::fake(['https://api.moyasar.com/v1/invoices' => Http::response($invoice)]);
        $this->postJson('/store-api/orders/'.$id.'/payment-session')->assertOk()->assertJsonPath('checkout_url', $invoice['url']);
        Http::assertSent(fn ($r) => $r['amount'] === 1500 && $r['success_url'] === route('payment.return', ['order' => $id, 'channel' => 'web']) && $r['back_url'] === $r['success_url']);
        $this->get('/payment/return?order='.$id.'&status=paid')->assertOk()->assertSee(route('shop', ['order' => $id]), false);
        $this->assertSame('pending', $order->fresh()->payment_status);
        $other = User::create(['phone' => '+966500009999', 'name' => 'Other']);
        Auth::guard('web')->login($other);
        Auth::forgetGuards();
        $this->getJson('/store-api/orders/'.$id)->assertNotFound();
    }

    public function test_payment_return_does_not_accept_an_external_destination(): void
    {
        $this->get('/payment/return?order=https://example.org&status=paid')->assertOk()
            ->assertSee(route('shop'), false)->assertDontSee('example.org');
    }

    public function test_mobile_token_cannot_replace_browser_session(): void
    {
        $customer = User::create(['name' => 'App customer', 'phone' => '+966500007777']);
        $token = $customer->createToken('mobile')->plainTextToken;
        $this->withToken($token)->getJson('/store-api/me')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('id', $customer->id);
        $this->postJson('/store-api/auth/firebase')->assertNotFound();
    }
}
