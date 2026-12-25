<?php

namespace Tests\Feature;

use App\Enums\AccountHeads;
use App\Enums\ApprovalStatus;
use App\Enums\Wallet\WalletPaymentMethod;
use App\Enums\Wallet\WalletStatus;
use App\Enums\Wallet\WalletType;
use App\Models\Backend\Account;
use App\Models\Backend\BankTransaction;
use App\Models\Backend\FedaPayTransaction;
use App\Models\Backend\Hub;
use App\Models\Backend\HubPayment;
use App\Models\Backend\Merchant;
use App\Models\Backend\Wallet;
use App\Models\CashReceivedFromDeliveryman;
use App\Repositories\CashReceivedFromDeliveryman\ReceivedInterface;
use App\Repositories\HubManage\HubPayment\HubPaymentInterface;
use App\Repositories\Wallet\WalletInterface;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\BuildsAccountingFixtures;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * `beninlink:soldes-passes` — la trace des défauts corrigés le 2026-12-25.
 *
 * Les dégâts sont **fabriqués à la main** : le code corrigé ne sait plus en
 * produire. Les parcours sains, eux, passent par les vrais dépôts — c'est ce qui
 * dit que la commande ne crie pas au loup sur une installation en ordre.
 */
class PastBalancesCommandTest extends TestCase
{
    use BuildsAccountingFixtures;
    use RefreshDatabase;
    use SeedsTenant;

    private Merchant $marchand;
    private Account $compte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();

