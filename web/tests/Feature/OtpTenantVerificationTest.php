<?php

namespace Tests\Feature;

use App\Enums\Status;
use App\Enums\UserType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/** S137/S145 : un code d'inscription ne connecte qu'un marchand actif de son transporteur. */
class OtpTenantVerificationTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;

    private const PHONE = '2290197010999';
    private const CODE = 54321;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        config(['rxcourier.api_key' => 'cle-otp-test']);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    private function company(): int
    {
        return DB::table('general_settings')->insertGetId(['name' => 'Transporteur OTP fictif', 'status' => Status::ACTIVE]);
    }

    private function account(int $company, array $attributes = []): User
    {
        return User::forceCreate($attributes + [
            'company_id' => $company, 'name' => 'PME OTP fictive',
            'email' => null, 'mobile' => self::PHONE, 'otp' => self::CODE,
            'user_type' => UserType::MERCHANT, 'status' => Status::ACTIVE,
            'verification_status' => Status::INACTIVE, 'permissions' => [],
        ]);
    }

    private function verify(array $extra = [])
    {
        return $this->postJson('/api/v10/otp-verification', $extra + [
            'mobile' => self::PHONE, 'otp' => self::CODE,
        ], ['apiKey' => 'cle-otp-test']);
    }

    public function test_default_company_code_is_consumed_once_and_issues_one_merchant_token(): void
    {
        $account = $this->account(1);
        $this->verify()->assertOk()->assertJsonPath('data.user.id', $account->id);
        $this->assertSame(['merchant'], $account->tokens()->firstOrFail()->abilities);
        $this->assertNull($account->fresh()->otp);
        $this->assertNull($account->fresh()->otp_expires_at);
        $this->verify()->assertUnauthorized()->assertJsonPath('success', false);
        $this->assertSame(1, $account->tokens()->count());
    }

    public function test_a_code_of_another_company_is_not_consumed_by_the_default_site(): void
    {
        $company = $this->company();
        $account = $this->account($company);
        // Le corps ne décide jamais du transporteur.
        $this->verify(['company_id' => $company])->assertUnauthorized();
        $this->assertSame(self::CODE, $account->fresh()->otp);
        $this->assertSame(Status::INACTIVE, (int) $account->fresh()->verification_status);
        $this->assertSame(0, $account->tokens()->count());
        $this->assertGuest();
    }

    public function test_duplicate_phone_connects_the_exact_account_validated_in_the_current_tenant(): void
    {
        // L'homonyme est écrit en premier : la recherche nue de l'ancien contrôleur le connectait.
        $foreign = $this->account(1, ['otp' => 11111]);
        $company = $this->company();
        $account = $this->account($company);
        config(['tenancy.bootstrappers' => []]);
        tenancy()->initialize(new Tenant(['id' => 'otp-site-fictif', 'company_id' => $company]));

        $this->verify()->assertOk()->assertJsonPath('data.user.id', $account->id);
        $this->assertAuthenticatedAs($account);
        $this->assertSame(1, $account->tokens()->count());
        $this->assertSame(0, $foreign->tokens()->count());
        $this->assertSame(11111, $foreign->fresh()->otp);
        $this->verify()->assertUnauthorized();
        $this->assertSame(1, $account->tokens()->count());
    }

    public function test_a_back_office_or_courier_code_does_not_open_a_merchant_session_or_trigger_a_resend(): void
    {
        foreach ([UserType::ADMIN, UserType::DELIVERYMAN] as $type) {
            $account = $this->account(1, ['user_type' => $type]);
            $this->verify()->assertUnauthorized();
            $this->assertSame(self::CODE, $account->fresh()->otp);
            $this->assertSame(0, $account->tokens()->count());
            $this->postJson('/api/v10/resend-otp', ['mobile' => self::PHONE], ['apiKey' => 'cle-otp-test'])->assertUnprocessable();
            $this->assertSame(self::CODE, $account->fresh()->otp);
            $account->delete();
        }
        $this->assertGuest();
    }

    public function test_a_disabled_merchant_keeps_its_code_and_receives_no_access(): void
    {
        $account = $this->account(1, ['status' => Status::INACTIVE]);
        $this->verify()->assertUnauthorized();
        $this->assertSame(self::CODE, $account->fresh()->otp);
        $this->assertSame(0, $account->tokens()->count());
        $this->assertGuest();
    }
}
