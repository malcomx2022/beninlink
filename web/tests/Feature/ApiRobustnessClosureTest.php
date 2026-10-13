<?php

namespace Tests\Feature;

use App\Models\Backend\FedaPayTransaction;
use App\Models\Backend\Merchant;
use App\Models\Backend\Wallet;
use App\Services\Payments\FedaPayGateway;
use App\Support\DateRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

class ApiRobustnessClosureTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;
    use \Tests\Concerns\MountsTenantRoutes;

    private const KEY = 'robustness-test-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        config(['rxcourier.api_key' => self::KEY]);
        Cache::flush();
        Sanctum::actingAs(Merchant::firstOrFail()->user, ['merchant']);
    }

    public function test_dates_accept_a_day_and_an_ordered_range_without_losing_end_of_day(): void
    {
        $this->assertSame(['2026-10-13 00:00:00', '2026-10-13 23:59:59'], DateRange::parse('2026-10-13'));
        $this->assertSame(['2026-10-12 00:00:00', '2026-10-13 23:59:59'], DateRange::parse('2026-10-12 To 2026-10-13'));
        $this->assertNull(DateRange::parse(null));
        $this->getJson('/api/v10/wallet/history?date=2026-10-13', ['apiKey' => self::KEY])->assertOk();
        $this->getJson('/api/v10/dashboard/filter?date=2026-10-13', ['apiKey' => self::KEY])->assertOk();
        $this->postJson('/api/v10/account-transaction/filter', ['date' => '2026-10-13'], ['apiKey' => self::KEY])->assertOk();
    }

    public function test_invalid_dates_are_validation_errors_on_all_three_real_routes(): void
    {
        foreach (['not-a-date', '2026-02-30', '2026-10-14 To 2026-10-13', '2026-10-13 To', ['2026-10-13']] as $date) {
            $query = http_build_query(['date' => $date]);
            $this->getJson('/api/v10/wallet/history?' . $query, ['apiKey' => self::KEY])->assertStatus(422);
            $this->getJson('/api/v10/dashboard/filter?' . $query, ['apiKey' => self::KEY])->assertStatus(422);
            $this->postJson('/api/v10/account-transaction/filter', ['date' => $date], ['apiKey' => self::KEY])->assertStatus(422);
        }
    }

    public function test_the_sixth_fedapay_initiation_creates_no_transaction_and_changes_no_balance(): void
    {
        $merchant = Merchant::firstOrFail();
        $balance = $merchant->wallet_balance;
        $this->mock(FedaPayGateway::class, function ($mock) {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('initialize')->times(5)->andReturnUsing(fn ($payload) => [
                'success' => true, 'provider_transaction_id' => $payload['reference'], 'payment_url' => 'https://checkout.example.test/pay',
            ]);
        });
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v10/fedapay/initiate', ['amount' => 5000], ['apiKey' => self::KEY])->assertOk();
        }
        $this->postJson('/api/v10/fedapay/initiate', ['amount' => 5000], ['apiKey' => self::KEY])->assertStatus(429)
            ->assertHeader('Retry-After')->assertJsonPath('success', false)->assertJsonPath('data', []);
        $this->assertSame(5, Wallet::where('source', 'FedaPay')->count());
        $this->assertSame(5, FedaPayTransaction::count());
        $this->assertSame($balance, $merchant->fresh()->wallet_balance);
    }

    public function test_company_rate_limit_is_separate_from_user_and_company_isolation_is_preserved(): void
    {
        $this->mountTenantRoutes();
        $limiter = RateLimiter::limiter('fedapay-initiate');
        $request = \Illuminate\Http\Request::create('/api/v10/fedapay/initiate', 'POST');
        $request->setUserResolver(fn () => Merchant::firstOrFail()->user);
        $limits = $limiter($request);
        $this->assertSame(5, $limits[0]->maxAttempts);
        $this->assertSame(30, $limits[1]->maxAttempts);
        $this->assertNotSame($limits[0]->key, $limits[1]->key);
        $other = Merchant::firstOrFail()->user->replicate();
        $other->id = 7000;
        $other->company_id = 7000;
        $request->setUserResolver(fn () => $other);
        $otherLimits = $limiter($request);
        $this->assertNotSame($limits[1]->key, $otherLimits[1]->key);

        $routes = collect(Route::getRoutes()->getRoutes());
        foreach (['api/v10/fedapay/initiate', 'my-wallet/recharge/fedapay'] as $uri) {
            $route = $routes->first(fn ($r) => $r->uri() === $uri || str_ends_with($r->uri(), $uri));
            $this->assertNotNull($route, $uri);
            $this->assertContains('throttle:fedapay-initiate', $route->gatherMiddleware());
        }
        $webhook = $routes->first(fn ($r) => $r->uri() === 'fedapay/webhook');
        $this->assertNotContains('throttle:fedapay-initiate', $webhook->gatherMiddleware());
    }

    public function test_thirty_company_initiations_cannot_be_bypassed_by_switching_accounts(): void
    {
        $merchant = Merchant::firstOrFail();
        $this->mock(FedaPayGateway::class, function ($mock) {
            $mock->shouldReceive('isEnabled')->andReturn(true);
            $mock->shouldReceive('initialize')->times(30)->andReturnUsing(fn ($payload) => [
                'success' => true, 'provider_transaction_id' => $payload['reference'], 'payment_url' => 'https://checkout.example.test/pay',
            ]);
        });

        foreach (range(1, 7) as $account) {
            $user = $merchant->user->replicate();
            $user->email = 'fedapay-limit-' . $account . '@example.test';
            $user->mobile = '2290197000' . str_pad((string) $account, 3, '0', STR_PAD_LEFT);
            $user->unique_id = 'LIMIT-' . $account;
            $user->save();
            $newMerchant = $merchant->replicate();
            $newMerchant->user_id = $user->id;
            $newMerchant->merchant_unique_id = 'M-LIMIT-' . $account;
            $newMerchant->save();
            Sanctum::actingAs($user, ['merchant']);

            foreach (range(1, $account === 7 ? 1 : 5) as $attempt) {
                $this->postJson('/api/v10/fedapay/initiate', ['amount' => 5000], ['apiKey' => self::KEY])
                    ->assertStatus($account === 7 ? 429 : 200);
            }
        }
        $this->assertSame(30, FedaPayTransaction::count());
        $this->assertSame(30, Wallet::where('source', 'FedaPay')->count());
    }

    public function test_generic_api_throttle_preserves_the_french_envelope(): void
    {
        foreach (range(1, 60) as $i) {
            $this->getJson('/api/v10/profile', ['apiKey' => self::KEY])->assertOk();
        }
        $response = $this->getJson('/api/v10/profile', ['apiKey' => self::KEY])->assertStatus(429)
            ->assertJsonPath('success', false)->assertJsonPath('data', []);
        $this->assertStringContainsString('Trop de tentatives', $response->json('message'));
    }
}
