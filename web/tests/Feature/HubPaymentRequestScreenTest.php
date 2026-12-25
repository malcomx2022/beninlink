<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\UserType;
use App\Models\Backend\Hub;
use App\Models\Backend\HubPayment;
use App\Models\Backend\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MountsTenantRoutes;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * Revue du 2026-12-25 — la demande de versement d'une agence se modifie, et par elle seule.
 *
 * « Modifier » rendait l'écran du panneau MARCHAND, qui lit une variable absente :
 * erreur 500 à chaque clic. Et le périmètre s'arrêtait à la société.
 */
class HubPaymentRequestScreenTest extends TestCase
{
    use MountsTenantRoutes;
    use RefreshDatabase;
    use SeedsTenant;

    private HubPayment $demande;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        $agent = Merchant::firstOrFail()->user;
        $agent->forceFill([
            'user_type' => UserType::ADMIN,
            'hub_id' => Hub::firstOrFail()->id,
            'permissions' => ['hub_payment_request_update', 'hub_payment_request_delete'],
        ])->save();
        $this->actingAs($agent->fresh());

        // Après la connexion : le domaine et l'abonnement visent la société de l'agent.
        $this->mountTenantRoutes();
        $this->souscrireLeLocataire();
        $this->rattacherLabonnementAuxReglages();

        $this->demande = HubPayment::forceCreate([
            'company_id' => $agent->company_id, 'hub_id' => $agent->hub_id,
            'amount' => 30000, 'description' => 'Fonds de caisse fictif', 'status' => ApprovalStatus::PENDING,
        ]);
    }

    private function rattacherLabonnementAuxReglages(): void
    {
        \Illuminate\Support\Facades\DB::table('general_settings')
            ->where('id', settings()->id)
            ->update([
                'subscription_id' => \Illuminate\Support\Facades\DB::table('subscriptions')
                    ->where('company_id', settings()->id)->orderByDesc('id')->value('id'),
            ]);
    }

    private function adresse(string $action): string
    {
        return self::HOTE . route("hub-panel.payment-request.{$action}", $this->demande->id, false);
    }

    public function test_the_agency_edits_its_own_pending_request(): void
    {
        $this->get($this->adresse('edit'))->assertOk()
            ->assertSee('Fonds de caisse fictif')
            ->assertSee(route('hub-panel.payment-request.update', $this->demande->id, false), false);

        $this->put($this->adresse('update'), ['amount' => 25000, 'description' => 'Corrigé'])->assertRedirect();
        $this->assertSame(25000.0, (float) $this->demande->fresh()->amount);
    }

    public function test_a_neighbouring_agency_request_is_out_of_reach(): void
    {
        $voisine = Hub::firstOrFail()->replicate();
        $voisine->forceFill(['name' => 'Agence voisine'])->save();
        $this->demande->forceFill(['hub_id' => $voisine->id])->save();

        $this->get($this->adresse('edit'))->assertNotFound();
        $this->put($this->adresse('update'), ['amount' => 1, 'description' => 'Détournée']);
        $this->delete($this->adresse('delete'));

        $reste = $this->demande->fresh();
        $this->assertNotNull($reste);
        $this->assertSame([30000.0, $voisine->id], [(float) $reste->amount, (int) $reste->hub_id]);
    }
}
