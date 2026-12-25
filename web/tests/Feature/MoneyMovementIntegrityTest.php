<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\Wallet\WalletPaymentMethod;
use App\Enums\Wallet\WalletStatus;
use App\Enums\Wallet\WalletType;
use App\Models\Backend\Account;
use App\Models\Backend\BankTransaction;
use App\Models\Backend\FedaPayTransaction;
use App\Models\Backend\Hub;
use App\Models\Backend\HubPayment;
use App\Models\Backend\HubStatement;
use App\Models\Backend\Income;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Salary;
use App\Models\Backend\Wallet;
use App\Models\CashReceivedFromDeliveryman;
use App\Repositories\CashReceivedFromDeliveryman\ReceivedInterface;
use App\Repositories\HubManage\HubPayment\HubPaymentInterface;
use App\Repositories\Income\IncomeInterface;
use App\Repositories\Salary\SalaryInterface;
use App\Repositories\Wallet\WalletInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Concerns\BuildsAccountingFixtures;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * Revue du 2026-12-25 — un mouvement d'argent se fait une fois, en entier, au bon endroit.
 *
 * Les colis et les retraits marchands l'ont acquis (#255/#256). Ces cas couvrent
 * les écrans voisins : versement à une agence, portefeuille prépayé, webhook
 * FedaPay, remise d'espèces, recettes et salaires.
 */
class MoneyMovementIntegrityTest extends TestCase
{
    use BuildsAccountingFixtures;
    use RefreshDatabase;
    use SeedsTenant;

    private const SECRET = 'wh_test_secret';

    private Merchant $marchand;
    private Account $compte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        config(['fedapay.webhook_secret' => self::SECRET, 'fedapay.webhook_tolerance' => 300]);

