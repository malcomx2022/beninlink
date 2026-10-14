<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\ParcelStatus;
use App\Enums\Status;
use App\Enums\UserType;
use App\Enums\Wallet\WalletPaymentMethod;
use App\Enums\Wallet\WalletStatus;
use App\Enums\Wallet\WalletType;
use App\Models\Backend\DeliveryMan;
use App\Models\Backend\DeliverymanStatement;
use App\Models\Backend\DeliveryZone;
use App\Models\Backend\Hub;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Parcel;
use App\Models\Backend\ParcelEvent;
use App\Models\Backend\Payment;
use App\Models\Backend\Wallet;
use App\Models\MerchantPayment;
use App\Models\MerchantShops;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MountsTenantRoutes;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * Revue backend ↔ apps mobiles du 2026-10-13 (`docs/REVUE_BACKEND_MOBILE_2026_10_13.md`).
 *
 * Chaque test joue, par la vraie route des apps, un écart que la revue a mesuré
 * sur le code courant, et fige la correction :
 *
 *  - livreur : la fiche d'une course suit la course, pas l'agence ; les trois
 *    issues (livré, partiel, retour) ne s'écrivent que depuis « confié » ou
 *    « reprogrammé » — ce qui ferme aussi « livré → retour → livré », qui
 *    doublait les écritures ;
 *  - marchand : `wallet/history?search=` et `dashboard/filter` restent dans le
 *    périmètre du marchand (famille S57/S60) ; un COD négatif ne crédite plus le
 *    portefeuille ; un colis livré ne se modifie plus ; le profil exige
 *    téléphone, courriel et raison sociale ; une boutique par défaut supprimée
 *    ne fait plus planter l'écran de création ;
 *  - retraits : les demandes en attente comptent dans le solde disponible, la
 *    modification vise la demande de l'URL, la liste survit à un compte supprimé ;
 *  - enveloppes : un code OTP faux est un refus, un renvoi sur un numéro inconnu
 *    est un 422, les erreurs de push sont sous `data.message` ;
 *  - public : le suivi d'un colis ne dit que l'étape, la date, la note et un nom.
 */
class BackendMobileAlignmentTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;
    use MountsTenantRoutes;

    private const API_KEY = 'cle-de-test';

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenant();
        config(['rxcourier.api_key' => self::API_KEY]);
        $this->merchant = Merchant::firstOrFail();
    }

    private function entetes(): array
    {
        return ['apiKey' => self::API_KEY];
    }

    private function livreur(string $suffixe, ?int $hubId = null): User
    {
        $user = $this->merchant->user->replicate();
        $user->name = 'Livreur ' . $suffixe;
        $user->email = 'livreur-' . Str::slug($suffixe) . '@example.test';
        $user->mobile = '22901980' . str_pad((string) (crc32($suffixe) % 100000), 5, '0', STR_PAD_LEFT);
        $user->unique_id = 'L-' . Str::upper(Str::slug($suffixe));
        $user->user_type = UserType::DELIVERYMAN;
        $user->hub_id = $hubId;
        $user->password = Hash::make('secret123');
        $user->save();

        DeliveryMan::forceCreate([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'status' => Status::ACTIVE,
            'delivery_charge' => 0, 'pickup_charge' => 0, 'return_charge' => 0,
            'opening_balance' => 0, 'current_balance' => 0,
        ]);

        return $user->fresh();
    }

    /** Un marchand de la MÊME société : le périmètre à prouver est celui du marchand, pas de la société. */
    private function voisin(string $raisonSociale): Merchant
    {
        $utilisateur = $this->merchant->user->replicate();
        $utilisateur->name = 'Compte ' . $raisonSociale;
        $utilisateur->email = Str::slug($raisonSociale) . '@example.test';
        $utilisateur->mobile = '22901970' . str_pad((string) (crc32($raisonSociale) % 100000), 5, '0', STR_PAD_LEFT);
        $utilisateur->unique_id = 'U-' . Str::upper(Str::slug($raisonSociale));
        $utilisateur->save();

        $voisin = $this->merchant->replicate();
        $voisin->user_id = $utilisateur->id;
        $voisin->merchant_unique_id = 'M-' . Str::upper(Str::slug($raisonSociale));
        $voisin->business_name = $raisonSociale;
        $voisin->save();

        return $voisin;
    }

    private function colis(array $attributs = []): Parcel
    {
        $parcel = new Parcel();
        $parcel->forceFill(array_merge([
            'company_id' => $this->merchant->company_id,
            'merchant_id' => $this->merchant->id,
            'merchant_shop_id' => MerchantShops::firstOrFail()->id,
            'customer_name' => 'Client',
            'customer_phone' => '0022996000000',
            'customer_address' => 'Porto-Novo',
            'category_id' => 1,
            'delivery_type_id' => 1,
            'cash_collection' => 50000,
            'current_payable' => 49450,
            'tracking_id' => 'REV-' . Str::upper(Str::random(8)),
            'status' => ParcelStatus::DELIVERY_MAN_ASSIGN,
        ], $attributs))->save();

        return $parcel;
    }

    private function evenement(Parcel $parcel, int $statut, array $attributs = []): ParcelEvent
    {
        $event = new ParcelEvent();
        $event->forceFill(array_merge([
            'parcel_id' => $parcel->id,
            'parcel_status' => $statut,
            'created_by' => $this->merchant->user_id,
        ], $attributs))->save();

        return $event;
    }

    private function colisConfieA(User $livreur, array $attributs = []): Parcel
    {
        $parcel = $this->colis($attributs);
        $this->evenement($parcel, ParcelStatus::DELIVERY_MAN_ASSIGN, ['delivery_man_id' => $livreur->deliveryman->id]);

        return $parcel;
    }

    private function mouvement(Merchant $merchant, int $montant, string $reference): Wallet
    {
        $wallet = new Wallet();
        $wallet->forceFill([
            'company_id' => $merchant->company_id,
            'source' => 'test',
            'user_id' => $merchant->user_id,
            'merchant_id' => $merchant->id,
            'transaction_id' => $reference,
            'amount' => $montant,
            'type' => WalletType::INCOME,
            'payment_method' => WalletPaymentMethod::OFFLINE,
            'status' => WalletStatus::APPROVED,
        ])->save();

        return $wallet;
    }

    private function compteDeVersement(): MerchantPayment
    {
        return MerchantPayment::forceCreate([
            'merchant_id' => $this->merchant->id,
            'payment_method' => 1,
            'bank_name' => 'Ecobank Bénin',
            'holder_name' => 'PME pilote',
            'account_no' => '0012345',
            'status' => Status::ACTIVE,
        ]);
    }

    private function retrait(int $montant, int $compteId, int $statut = ApprovalStatus::PENDING): Payment
    {
        return Payment::forceCreate([
            'company_id' => $this->merchant->company_id,
            'merchant_id' => $this->merchant->id,
            'amount' => $montant,
            'merchant_account' => $compteId,
            'description' => 'retrait',
            'created_by' => UserType::MERCHANT,
            'status' => $statut,
        ]);
    }

    /** La charge utile de création que l'app marchand envoie, telle que `ParcelWalletBalanceGuardTest` la joue. */
    private function chargeUtile(array $surcharge = []): array
    {
        return array_merge([
            'category_id' => 1,
            'delivery_type_id' => 1,
            'zone_id' => DeliveryZone::where('company_id', $this->merchant->company_id)->where('code', DeliveryZone::COTONOU)->value('id'),
            'cash_collection' => 50000,
            'weight' => 1,
            'shop_id' => MerchantShops::firstOrFail()->id,
            'customer_name' => 'Aicha Kora',
            'customer_phone' => '0022997000031',
            'customer_address' => 'Cotonou, Akpakpa',
        ], $surcharge);
    }

    // ── Livreur ──────────────────────────────────────────────────────────────

    public function test_la_fiche_d_une_course_suit_le_livreur_et_non_son_agence(): void
    {
        $this->assertTrue(Hub::whereKey(1)->exists() && Hub::whereKey(2)->exists(), 'les semences posent plusieurs agences');
        $livreur = $this->livreur('Cadjehoun', 1);
        $colis = $this->colisConfieA($livreur, ['hub_id' => 2]);

        Sanctum::actingAs($livreur, ['deliveryman']);
        $reponse = $this->getJson("/api/v10/deliveryman/parcel/details/{$colis->id}", $this->entetes())->assertOk();

        $this->assertSame($colis->id, $reponse->json('data.parcel.id'));
        $this->assertSame('Client', $reponse->json('data.parcel.customer_name'));
        $this->assertSame([], $reponse->json('data.customs_alerts'));
    }

    public function test_un_livreur_ne_conclut_pas_un_colis_qui_n_est_pas_en_cours_de_livraison(): void
    {
        $livreur = $this->livreur('Ramasseur');
        $colis = $this->colis(['status' => ParcelStatus::PICKUP_ASSIGN]);
        $this->evenement($colis, ParcelStatus::PICKUP_ASSIGN, ['pickup_man_id' => $livreur->deliveryman->id]);
        Sanctum::actingAs($livreur, ['deliveryman']);

        $this->postJson("/api/v10/deliveryman/parcel/delivered/{$colis->id}", ['note' => 'Remis'], $this->entetes())->assertStatus(422);
        $this->postJson("/api/v10/deliveryman/parcel/partial-delivered/{$colis->id}", ['cash_collection' => 0], $this->entetes())->assertStatus(422);
        foreach ([ParcelStatus::RETURN_TO_COURIER, ParcelStatus::PARTIAL_DELIVERED, ParcelStatus::DELIVERED] as $issue) {
            $this->postJson('/api/v10/deliveryman/parcel-status-update', ['parcel_id' => $colis->id, 'status_action' => $issue, 'cash_collection' => 0], $this->entetes())
                ->assertStatus(422);
        }

        $this->assertSame(ParcelStatus::PICKUP_ASSIGN, (int) $colis->fresh()->status);
        $this->assertSame(1, ParcelEvent::where('parcel_id', $colis->id)->count());
        $this->assertSame(0, DeliverymanStatement::where('parcel_id', $colis->id)->count());
        $this->assertSame(0, MerchantStatement::where('parcel_id', $colis->id)->count());

        // Un colis d'autrui reste un 404, avant toute question de statut.
        $autre = $this->colisConfieA($this->livreur('Collegue'));
        $this->postJson("/api/v10/deliveryman/parcel/delivered/{$autre->id}", [], $this->entetes())->assertStatus(404);
    }

    public function test_une_livraison_reprogrammee_se_conclut_encore(): void
    {
        $livreur = $this->livreur('Reprogramme');
        $colis = $this->colisConfieA($livreur, ['status' => ParcelStatus::DELIVERY_RE_SCHEDULE]);
        Sanctum::actingAs($livreur, ['deliveryman']);

        $this->postJson("/api/v10/deliveryman/parcel/delivered/{$colis->id}", ['note' => 'Remis'], $this->entetes())->assertOk();
        $this->assertSame(ParcelStatus::DELIVERED, (int) $colis->fresh()->status);
    }

    public function test_une_livraison_ne_se_rejoue_pas_par_un_retour(): void
    {
        $livreur = $this->livreur('Rejoue');
        $colis = $this->colisConfieA($livreur);
        Sanctum::actingAs($livreur, ['deliveryman']);

        $this->postJson("/api/v10/deliveryman/parcel/delivered/{$colis->id}", ['note' => 'Remis'], $this->entetes())->assertOk();
        $this->assertSame(ParcelStatus::DELIVERED, (int) $colis->fresh()->status);
        $ecritures = fn () => [
            DeliverymanStatement::count(), MerchantStatement::count(), ParcelEvent::where('parcel_id', $colis->id)->count(),
            (float) $this->merchant->fresh()->current_balance, (float) $livreur->deliveryman->fresh()->current_balance,
        ];
        $apresLivraison = $ecritures();

        // Le rejeu que la revue a mesuré : retour (9 → 24) puis seconde livraison, comptes doublés.
        $this->postJson('/api/v10/deliveryman/parcel-status-update', ['parcel_id' => $colis->id, 'status_action' => ParcelStatus::RETURN_TO_COURIER], $this->entetes())
            ->assertStatus(422);
        $this->postJson("/api/v10/deliveryman/parcel/delivered/{$colis->id}", ['note' => 'Encore'], $this->entetes())->assertStatus(422);
        $this->postJson('/api/v10/deliveryman/parcel-status-update', ['parcel_id' => $colis->id, 'status_action' => ParcelStatus::DELIVERED], $this->entetes())
            ->assertStatus(422);

        $this->assertSame(ParcelStatus::DELIVERED, (int) $colis->fresh()->status);
        $this->assertSame($apresLivraison, $ecritures(), 'rien ne s\'est écrit après la livraison');
    }

    // ── Marchand : périmètre ─────────────────────────────────────────────────

    public function test_la_recherche_dans_l_historique_du_portefeuille_reste_dans_le_perimetre_du_marchand(): void
    {
        $voisin = $this->voisin('Voisin SARL');
        $this->mouvement($this->merchant, 5000, 'RECH-MOI');
        $this->mouvement($voisin, 7000, 'RECH-VOISIN');
        Sanctum::actingAs($this->merchant->user, ['merchant']);

        $parNom = $this->getJson('/api/v10/wallet/history?search=Voisin', $this->entetes())->assertOk()->json('data.entries');
        $this->assertSame([], array_column($parNom, 'transaction_id'), 'le nom du voisin ne donne rien');

        $parReference = $this->getJson('/api/v10/wallet/history?search=RECH', $this->entetes())->assertOk()->json('data.entries');
        $this->assertSame(['RECH-MOI'], array_column($parReference, 'transaction_id'));
    }

    public function test_le_filtre_du_tableau_de_bord_ignore_les_colis_partiels_des_autres(): void
    {
        $voisin = $this->voisin('Partiel SARL');
        $this->colis(['merchant_id' => $voisin->id, 'status' => ParcelStatus::PARTIAL_DELIVERED, 'cash_collection' => 777777, 'total_delivery_amount' => 5555]);
        Sanctum::actingAs($this->merchant->user, ['merchant']);

        $data = $this->getJson('/api/v10/dashboard/filter', $this->entetes())->assertOk()->json('data');

        $this->assertSame(0.0, (float) $data['t_sale']);
        $this->assertSame(0.0, (float) $data['t_delivery_fee']);
    }

    // ── Marchand : colis ─────────────────────────────────────────────────────

    public function test_un_montant_a_encaisser_negatif_est_refuse_a_la_creation(): void
    {
        Sanctum::actingAs($this->merchant->user->fresh(), ['merchant']);
        $soldeAvant = (float) $this->merchant->fresh()->wallet_balance;

        $refus = $this->postJson('/api/v10/parcel/store', $this->chargeUtile(['cash_collection' => -10000000]), $this->entetes())->assertStatus(422);
        $this->assertArrayHasKey('cash_collection', $refus->json('data.message'));
        $this->postJson('/api/v10/parcel/store', $this->chargeUtile(['cash_collection' => 100.5]), $this->entetes())->assertStatus(422);

        $this->assertSame(0, Parcel::where('customer_name', 'Aicha Kora')->count());
        $this->assertSame($soldeAvant, (float) $this->merchant->fresh()->wallet_balance, 'le portefeuille n\'a pas bougé');
    }

    public function test_un_colis_deja_livre_ne_se_modifie_plus(): void
    {
        $livre = $this->colis(['status' => ParcelStatus::DELIVERED, 'cash_collection' => 20000, 'current_payable' => 18584]);
        Sanctum::actingAs($this->merchant->user->fresh(), ['merchant']);

        $this->putJson("/api/v10/parcel/update/{$livre->id}", $this->chargeUtile(['cash_collection' => 999999]), $this->entetes())->assertStatus(422);
        $this->assertSame(20000, (int) $livre->fresh()->cash_collection);
        $this->assertSame(18584, (int) $livre->fresh()->current_payable);

        // Un colis encore « En attente » se modifie toujours.
        $enAttente = $this->colis(['status' => ParcelStatus::PENDING]);
        $this->putJson("/api/v10/parcel/update/{$enAttente->id}", $this->chargeUtile(['cash_collection' => 60000]), $this->entetes())->assertOk();
        $this->assertSame(60000, (int) $enAttente->fresh()->cash_collection);
    }

    public function test_la_creation_de_colis_ne_sert_pas_une_boutique_nulle(): void
    {
        MerchantShops::where('merchant_id', $this->merchant->id)->where('default_shop', Status::ACTIVE)->delete();
        Sanctum::actingAs($this->merchant->user, ['merchant']);

        $shops = $this->getJson('/api/v10/parcel/create', $this->entetes())->assertOk()->json('data.shops');

        $this->assertIsArray($shops);
        foreach ($shops as $shop) {
            $this->assertIsArray($shop, 'aucune boutique nulle dans la liste');
        }
    }

    // ── Marchand : compte ────────────────────────────────────────────────────

    public function test_le_profil_exige_un_telephone_un_courriel_et_une_raison_sociale(): void
    {
        $utilisateur = $this->merchant->user;
        Sanctum::actingAs($utilisateur, ['merchant']);
        $base = ['name' => 'PME pilote', 'address' => 'Cotonou', 'business_name' => 'PME SARL', 'email' => $utilisateur->email];

        $refus = $this->postJson('/api/v10/profile/update', $base + ['mobile' => ''], $this->entetes())->assertStatus(422);
        $this->assertArrayHasKey('mobile', $refus->json('data.message'));
        $this->assertSame($utilisateur->mobile, $utilisateur->fresh()->mobile);
        $this->assertSame($utilisateur->email, $utilisateur->fresh()->email);

        $refus = $this->postJson('/api/v10/profile/update', ['name' => 'PME', 'address' => 'Cotonou', 'mobile' => '01 97 00 00 07'], $this->entetes())->assertStatus(422);
        $this->assertArrayHasKey('email', $refus->json('data.message'));
        $this->assertArrayHasKey('business_name', $refus->json('data.message'));

        // Un numéro saisi comme on le dit (S133) est accepté et rangé.
        $this->postJson('/api/v10/profile/update', $base + ['mobile' => '01 97 00 00 07'], $this->entetes())->assertOk();
        $this->assertSame('2290197000007', $utilisateur->fresh()->mobile);
        $this->assertSame('PME SARL', $this->merchant->fresh()->business_name);
    }

    public function test_un_code_otp_faux_est_un_refus_et_le_dit(): void
    {
        $utilisateur = $this->merchant->user;
        $utilisateur->otp = '12345';
        $utilisateur->save();

        $reponse = $this->postJson('/api/v10/otp-verification', ['mobile' => $utilisateur->mobile, 'otp' => '54321'], $this->entetes())
            ->assertStatus(401);

        $this->assertFalse($reponse->json('success'));
    }

    public function test_le_renvoi_de_code_sur_un_numero_inconnu_est_un_refus_lisible(): void
    {
        $this->postJson('/api/v10/resend-otp', ['mobile' => '2290100000000'], $this->entetes())->assertStatus(422);
        $this->postJson('/api/v10/resend-otp', [], $this->entetes())->assertStatus(422);
    }

    public function test_les_erreurs_de_push_sont_sous_data_message(): void
    {
        Sanctum::actingAs($this->merchant->user, ['merchant']);

        $this->assertArrayHasKey('token', $this->postJson('/api/v10/push/register', [], $this->entetes())->assertStatus(422)->json('data.message'));
        $this->assertArrayHasKey('token', $this->postJson('/api/v10/push/forget', [], $this->entetes())->assertStatus(422)->json('data.message'));
    }

    // ── Marchand : retraits ──────────────────────────────────────────────────

    public function test_la_liste_des_retraits_survit_a_un_compte_de_versement_supprime(): void
    {
        $compte = $this->compteDeVersement();
        $demande = $this->retrait(10000, $compte->id);
        $compte->delete();
        Sanctum::actingAs($this->merchant->user, ['merchant']);

        $payments = $this->getJson('/api/v10/payment-request/index', $this->entetes())->assertOk()->json('data.payments');

        $this->assertSame($demande->id, $payments[0]['id']);
        $this->assertNull($payments[0]['bank_name']);
        $this->assertSame(ApprovalStatus::PENDING, $payments[0]['status']);
    }

    public function test_la_modification_d_un_retrait_vise_la_demande_de_l_url(): void
    {
        $compte = $this->compteDeVersement();
        $this->merchant->current_balance = 100000;
        $this->merchant->save();
        $enAttente = $this->retrait(1000, $compte->id);
        $reglee = $this->retrait(5000, $compte->id, ApprovalStatus::PROCESSED);
        Sanctum::actingAs($this->merchant->user->fresh(), ['merchant']);

        $this->putJson("/api/v10/payment-request/update/{$enAttente->id}",
            ['id' => $reglee->id, 'amount' => 2000, 'merchant_account' => $compte->id, 'description' => 'corrigé'], $this->entetes())
            ->assertOk();

        $this->assertSame(2000, (int) $enAttente->fresh()->amount);
        $this->assertSame(5000, (int) $reglee->fresh()->amount, 'la demande réglée n\'a pas bougé');
    }

    public function test_les_retraits_en_attente_comptent_dans_le_solde_disponible(): void
    {
        $compte = $this->compteDeVersement();
        $this->merchant->current_balance = 100000;
        $this->merchant->save();
        Sanctum::actingAs($this->merchant->user->fresh(), ['merchant']);
        $corps = fn (int $montant) => ['amount' => $montant, 'merchant_account' => $compte->id, 'description' => 'retrait'];

        $this->postJson('/api/v10/payment-request/store', $corps(60000), $this->entetes())->assertOk();
        $this->postJson('/api/v10/payment-request/store', $corps(60000), $this->entetes())->assertStatus(422);
        $this->postJson('/api/v10/payment-request/store', $corps(40000), $this->entetes())->assertOk();

        $this->assertSame(100000, (int) Payment::where('merchant_id', $this->merchant->id)->where('status', ApprovalStatus::PENDING)->sum('amount'));
    }

    // ── Public ───────────────────────────────────────────────────────────────

    public function test_le_suivi_public_ne_dit_que_l_etape_la_date_la_note_et_un_nom(): void
    {
        $livreur = $this->livreur('Suivi');
        $colis = $this->colisConfieA($livreur, ['tracking_id' => 'SUIVI-001']);

        $reponse = $this->getJson('/api/v10/parcel/tracking/SUIVI-001')->assertOk();
        $evenement = $reponse->json('data.events.0');

        $this->assertSame(ParcelStatus::DELIVERY_MAN_ASSIGN, $evenement['parcel_status']);
        $this->assertSame('Livreur Suivi', $evenement['delivery_man']);
        $this->assertArrayHasKey('status_name', $evenement);
        $this->assertSame('SUIVI-001', $reponse->json('data.parcel.tracking_id'));
        foreach (['email', 'mobile', 'otp', 'otp_expires_at', 'device_token', 'web_token', 'salary', 'current_balance', 'password'] as $cle) {
            $this->assertStringNotContainsString('"' . $cle . '"', $reponse->getContent(), "le suivi public ne porte pas `$cle`");
        }

        $this->getJson('/api/v10/parcel/tracking/INCONNU-000')->assertStatus(404);
    }

    // ── Revue finale (#254), P1 ──────────────────────────────────────────────

    public function test_l_historique_d_une_course_ne_porte_aucune_ligne_users(): void
    {
        $livreur = $this->livreur('Historique');
        $colis = $this->colisConfieA($livreur);
        Sanctum::actingAs($livreur, ['deliveryman']);

        $reponse = $this->getJson("/api/v10/deliveryman/parcel/details/{$colis->id}", $this->entetes())->assertOk();
        $evenement = $reponse->json('data.parcelEvents.0');

        // Les clés que l'app lit, et des noms — pas des lignes `users`.
        $this->assertSame($colis->id, $evenement['parcel_id']);
        $this->assertSame(ParcelStatus::DELIVERY_MAN_ASSIGN, $evenement['parcel_status']);
        $this->assertArrayHasKey('note', $evenement);
        $this->assertArrayHasKey('created_at', $evenement);
        $this->assertSame('Livreur Historique', $evenement['delivery_man']);
        $historique = json_encode($reponse->json('data.parcelEvents'));
        foreach (['"email"', '"mobile"', '"salary"', '"otp"', '"device_token"', '"password"', '"user"'] as $cle) {
            $this->assertStringNotContainsString($cle, $historique, "l'historique ne porte pas $cle");
        }
        // Et aucun secret de compte nulle part dans la réponse (`User::$hidden`).
        foreach (['"otp"', '"otp_expires_at"', '"device_token"', '"web_token"', '"remember_token"'] as $cle) {
            $this->assertStringNotContainsString($cle, $reponse->getContent());
        }
    }

    public function test_la_transition_relit_le_statut_sous_verrou_dans_la_transaction(): void
    {
        $livreur = $this->livreur('Verrou');
        $this->actingAs($livreur);
        $depot = app(\App\Repositories\Parcel\ParcelInterface::class);
        $depuis = \App\Repositories\Parcel\ParcelRepository::COURIER_OUTCOME_FROM;

        // Le garde du contrôleur a été passé « avant » ; le colis n'est déjà plus en cours de livraison.
        $ramassage = $this->colis(['status' => ParcelStatus::PICKUP_ASSIGN]);
        $this->evenement($ramassage, ParcelStatus::PICKUP_ASSIGN, ['pickup_man_id' => $livreur->deliveryman->id]);
        $this->assertFalse($depot->parcelDelivered($ramassage->id, new \Illuminate\Http\Request(['note' => 'Remis']), $depuis));
        $this->assertFalse($depot->parcelPartialDelivered($ramassage->id, new \Illuminate\Http\Request(['cash_collection' => 0]), $depuis));
        $this->assertFalse($depot->returntoQourier($ramassage->id, new \Illuminate\Http\Request(['note' => 'Refusé']), $depuis));
        $this->assertSame(ParcelStatus::PICKUP_ASSIGN, (int) $ramassage->fresh()->status);
        $this->assertSame(1, ParcelEvent::where('parcel_id', $ramassage->id)->count(), 'rien n\'est écrit quand le statut relu refuse');

        // Un colis déjà livré ne se « retourne » pas, même par le dépôt.
        $livre = $this->colisConfieA($livreur, ['status' => ParcelStatus::DELIVERED]);
        $this->assertFalse($depot->returntoQourier($livre->id, new \Illuminate\Http\Request(['note' => 'Retour']), $depuis));
        $this->assertSame(ParcelStatus::DELIVERED, (int) $livre->fresh()->status);

        // Et une course confiée se conclut toujours.
        $confie = $this->colisConfieA($livreur);
        $this->assertTrue($depot->parcelDelivered($confie->id, new \Illuminate\Http\Request(['note' => 'Remis']), $depuis));
        $this->assertSame(ParcelStatus::DELIVERED, (int) $confie->fresh()->status);
    }

    public function test_le_retrait_reserve_le_disponible_sous_verrou(): void
    {
        $compte = $this->compteDeVersement();
        $this->merchant->current_balance = 100000;
        $this->merchant->save();
        $this->retrait(60000, $compte->id);
        $this->actingAs($this->merchant->user->fresh());
        $depot = app(\App\Repositories\MerchantPanel\PaymentRequest\PaymentRequestInterface::class);

        // Le contrôleur a comparé « avant » ; sous verrou, le disponible n'est plus que de 40 000.
        try {
            $depot->store(new \Illuminate\Http\Request(['amount' => 60000, 'merchant_account' => $compte->id, 'description' => 'retrait']));
            $this->fail('un retrait au-delà du disponible devait être refusé sous verrou');
        } catch (\App\Exceptions\InsufficientMerchantBalance $e) {
            $this->assertSame(60000.0, $e->required);
            $this->assertSame(40000.0, $e->available);
        }
        $this->assertTrue($depot->store(new \Illuminate\Http\Request(['amount' => 40000, 'merchant_account' => $compte->id, 'description' => 'retrait'])));
        $this->assertSame(100000, (int) Payment::where('merchant_id', $this->merchant->id)->where('status', ApprovalStatus::PENDING)->sum('amount'));
    }

    // ── Back-office ──────────────────────────────────────────────────────────

    public function test_une_recharge_fedapay_en_attente_ne_s_approuve_pas_a_la_main(): void
    {
        $this->merchant->wallet_balance = 0;
        $this->merchant->save();
        $wallet = $this->mouvement($this->merchant, 5000, 'BL-JAMAIS-PAYEE');
        $wallet->source = 'FedaPay';
        $wallet->status = WalletStatus::PENDING;
        $wallet->save();
        $horsLigne = $this->mouvement($this->merchant, 3000, 'HL-ESPECES');
        $horsLigne->status = WalletStatus::PENDING;
        $horsLigne->save();

        // Les routes nommées du back-office (la redirection après approbation) : locataire monté.
        $this->mountTenantRoutes();
        $this->actingAs(User::where('user_type', UserType::ADMIN)->where('company_id', $this->merchant->company_id)->firstOrFail());
        $controleur = app(\App\Http\Controllers\Backend\MerchantPanel\WalletController::class);

        // Même action que la route `admin/wallet-request/approve/{id}` : la ligne FedaPay reste en attente…
        $controleur->approve($wallet->id);
        $this->assertSame(WalletStatus::PENDING, (int) $wallet->fresh()->status);
        $this->assertSame(0, (int) $this->merchant->fresh()->wallet_balance, 'aucun crédit sans argent');

        // … et une recharge hors ligne s'approuve toujours.
        $controleur->approve($horsLigne->id);
        $this->assertSame(WalletStatus::APPROVED, (int) $horsLigne->fresh()->status);
        $this->assertSame(3000, (int) $this->merchant->fresh()->wallet_balance);
    }
}
