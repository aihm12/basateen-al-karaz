<?php

namespace Tests\Feature;

use App\Models\Staff;
use App\Services\OdooClient;
use App\Services\OdooKeyRotation;
use App\Services\OdooKeyStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OdooKeyRotationTest extends TestCase
{
    use RefreshDatabase;

    private const NEXT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa_oak';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        config(['odoo.url' => null, 'odoo.database' => null, 'odoo.key' => null,
            'odoo.quote_user_id' => 6, 'odoo.rotate_keys' => true, 'cache.default' => 'array']);
        $this->app->instance('env', 'local');
        $this->travelTo(now()->parse('2027-01-18 03:00:00', 'Asia/Riyadh'));
        $this->seedKey();
    }

    private function seedKey(array $extra = []): void
    {
        OdooKeyStore::locked(fn () => OdooKeyStore::save($extra + [
            'url' => 'https://najmsuhaill.odoo.com', 'database' => '', 'key' => 'manual-test-token',
        ]));
    }

    public function test_reads_expiry_early_without_generating_or_exposing_a_key(): void
    {
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/res.users.apikeys/search_read' => Http::response([['id' => 2, 'expiration_date' => '2027-01-25 00:00:01']]),
        ]);
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame('2027-01-18 03:00', OdooKeyRotation::status()['due']);
        $this->actingAs(Staff::factory()->create(['role' => 'manager']), 'staff')
            ->get('/admin/odoo')->assertOk()->assertSee('التجديد التلقائي')->assertSee('2027-01-25 03:00')
            ->assertDontSee('manual-test-token');
    }

    public function test_renews_at_seven_days_with_verified_user_and_expires_manual_key_naturally(): void
    {
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/res.users.apikeys/search_read' => Http::sequence()
                ->push([['id' => 2, 'expiration_date' => '2027-01-25 00:00:00']])
                ->push([['id' => 3, 'expiration_date' => '2027-02-17 00:00:00']]),
            '*/res.users.apikeys/generate' => Http::response(json_encode(self::NEXT)),
            '*/product.product/search_read' => Http::response([['id' => 3]]),
        ]);
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        $this->assertSame(self::NEXT, OdooKeyStore::read()['key']);
        $this->assertArrayNotHasKey('previous', OdooKeyStore::read());
        $this->assertStringNotContainsString(self::NEXT, Storage::disk('local')->get(OdooClient::LOCAL_FILE));
        $this->artisan('odoo:rotate-key --initialize')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/generate')
            && $r['scope'] === 'rpc' && $r['key'] === 'manual-test-token' && $r['expiration_date'] === '2027-02-17');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/product.product/search_read')
            && $r->hasHeader('Authorization', 'Bearer '.self::NEXT));
        Http::assertSentCount(7);
    }

    public function test_retries_existing_candidate_after_outage_then_retires_only_the_old_managed_key(): void
    {
        $this->seedKey(['expires' => now()->addDays(4)->timestamp, 'renewed' => now()->subDays(26)->timestamp]);
        Http::fake([
            '*/res.users/context_get' => Http::sequence()->push(['uid' => 6])->pushStatus(503)->whenEmpty(Http::response(['uid' => 6])),
            '*/res.users.apikeys/generate' => Http::sequence()->push(json_encode(self::NEXT)),
            '*/res.users.apikeys/search_read' => Http::response([['id' => 3, 'expiration_date' => '2027-02-17 00:00:00']]),
            '*/product.product/search_read' => Http::response([]),
            '*/res.users.apikeys/revoke' => Http::response('null'),
        ]);
        $this->artisan('odoo:rotate-key')->assertFailed();
        $this->assertSame('manual-test-token', OdooKeyStore::read()['key']);
        $this->assertNotNull(OdooKeyRotation::status()['warning']);
        $this->travel(1)->hour();
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        $this->assertNull(OdooKeyRotation::status()['warning']);
        $this->assertSame(self::NEXT, OdooKeyStore::read()['key']);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/revoke'));
        $this->travel(24)->hours();
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/revoke') && $r['key'] === 'manual-test-token'
            && $r->hasHeader('Authorization', 'Bearer '.self::NEXT));
        $this->assertArrayNotHasKey('previous', OdooKeyStore::read());
    }

    public function test_mismatched_candidate_cannot_replace_the_working_credentials(): void
    {
        $this->seedKey(['expires' => now()->addDays(2)->timestamp]);
        Http::fake([
            '*/res.users/context_get' => Http::sequence()->push(['uid' => 6])->push(['uid' => 5]),
            '*/res.users.apikeys/generate' => Http::response(json_encode(self::NEXT)),
        ]);
        $this->artisan('odoo:rotate-key')->assertFailed();
        $this->assertSame('manual-test-token', OdooKeyStore::read()['key']);
        $this->actingAs(Staff::factory()->create(['role' => 'manager']), 'staff')
            ->get('/admin/odoo')->assertOk()->assertSee('يحتاج متابعة')->assertDontSee(self::NEXT);
        $this->actingAs(Staff::factory()->create(['role' => 'staff']), 'staff')
            ->get('/admin/orders')->assertDontSee('مفتاح ربط أودو');
    }

    public function test_uncertain_generation_is_not_repeated_when_a_record_exists(): void
    {
        $this->seedKey(['expires' => now()->addDays(1)->timestamp]);
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/res.users.apikeys/generate' => Http::response(['message' => 'private details'], 503),
            '*/res.users.apikeys/search_read' => Http::response([['id' => 5, 'expiration_date' => '2027-02-17 00:00:00']]),
        ]);
        $this->artisan('odoo:rotate-key')->assertFailed();
        $this->travel(2)->hours();
        $this->artisan('odoo:rotate-key')->assertFailed();
        $this->assertSame('manual-test-token', OdooKeyStore::read()['key']);
        $this->assertStringNotContainsString('private details', OdooKeyRotation::status()['warning']);
        Http::assertSentCount(4);
    }

    public function test_saved_candidate_can_recover_after_the_old_key_expires(): void
    {
        $this->seedKey(['expires' => now()->subHour()->timestamp,
            'pending' => ['key' => self::NEXT, 'name' => 'Basateen Store outage']]);
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/res.users.apikeys/search_read' => Http::response([['id' => 3, 'expiration_date' => '2027-02-11 00:00:00']]),
            '*/product.product/search_read' => Http::response([]),
        ]);
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        $this->assertSame(self::NEXT, OdooKeyStore::read()['key']);
        Http::assertNotSent(fn ($r) => ! $r->hasHeader('Authorization', 'Bearer '.self::NEXT));
        Http::assertSentCount(3);
    }

    public function test_denied_generation_can_retry_once_odoo_recovers(): void
    {
        $this->seedKey(['expires' => now()->addDays(5)->timestamp]);
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/res.users.apikeys/generate' => Http::sequence()->pushStatus(403)->push(json_encode(self::NEXT)),
            '*/res.users.apikeys/search_read' => Http::sequence()->push([])->push([['id' => 5, 'expiration_date' => '2027-02-17 00:00:00']]),
            '*/product.product/search_read' => Http::response([]),
        ]);
        $this->artisan('odoo:rotate-key')->assertFailed();
        $this->assertSame('manual-test-token', OdooKeyStore::read()['key']);
        $this->assertStringContainsString('الصلاحية', OdooKeyRotation::status()['warning']);
        $this->travel(1)->hour();
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        $this->assertSame(self::NEXT, OdooKeyStore::read()['key']);
        $this->assertNull(OdooKeyRotation::status()['warning']);
    }

    public function test_production_provisions_a_distinct_encrypted_key_and_survives_removal_of_bootstrap_secret(): void
    {
        $this->app->instance('env', 'production');
        config(['odoo.key_store' => 'database', 'odoo.bootstrap_key' => 'provision-only']);
        $this->assertFalse(app(OdooClient::class)->configured());
        $this->artisan('odoo:rotate-key')->assertFailed();
        Http::assertNothingSent();
        Http::fake([
            '*/res.users/context_get' => Http::response(['uid' => 6]),
            '*/res.users.apikeys/generate' => Http::sequence()->push(json_encode(self::NEXT)),
            '*/res.users.apikeys/search_read' => Http::response([['id' => 3, 'expiration_date' => '2027-02-17 00:00:00']]),
            '*/product.product/search_read' => Http::response([]),
        ]);
        $this->artisan('odoo:rotate-key --initialize')->assertSuccessful();
        $cipher = DB::table('odoo_credentials')->sole()->ciphertext;
        $this->assertStringNotContainsString(self::NEXT, $cipher);
        $this->assertStringNotContainsString('provision-only', json_encode(OdooKeyStore::read()));
        config(['odoo.bootstrap_key' => null]);
        $this->artisan('odoo:rotate-key')->assertSuccessful();
        $this->assertSame(6, app(OdooClient::class)->check());
        $this->assertTrue(Http::recorded()->last()[0]->hasHeader('Authorization', 'Bearer '.self::NEXT));
        $this->app->instance('env', 'local');
        $this->assertSame('manual-test-token', OdooKeyStore::read()['key']);
    }

    public function test_database_failure_never_overwrites_or_falls_back_to_a_provisioning_key(): void
    {
        $this->app->instance('env', 'production');
        config(['odoo.key_store' => 'database', 'odoo.bootstrap_key' => 'provision-only', 'odoo.key' => 'env-fallback']);
        DB::table('odoo_credentials')->insert(['connection' => 'basateen-store', 'ciphertext' => 'broken']);
        $this->artisan('odoo:rotate-key --initialize')->assertFailed();
        $this->assertSame('broken', DB::table('odoo_credentials')->sole()->ciphertext);
        $this->assertFalse(app(OdooClient::class)->configured());
        $this->assertNotNull(OdooKeyRotation::status()['warning']);
        Http::assertNothingSent();
    }

    public function test_disabled_env_override_and_concurrent_run_do_not_send_requests(): void
    {
        $lock = Cache::lock('odoo:local-credentials', 300);
        $lock->get();
        $this->artisan('odoo:rotate-key')->assertFailed();
        $lock->release();
        config(['odoo.key' => 'from-env']);
        $this->artisan('odoo:rotate-key')->assertFailed();
        config(['odoo.key' => null, 'odoo.rotate_keys' => false]);
        $this->artisan('odoo:rotate-key')->assertFailed();
        Http::assertNothingSent();
    }
}