        $this->marchand = Merchant::firstOrFail();
        $this->marchand->forceFill(['wallet_balance' => 10000, 'current_balance' => 0])->save();
        $this->actingAs($this->marchand->user->fresh());
        $this->compte = $this->compteDuTransporteur($this->marchand->company_id, 100000);
    }

    /* ───────────── versement à une agence ───────────── */

    private function versement(int $statut = ApprovalStatus::PENDING): HubPayment
    {
        $versement = new HubPayment();
        $versement->forceFill([
            'company_id' => $this->marchand->company_id,
            'hub_id' => Hub::firstOrFail()->id,
            'amount' => 30000,
            'status' => $statut,
        ])->save();

        return $versement;
    }

    private function decaisser(HubPayment $versement): bool
    {
        return app(HubPaymentInterface::class)->processed(new Request([
            'id' => $versement->id, 'from_account' => $this->compte->id, 'transaction_id' => 'FICTIF',
        ]));
    }

    public function test_a_hub_payment_is_paid_out_only_once(): void
    {
        $versement = $this->versement();

        $this->assertTrue($this->decaisser($versement));
        $this->assertFalse($this->decaisser($versement), 'un versement déjà décaissé est décaissé une seconde fois');

        $this->assertSame(70000.0, (float) $this->compte->fresh()->balance);
        $this->assertSame(1, BankTransaction::where('account_id', $this->compte->id)->count());
    }

    public function test_a_paid_hub_payment_is_neither_edited_rejected_nor_deleted(): void
    {
        $versement = $this->versement();
        $this->decaisser($versement);
        $depot = app(HubPaymentInterface::class);

        $this->assertFalse($depot->update($versement->id, new Request([
            'hub_id' => $versement->hub_id, 'amount' => 30000, 'isprocess' => 1,
            'from_account' => $this->compte->id, 'transaction_id' => 'FICTIF-2',
        ])));
        $this->assertFalse($depot->reject($versement->id));
        $this->assertFalse($depot->cancelReject($versement->id));
        $this->assertFalse((bool) $depot->delete($versement->id));

        $this->assertSame(ApprovalStatus::PROCESSED, (int) $versement->fresh()->status);
        $this->assertSame(70000.0, (float) $this->compte->fresh()->balance);
    }

    public function test_a_cancelled_payout_gives_the_money_back_once(): void
    {
        $versement = $this->versement();
        $this->decaisser($versement);
        $depot = app(HubPaymentInterface::class);

        $this->assertTrue($depot->cancelProcess($versement->id));
        $this->assertFalse($depot->cancelProcess($versement->id));
        $this->assertSame(100000.0, (float) $this->compte->fresh()->balance);

        // Le parcours normal reste entier : rejeter, annuler le rejet, décaisser.
        $this->assertTrue($depot->reject($versement->id));
        $this->assertTrue($depot->cancelReject($versement->id));
        $this->assertTrue($this->decaisser($versement));
    }

    /* ───────────── portefeuille prépayé ───────────── */

    private function mouvement(int $type, int $statut, string $source = Wallet::SOURCE_RECHARGE): Wallet
    {
        $ligne = new Wallet();
        $ligne->forceFill([
            'company_id' => $this->marchand->company_id,
            'user_id' => $this->marchand->user_id,
            'merchant_id' => $this->marchand->id,
            'source' => $source,
            'amount' => 1000,
            'type' => $type,
            'payment_method' => WalletPaymentMethod::OFFLINE,
            'status' => $statut,
        ])->save();

        return $ligne;
    }

    private function portefeuille(): float
    {
        return (float) $this->marchand->fresh()->wallet_balance;
    }

    public function test_deleting_a_debit_gives_it_back_and_deleting_a_recharge_takes_it_back(): void
    {
        $depot = app(WalletInterface::class);

        $this->assertTrue($depot->delete($this->mouvement(WalletType::EXPENSE, WalletStatus::APPROVED)->id));
        $this->assertSame(11000.0, $this->portefeuille(), 'supprimer un débit le prélève une seconde fois');

        $this->assertTrue($depot->delete($this->mouvement(WalletType::INCOME, WalletStatus::APPROVED)->id));
        $this->assertSame(10000.0, $this->portefeuille());

        $this->assertTrue($depot->delete($this->mouvement(WalletType::INCOME, WalletStatus::PENDING)->id));
        $this->assertSame(10000.0, $this->portefeuille());
    }

    public function test_a_credited_recharge_cannot_be_rejected_afterwards(): void
    {
        $ligne = $this->mouvement(WalletType::INCOME, WalletStatus::PENDING);
        $depot = app(WalletInterface::class);
        $this->assertTrue($depot->approved($ligne->id));

        $this->assertFalse($depot->rejected($ligne->id), 'une recharge créditée passe « rejetée » en gardant son crédit');
        $this->assertSame(WalletStatus::APPROVED, (int) $ligne->fresh()->status);
    }

    public function test_an_sms_failure_does_not_deny_an_acquired_credit(): void
    {
        $this->mock(\App\Http\Services\SmsService::class, function ($mock) {
            $mock->shouldReceive('forCompany')->andThrow(new \RuntimeException('opérateur injoignable'));
        });
        $ligne = $this->mouvement(WalletType::INCOME, WalletStatus::PENDING);

        $this->assertTrue(app(WalletInterface::class)->approved($ligne->id));
        $this->assertSame(11000.0, $this->portefeuille());
    }

    /* ───────────── webhook FedaPay ───────────── */

    private function paiementFedaPay(): FedaPayTransaction
    {
        return FedaPayTransaction::create([
            'company_id' => $this->marchand->company_id,
            'merchant_id' => $this->marchand->id,
            'reference' => 'BL-REVUE',
            'provider_transaction_id' => 'PROV-REVUE',
            'purpose' => FedaPayTransaction::PURPOSE_WALLET,
            'amount' => 1000,
            'status' => FedaPayTransaction::STATUS_PENDING,
            'wallet_id' => $this->mouvement(WalletType::INCOME, WalletStatus::PENDING, 'FedaPay')->id,
        ]);
    }

    private function webhookApprouve()
    {
        $corps = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 'PROV-REVUE', 'amount' => 1000]]);
        $t = time();

        return $this->call('POST', '/fedapay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FEDAPAY_SIGNATURE' => "t={$t},s=".hash_hmac('sha256', $t.'.'.$corps, self::SECRET),
        ], $corps);
    }

    /** Payé chez FedaPay, base en incident chez nous : le renvoi doit pouvoir créditer. */
    public function test_a_failed_credit_is_retried_by_the_next_webhook(): void
    {
        $paiement = $this->paiementFedaPay();
        $enPanne = true;
        Merchant::saving(function () use (&$enPanne) {
            if ($enPanne) {
                throw new \RuntimeException('incident de base');
            }
        });

        $this->webhookApprouve()->assertStatus(500);
        $this->assertSame(FedaPayTransaction::STATUS_PENDING, $paiement->fresh()->status,
            'le paiement est clos sans crédit : aucun renvoi ne le rattrapera');

        $enPanne = false;
        $this->webhookApprouve()->assertOk();
        $this->webhookApprouve()->assertOk();

        $this->assertSame(11000.0, $this->portefeuille());
        $this->assertSame(FedaPayTransaction::STATUS_APPROVED, $paiement->fresh()->status);
    }

    /** Une demande rejetée à la main ne se crédite pas seule, et ne fait pas boucler FedaPay. */
    public function test_a_payment_whose_request_was_rejected_is_acknowledged_without_credit(): void
    {
        $paiement = $this->paiementFedaPay();
        Wallet::whereKey($paiement->wallet_id)->update(['status' => WalletStatus::REJECTED]);

        $this->webhookApprouve()->assertOk();
        $this->assertSame(10000.0, $this->portefeuille());
    }

    /* ───────────── remise d'espèces ───────────── */

    public function test_undoing_a_handover_touches_the_agency_that_received_it(): void
    {
        $agence = Hub::findOrFail(auth()->user()->hub_id);
        $agence->forceFill(['current_balance' => 0])->save();
        $voisine = $agence->replicate();
        $voisine->forceFill(['name' => 'Agence voisine', 'current_balance' => 0])->save();
        $livreur = $this->livreur();
        $depot = app(ReceivedInterface::class);
        $demande = fn (array $plus = []) => new Request($plus + [
            'delivery_man_id' => $livreur->id, 'account_id' => $this->compte->id,
            'amount' => 5000, 'date' => date('Y-m-d'),
        ]);

        $this->assertTrue($depot->store($demande()));
        $remise = CashReceivedFromDeliveryman::latest('id')->firstOrFail();

        // Un agent d'une AUTRE agence de la même société.
        $agent = auth()->user();
        $agent->forceFill(['hub_id' => $voisine->id])->save();
        $this->actingAs($agent->fresh());

        $this->assertFalse($depot->update($demande(['id' => $remise->id, 'amount' => 1])));
        $this->assertFalse((bool) $depot->delete($remise->id));

        $this->assertSame(0.0, (float) $voisine->fresh()->current_balance, 'la remise est défaite sur l\'agence de l\'agent');
        $this->assertSame(-5000.0, (float) $agence->fresh()->current_balance);
        $this->assertSame(1, HubStatement::count());
        $this->assertNotNull($remise->fresh());
    }

    /* ───────────── recettes et salaires : tout ou rien ───────────── */

    public function test_a_failed_income_leaves_no_half_written_movement(): void
    {
        BankTransaction::creating(fn () => throw new \RuntimeException('incident'));

        $this->assertFalse((bool) app(IncomeInterface::class)->store(new Request([
            'account_head_id' => 1, 'merchant_id' => $this->marchand->id,
            'account_id' => $this->compte->id, 'amount' => 2500, 'date' => date('Y-m-d'),
        ])));

        $this->assertSame(0.0, (float) $this->marchand->fresh()->current_balance);
        $this->assertSame(100000.0, (float) $this->compte->fresh()->balance);
        $this->assertSame(0, MerchantStatement::count());
        $this->assertSame(0, Income::count());
    }

    public function test_a_failed_salary_leaves_no_half_written_movement(): void
    {
        BankTransaction::creating(fn () => throw new \RuntimeException('incident'));

        $this->assertFalse((bool) app(SalaryInterface::class)->store(new Request([
            'user_id' => auth()->id(), 'account_id' => $this->compte->id,
            'month' => date('Y-m'), 'amount' => 2500, 'date' => date('Y-m-d'),
        ])));

        $this->assertSame(100000.0, (float) $this->compte->fresh()->balance);
        $this->assertSame(0, Salary::count());
    }
}