        $this->marchand = Merchant::firstOrFail();
        $this->marchand->forceFill(['wallet_balance' => 0])->save();
        $this->actingAs($this->marchand->user->fresh());
        $this->compte = $this->compteDuTransporteur($this->marchand->company_id, 100000);
    }

    private function sortie(array $options = []): string
    {
        $this->withoutMockingConsoleOutput();
        $tampon = new BufferedOutput();
        $this->assertSame(0, Artisan::call('beninlink:soldes-passes', $options, $tampon));

        // Le séparateur des milliers est insécable : on compare en clair.
        return str_replace("\xC2\xA0", ' ', $tampon->fetch());
    }

    private function mouvement(float $montant, int $type = WalletType::INCOME, int $statut = WalletStatus::APPROVED): Wallet
    {
        return Wallet::forceCreate([
            'company_id' => $this->marchand->company_id, 'user_id' => $this->marchand->user_id,
            'merchant_id' => $this->marchand->id, 'source' => Wallet::SOURCE_RECHARGE, 'amount' => $montant,
            'type' => $type, 'status' => $statut, 'payment_method' => WalletPaymentMethod::OFFLINE,
        ]);
    }

    private function solde(float $montant): void
    {
        Merchant::whereKey($this->marchand->id)->update(['wallet_balance' => $montant]);
    }

    private function paiement(array $plus): FedaPayTransaction
    {
        return FedaPayTransaction::create($plus + [
            'company_id' => $this->marchand->company_id, 'merchant_id' => $this->marchand->id,
            'purpose' => FedaPayTransaction::PURPOSE_WALLET, 'amount' => 5000,
            'status' => FedaPayTransaction::STATUS_APPROVED, 'approved_at' => now(),
        ]);
    }

    private function versement(array $plus = []): HubPayment
    {
        return HubPayment::forceCreate($plus + [
            'company_id' => $this->marchand->company_id, 'hub_id' => Hub::firstOrFail()->id,
            'amount' => 30000, 'status' => ApprovalStatus::PENDING,
        ]);
    }

    private function decaisser(HubPayment $versement): void
    {
        $this->assertTrue(app(HubPaymentInterface::class)->processed(new Request([
            'id' => $versement->id, 'from_account' => $this->compte->id, 'transaction_id' => 'FICTIF',
        ])));
    }

    /* ───────────── une installation en ordre ───────────── */

    public function test_les_parcours_normaux_ne_laissent_aucun_ecart(): void
    {
        // Portefeuille : recharge approuvée, débit supprimé, demande rejetée.
        $depot = app(WalletInterface::class);
        $this->assertTrue($depot->approved($this->mouvement(5000, statut: WalletStatus::PENDING)->id));
        $debit = $this->mouvement(1000, WalletType::EXPENSE);
        $this->solde(4000);
        $this->assertTrue($depot->delete($debit->id));
        $this->assertTrue($depot->rejected($this->mouvement(700, statut: WalletStatus::PENDING)->id));

        // Versements : décaissé, annulé puis repris, et décaissé dès la saisie.
        $versements = app(HubPaymentInterface::class);
        $this->decaisser($this->versement());
        $repris = $this->versement();
        $this->decaisser($repris);
        $this->assertTrue($versements->cancelProcess($repris->id));
        $this->decaisser($repris);
        $this->assertTrue($versements->store(new Request([
            'hub_id' => Hub::firstOrFail()->id, 'amount' => 12000, 'isprocess' => 1,
            'from_account' => $this->compte->id, 'transaction_id' => 'FICTIF', 'description' => 'Fonds de caisse',
        ])));

        // Une remise d'espèces, puis une seconde supprimée.
        $agent = auth()->user();
        $agent->forceFill(['hub_id' => Hub::firstOrFail()->id])->save();
        $this->actingAs($agent->fresh());
        $livreur = $this->livreur();
        $remises = app(ReceivedInterface::class);
        $demande = new Request(['delivery_man_id' => $livreur->id, 'account_id' => $this->compte->id,
            'amount' => 5000, 'date' => date('Y-m-d')]);
        $this->assertTrue($remises->store($demande));
        $this->assertTrue($remises->store($demande));
        $this->assertTrue((bool) $remises->delete(CashReceivedFromDeliveryman::latest('id')->value('id')));

        $this->assertStringContainsString('Aucun écart : les six contrôles sont vides.', $this->sortie());
    }

    /* ───────────── les dégâts d'avant ───────────── */

    public function test_une_recharge_perdue_se_voit_sur_le_portefeuille(): void
    {
        $this->mouvement(1000);
        $this->mouvement(2000);
        $this->solde(2000);

        $sortie = $this->sortie();
        $this->assertStringContainsString('1. Portefeuilles prépayés : 1 ligne(s)', $sortie);
        $this->assertStringContainsString('-1 000 F', $sortie);
    }

    public function test_une_recharge_creditee_puis_rejetee_est_nommee(): void
    {
        $this->mouvement(1500, statut: WalletStatus::REJECTED);
        $this->solde(1500);

        $this->assertStringContainsString('créditée puis rejetée', $this->sortie());
    }

    public function test_un_paiement_fedapay_confirme_sans_credit_est_signale(): void
    {
        $this->paiement(['reference' => 'BL-PERDU', 'wallet_id' => $this->mouvement(5000, statut: WalletStatus::PENDING)->id]);
        $this->paiement(['reference' => 'BL-MANUEL', 'wallet_id' => $this->mouvement(5000)->id,
            'status' => FedaPayTransaction::STATUS_PENDING, 'approved_at' => null]);
        $this->paiement(['reference' => 'BL-SAIN', 'wallet_id' => $this->mouvement(5000)->id]);
        $this->paiement(['reference' => 'BL-ABANDON', 'wallet_id' => $this->mouvement(5000, statut: WalletStatus::PENDING)->id,
            'status' => FedaPayTransaction::STATUS_PENDING, 'approved_at' => null]);
        $this->solde(10000);

        $sortie = $this->sortie();
        $this->assertMatchesRegularExpression('/BL-PERDU.*JAMAIS CRÉDITÉ/u', $sortie);
        $this->assertMatchesRegularExpression('/BL-MANUEL.*paiement non confirmé/u', $sortie);
        $this->assertStringNotContainsString('BL-SAIN', $sortie);
        $this->assertStringNotContainsString('BL-ABANDON', $sortie);
    }

    public function test_un_abonnement_paye_jamais_ouvert_est_signale(): void
    {
        $plan = DB::table('plans')->value('id');
        $abonnement = ['purpose' => FedaPayTransaction::PURPOSE_SUBSCRIPTION, 'plan_id' => $plan, 'user_id' => $this->marchand->user_id];

        // Un abonnement antérieur au paiement n'en est pas la contrepartie.
        DB::table('subscriptions')->insert(['company_id' => $this->marchand->company_id, 'user_id' => $this->marchand->user_id,
            'plan_id' => $plan, 'created_at' => now()->subMonth()]);
        $this->paiement($abonnement + ['reference' => 'BL-PLAN']);
        $this->assertMatchesRegularExpression('/BL-PLAN.*JAMAIS OUVERT/u', $this->sortie());

        DB::table('subscriptions')->insert(['company_id' => $this->marchand->company_id, 'user_id' => $this->marchand->user_id,
            'plan_id' => $plan, 'created_at' => now()->addSecond()]);
        $this->assertStringNotContainsString('BL-PLAN', $this->sortie());
    }

    public function test_un_versement_decaisse_deux_fois_est_chiffre(): void
    {
        $this->decaisser($this->versement());
        $this->decaisser($this->versement(['amount' => 8000]));

        // Le second décaissement de l'ancien code : même écriture, même débit, et
        // un libellé d'alors, dans une autre langue que celle du contrôle.
        BankTransaction::forceCreate(['company_id' => $this->marchand->company_id, 'account_id' => $this->compte->id,
            'type' => AccountHeads::EXPENSE, 'amount' => 30000, 'date' => now(), 'note' => 'Hub payment withdrawal']);
        $this->compte->fresh()->decrement('balance', 30000);

        $sortie = $this->sortie();
        $this->assertStringContainsString('3. Versements d\'agence : 1 ligne(s)', $sortie);
        $this->assertStringContainsString('sorti 1 fois de trop : 30 000 F', $sortie);
        // Écriture et débit sont d'accord : ce contrôle-ci ne peut pas le voir.
        $this->assertStringContainsString('4. Comptes de trésorerie : rien à signaler', $sortie);
    }

    public function test_un_compte_sans_son_ecriture_est_signale_et_la_recette_d_agence_non(): void
    {
        $agence = $this->compteDuTransporteur($this->marchand->company_id, 20000);
        DB::table('account_heads')->insertOrIgnore(['id' => 7, 'type' => AccountHeads::INCOME, 'name' => 'Agence']);
        DB::table('incomes')->insert(['company_id' => $this->marchand->company_id, 'account_head_id' => 7,
            'hub_user_account_id' => $agence->id, 'amount' => 4000]);
        $agence->decrement('balance', 4000);
        $this->assertStringContainsString('4. Comptes de trésorerie : rien à signaler', $this->sortie());

        $this->compte->decrement('balance', 2500); // un salaire interrompu avant son écriture
        $sortie = $this->sortie();
        $this->assertStringContainsString('4. Comptes de trésorerie : 1 ligne(s)', $sortie);
        $this->assertStringContainsString('97 500 F', $sortie);
    }

    public function test_une_remise_defaite_sur_l_agence_voisine_montre_deux_ecarts_opposes(): void
    {
        $agence = Hub::firstOrFail();
        $voisine = $agence->replicate();
        $voisine->name = 'Agence voisine';
        $voisine->save();
        $livreur = $this->livreur();
        foreach ([[$agence, AccountHeads::EXPENSE], [$voisine, AccountHeads::INCOME]] as [$hub, $type]) {
            DB::table('hub_statements')->insert(['company_id' => $hub->company_id, 'hub_id' => $hub->id,
                'account_id' => $this->compte->id, 'delivery_man_id' => $livreur->id, 'type' => $type, 'amount' => 5000]);
        }

        $sortie = $this->sortie();
        $this->assertStringContainsString('5. Remises d\'espèces par agence : 2 ligne(s)', $sortie);
        $this->assertStringContainsString('-5 000 F', $sortie);
    }

    public function test_un_colis_sur_deux_releves_est_signale(): void
    {
        $colis = $this->colisConfie($this->marchand, $this->livreur(), 'BL-DOUBLE');
        foreach (['REL-A', 'REL-B'] as $numero) {
            $releve = DB::table('invoices')->insertGetId(['company_id' => $this->marchand->company_id,
                'merchant_id' => $this->marchand->id, 'invoice_id' => $numero]);
            DB::table('invoice_parcels')->insert(['company_id' => $this->marchand->company_id,
                'invoice_id' => $releve, 'parcel_id' => $colis->id, 'current_payable' => 18000]);
        }

        $this->assertMatchesRegularExpression('/BL-DOUBLE.*REL-A, REL-B/u', $this->sortie());
    }

    /* ───────────── lecture seule et périmètre ───────────── */

    public function test_la_commande_ne_fait_que_lire(): void
    {
        $this->mouvement(1000);
        $this->decaisser($this->versement());

        $requetes = [];
        DB::listen(function ($requete) use (&$requetes) {
            $requetes[] = $requete->sql;
        });
        $this->sortie();

        $this->assertNotEmpty($requetes);
        foreach ($requetes as $sql) {
            $this->assertMatchesRegularExpression('/^\s*(select|set transaction)\b/i', $sql);
        }

        $options = $this->app->make(Kernel::class)->all()['beninlink:soldes-passes']->getDefinition()->getOptions();
        $this->assertArrayHasKey('societe', $options);
        foreach (['corriger', 'regulariser', 'force'] as $interdite) {
            $this->assertArrayNotHasKey($interdite, $options);
        }
    }

    public function test_le_controle_se_limite_a_la_societe_demandee(): void
    {
        $autre = $this->marchandDUneAutreSociete('S');
        Merchant::whereKey($autre->id)->update(['wallet_balance' => 777]);
        $this->solde(0);

        $this->assertStringContainsString('777 F', $this->sortie());
        $this->assertStringContainsString('777 F', $this->sortie(['--societe' => $autre->company_id]));
        $this->assertStringContainsString('Aucun écart', $this->sortie(['--societe' => $this->marchand->company_id]));

        $this->assertSame(1, Artisan::call('beninlink:soldes-passes', ['--societe' => 999999], new BufferedOutput()));
    }
}
