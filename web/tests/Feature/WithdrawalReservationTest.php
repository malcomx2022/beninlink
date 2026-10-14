<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\Merchant_panel\PaymentMethod;
use App\Models\Backend\BankTransaction;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Payment;
use App\Models\MerchantPayment;
use App\Repositories\MerchantManage\Payment\PaymentInterface;
use App\Repositories\MerchantPanel\PaymentRequest\PaymentRequestInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAccountingFixtures;
use Tests\Concerns\SeedsTenant;
use Tests\Concerns\MountsTenantRoutes;
use Tests\TestCase;

class WithdrawalReservationTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;
    use BuildsAccountingFixtures;
    use MountsTenantRoutes;

    private Merchant $merchant;
    private MerchantPayment $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        $this->merchant = Merchant::firstOrFail();
        $this->merchant->current_balance = 100000;
        $this->merchant->save();
        $this->account = MerchantPayment::forceCreate([
            'merchant_id' => $this->merchant->id,
            'payment_method' => PaymentMethod::mobile,
            'holder_name' => 'PME de test',
            'mobile_company' => 'MTN MoMo',
            'mobile_no' => '2290197000001',
            'account_type' => 'Personnel',
        ]);
        config(['rxcourier.api_key' => 'cle-de-test']);
        Sanctum::actingAs($this->merchant->user, ['merchant']);
    }

    private function request(int $amount, array $extra = []): Request
    {
        return new Request(array_merge([
            'amount' => $amount,
            'merchant_account' => $this->account->id,
            'description' => 'Retrait de test',
        ], $extra));
    }

    private function pending(int $amount = 30000): Payment
    {
        $this->assertTrue(app(PaymentRequestInterface::class)->store($this->request($amount)));
        return Payment::orderByDesc('id')->firstOrFail();
    }

    public function test_api_reloads_balance_instead_of_using_the_cached_authenticated_merchant(): void
    {
        auth()->user()->setRelation('merchant', $this->merchant);
        Merchant::whereKey($this->merchant->id)->update(['current_balance' => 100]);

        $this->postJson('/api/v10/payment-request/store', $this->request(5000)->all(), ['apiKey' => 'cle-de-test'])
            ->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame(0, Payment::count());
        $this->assertSame(100.0, (float) $this->merchant->fresh()->current_balance);
    }

    public function test_updating_a_request_counts_the_other_reservations_but_excludes_its_own_old_amount(): void
    {
        $first = $this->pending(60000);
        $second = $this->pending(40000);

        $this->putJson('/api/v10/payment-request/update/' . $first->id, $this->request(60001)->all(), ['apiKey' => 'cle-de-test'])
            ->assertStatus(422);
        $this->assertSame(60000, (int) $first->fresh()->amount);

        $this->putJson('/api/v10/payment-request/update/' . $second->id, $this->request(39999)->all(), ['apiKey' => 'cle-de-test'])
            ->assertOk();
        $this->assertSame(39999, (int) $second->fresh()->amount);
    }

    public function test_web_panel_also_reloads_balance_before_reserving_a_withdrawal(): void
    {
        $this->mountTenantRoutes();
        $this->souscrireLeLocataire();
        $user = $this->merchant->user;
        $user->setRelation('merchant', $this->merchant);
        $this->actingAs($user);
        Merchant::whereKey($this->merchant->id)->update(['current_balance' => 100]);

        $this->post(self::HOTE . '/merchant/payment-request/store', $this->request(5000)->all())
            ->assertRedirect();

        $this->assertSame(0, Payment::count());
        $this->assertSame(100.0, (float) $this->merchant->fresh()->current_balance);
    }

    public function test_repository_cannot_modify_or_delete_a_settled_request(): void
    {
        $payment = $this->pending();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100000);
        $this->assertTrue(app(PaymentInterface::class)->processed(new Request(['id' => $payment->id, 'from_account' => $bank->id])));

        $this->assertFalse(app(PaymentRequestInterface::class)->update($this->request(1, ['id' => $payment->id])));
        $this->assertFalse(app(PaymentRequestInterface::class)->delete($payment->id));
        $this->assertFalse(app(PaymentInterface::class)->delete($payment->id));
        $this->assertFalse(app(PaymentInterface::class)->reject($payment->id));

        $this->assertSame(ApprovalStatus::PROCESSED, (int) $payment->fresh()->status);
        $this->assertSame(30000, (int) $payment->fresh()->amount);
        $this->assertSame(1, MerchantStatement::count());
        $this->assertSame(1, BankTransaction::count());
    }

    public function test_cancelling_the_same_settlement_twice_restores_both_balances_once(): void
    {
        $payment = $this->pending();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100000);
        $repository = app(PaymentInterface::class);
        $this->assertTrue($repository->processed(new Request(['id' => $payment->id, 'from_account' => $bank->id])));
        $this->assertTrue($repository->cancelProcess($payment->id));
        $this->assertFalse($repository->cancelProcess($payment->id));

        $this->assertSame(100000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(100000.0, (float) $bank->fresh()->balance);
        $this->assertSame(2, MerchantStatement::count());
        $this->assertSame(2, BankTransaction::count());
        $this->assertSame(ApprovalStatus::PENDING, (int) $payment->fresh()->status);
    }

    public function test_admin_update_cannot_settle_an_already_settled_request_again(): void
    {
        $payment = $this->pending();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100000);
        $repository = app(PaymentInterface::class);
        $this->assertTrue($repository->processed(new Request(['id' => $payment->id, 'from_account' => $bank->id])));
        $this->assertFalse($repository->update($this->request(30000, [
            'id' => $payment->id, 'merchant' => $this->merchant->id,
            'isprocess' => 1, 'from_account' => $bank->id,
        ])));

        $this->assertSame(70000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(70000.0, (float) $bank->fresh()->balance);
        $this->assertSame(1, MerchantStatement::count());
        $this->assertSame(1, BankTransaction::count());
    }

    public function test_reopening_a_rejected_request_cannot_over_reserve_the_current_balance(): void
    {
        $payment = $this->pending(60000);
        $repository = app(PaymentInterface::class);
        $this->assertTrue($repository->reject($payment->id));
        $this->pending(80000);

        $this->assertFalse($repository->cancelReject($payment->id));
        $this->assertSame(ApprovalStatus::REJECT, (int) $payment->fresh()->status);
        $this->assertSame(80000.0, (float) Payment::where('status', ApprovalStatus::PENDING)->sum('amount'));
    }

    public function test_admin_immediate_payment_also_respects_the_other_pending_reservations(): void
    {
        $this->pending(60000);
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100000);
        $repository = app(PaymentInterface::class);
        $extra = ['merchant' => $this->merchant->id, 'isprocess' => 1, 'from_account' => $bank->id];

        $this->assertFalse($repository->store($this->request(50000, $extra)));
        $this->assertSame(0, BankTransaction::count());
        $this->assertTrue($repository->store($this->request(40000, $extra)));

        $this->assertSame(60000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(60000.0, (float) $bank->fresh()->balance);
        $this->assertSame(1, BankTransaction::count());
        $this->assertSame(1, MerchantStatement::count());
        $this->assertSame(60000.0, (float) Payment::where('status', ApprovalStatus::PENDING)->sum('amount'));
    }

    public function test_processing_refuses_a_bank_balance_that_no_longer_covers_the_payment(): void
    {
        $payment = $this->pending();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100);
        $this->assertFalse(app(PaymentInterface::class)->processed(new Request(['id' => $payment->id, 'from_account' => $bank->id])));

        $this->assertSame(100000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(100.0, (float) $bank->fresh()->balance);
        $this->assertSame(0, BankTransaction::count());
        $this->assertSame(0, MerchantStatement::count());
        $this->assertSame(ApprovalStatus::PENDING, (int) $payment->fresh()->status);
    }

    public function test_a_legacy_fractional_request_is_neither_settled_nor_reopened(): void
    {
        $payment = $this->pending();
        $payment->amount = '12.50';
        $payment->save();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100000);
        $repository = app(PaymentInterface::class);

        $this->assertFalse($repository->processed(new Request(['id' => $payment->id, 'from_account' => $bank->id])));
        $this->assertSame(100000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(100000.0, (float) $bank->fresh()->balance);
        $this->assertSame(0, BankTransaction::count());
        $this->assertSame(0, MerchantStatement::count());
        $this->assertSame(ApprovalStatus::PENDING, (int) $payment->fresh()->status);
        $this->assertTrue($repository->reject($payment->id));
        $this->assertFalse($repository->cancelReject($payment->id));
        $this->assertSame(ApprovalStatus::REJECT, (int) $payment->fresh()->status);
    }

    public function test_a_whole_amount_stored_as_decimal_still_settles(): void
    {
        $payment = $this->pending();
        $payment->amount = '30000.00';
        $payment->save();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 100000);

        $this->assertTrue(app(PaymentInterface::class)->processed(new Request(['id' => $payment->id, 'from_account' => $bank->id])));
        $this->assertSame(70000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(70000.0, (float) $bank->fresh()->balance);
        $this->assertSame(ApprovalStatus::PROCESSED, (int) $payment->fresh()->status);
    }

    public function test_cancelling_a_historical_fractional_settlement_reverses_its_exact_amount(): void
    {
        $payment = $this->pending();
        $bank = $this->compteDuTransporteur($this->merchant->company_id, 99987.50);
        $this->merchant->current_balance = 99987.50;
        $this->merchant->save();
        $payment->forceFill(['amount' => '12.50', 'status' => ApprovalStatus::PROCESSED, 'from_account' => $bank->id])->save();

        $this->assertTrue(app(PaymentInterface::class)->cancelProcess($payment->id));
        $this->assertSame(100000.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame(100000.0, (float) $bank->fresh()->balance);
        $this->assertSame(12.50, (float) MerchantStatement::firstOrFail()->amount);
        $this->assertSame(12.50, (float) BankTransaction::firstOrFail()->amount);
        $this->assertSame(ApprovalStatus::PENDING, (int) $payment->fresh()->status);
    }
}
