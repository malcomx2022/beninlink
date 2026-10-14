<?php

namespace Tests\Feature;

use App\Enums\ParcelStatus;
use App\Enums\StatementType;
use App\Enums\Status;
use App\Enums\UserType;
use App\Models\Backend\DeliveryMan;
use App\Models\Backend\DeliverymanStatement;
use App\Models\Backend\Merchant;
use App\Models\Backend\Parcel;
use App\Models\Backend\ParcelEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

class DeliverymanProfileCountersTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;

    public function test_profile_counts_current_courses_like_dashboard_instead_of_financial_movements(): void
    {
        $this->seedTenant();
        config(['rxcourier.api_key' => 'cle-profil-test']);
        $merchant = Merchant::firstOrFail();
        $courier = User::forceCreate([
            'company_id' => $merchant->company_id, 'name' => 'Livreur compteurs fictifs',
            'mobile' => '2290197000011', 'user_type' => UserType::DELIVERYMAN,
            'status' => Status::ACTIVE, 'permissions' => [],
        ]);
        $deliveryman = DeliveryMan::forceCreate([
            'company_id' => $merchant->company_id, 'user_id' => $courier->id,
            'status' => Status::ACTIVE, 'delivery_charge' => 0, 'pickup_charge' => 0,
            'return_charge' => 0, 'current_balance' => 0, 'opening_balance' => 0,
        ]);
        foreach ([
            ParcelStatus::DELIVERY_MAN_ASSIGN, ParcelStatus::DELIVERY_RE_SCHEDULE,
            ParcelStatus::DELIVERED, ParcelStatus::PARTIAL_DELIVERED,
            ParcelStatus::RETURN_TO_COURIER, ParcelStatus::RETURN_TO_COURIER,
            ParcelStatus::RETURN_TO_COURIER_CANCEL, ParcelStatus::DELIVERED_CANCEL,
        ] as $index => $status) {
            $parcel = Parcel::forceCreate([
                'company_id' => $merchant->company_id, 'merchant_id' => $merchant->id,
                'customer_name' => 'Client fictif', 'customer_phone' => '2290197000012',
                'customer_address' => 'Cotonou', 'category_id' => 1, 'delivery_type_id' => 1,
                'tracking_id' => 'COMPTEUR-' . $index, 'status' => $status,
            ]);
            ParcelEvent::forceCreate([
                'parcel_id' => $parcel->id, 'parcel_status' => ParcelStatus::DELIVERY_MAN_ASSIGN,
                'delivery_man_id' => $deliveryman->id, 'created_by' => $courier->id,
            ]);
            if ($status === ParcelStatus::PARTIAL_DELIVERED) {
                // Une livraison partielle porte deux remises comptables, pas deux retours.
                foreach ([500, 750] as $amount) {
                    DeliverymanStatement::forceCreate([
                        'company_id' => $merchant->company_id, 'parcel_id' => $parcel->id,
                        'delivery_man_id' => $deliveryman->id, 'type' => StatementType::INCOME,
                        'cash_collection' => 1, 'amount' => $amount,
                    ]);
                }
            }
        }
        // Une course d'un autre livreur ne doit compter dans aucun indicateur.
        $unassigned = Parcel::forceCreate([
            'company_id' => $merchant->company_id, 'merchant_id' => $merchant->id,
            'customer_name' => 'Autre course', 'customer_address' => 'Cotonou',
            'tracking_id' => 'COMPTEUR-AUTRE', 'status' => ParcelStatus::RETURN_TO_COURIER,
        ]);
        Sanctum::actingAs($courier->fresh(), ['deliveryman']);
        $profile = $this->getJson('/api/v10/deliveryman/profile', ['apiKey' => 'cle-profil-test'])
            ->assertOk()->assertJsonPath('data.delivery_in_progress', 2)
            ->assertJsonPath('data.completed_delivered', 2)
            ->assertJsonPath('data.canceled_delivered', 2)->json('data');
        $dashboard = $this->getJson('/api/v10/deliveryman/dashboard', ['apiKey' => 'cle-profil-test'])->assertOk()->json('data');
        $this->assertSame($profile['canceled_delivered'], count($dashboard['return_to_courier']));
        $this->assertSame($profile['completed_delivered'], count($dashboard['delivered']));
        $this->assertSame($profile['delivery_in_progress'], count($dashboard['deliveryman_assign']) + count($dashboard['deliveryman_re_schedule']));
        $this->assertNotContains($unassigned->id, array_column($dashboard['return_to_courier'], 'id'));
    }
}
