<?php

namespace Tests\Feature;

use App\Enums\ParcelStatus;
use App\Enums\Status;
use App\Enums\UserType;
use App\Models\Backend\DeliveryMan;
use App\Models\Backend\Merchant;
use App\Models\Backend\Parcel;
use App\Models\Backend\ParcelEvent;
use App\Models\MerchantShops;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/** Les vraies routes authentifiées ne rendent pas les comptes Eloquent des acteurs d'une course. */
class ParcelApiSerializationTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;

    private Merchant $merchant;
    private User $courier;
    private Parcel $parcel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        config(['rxcourier.api_key' => 'cle-de-test']);
        $this->merchant = Merchant::firstOrFail();
        $this->sensitive($this->merchant->user);
        $this->courier = $this->merchant->user->replicate();
        $this->courier->forceFill([
            'name' => 'Livreur test', 'email' => 'livreur-fictif@example.test',
            'unique_id' => 'L-SERIALISATION', 'user_type' => UserType::DELIVERYMAN,
            'mobile' => '2290197000001',
        ])->save();
        $this->sensitive($this->courier);
        DeliveryMan::forceCreate([
            'company_id' => $this->merchant->company_id, 'user_id' => $this->courier->id,
            'status' => Status::ACTIVE, 'delivery_charge' => 120, 'pickup_charge' => 40,
            'return_charge' => 20, 'current_balance' => 12345, 'opening_balance' => 0,
        ]);
        $this->courier = $this->courier->fresh();
        $this->parcel = Parcel::forceCreate([
            'company_id' => $this->merchant->company_id, 'merchant_id' => $this->merchant->id,
            'merchant_shop_id' => MerchantShops::firstOrFail()->id, 'category_id' => 1,
            'delivery_type_id' => 1, 'tracking_id' => 'SERIALISATION-FICTIVE',
            'customer_name' => 'Destinataire test', 'customer_phone' => '2290197000002',
            'customer_address' => 'Cotonou', 'customer_lat' => '6.36', 'customer_long' => '2.43',
            'cash_collection' => 5000, 'delivery_charge' => 500,
            'status' => ParcelStatus::DELIVERY_MAN_ASSIGN,
        ]);
        ParcelEvent::forceCreate([
            'parcel_id' => $this->parcel->id, 'parcel_status' => ParcelStatus::DELIVERY_MAN_ASSIGN,
            'delivery_man_id' => $this->courier->deliveryman->id,
            'pickup_man_id' => $this->courier->deliveryman->id,
            'transfer_delivery_man_id' => $this->courier->deliveryman->id,
            'created_by' => $this->merchant->user_id, 'note' => 'Preuve fictive',
            'delivered_image' => 'uploads/test-photo.jpg', 'signature_image' => 'uploads/test-signature.png',
        ]);
    }

    /** Données fictives présentes en base : le test ne passe pas par absence de données sensibles. */
    private function sensitive(User $user): void
    {
        $user->forceFill([
            'otp' => 314159, 'salary' => 67890,
            'device_token' => 'jeton-appareil-fictif-interne', 'web_token' => 'jeton-web-fictif-interne',
            'permissions' => ['utilisateur_update'],
        ])->save();
        $this->assertNotNull($user->fresh()->otp_expires_at);
    }

    private function read(string $path): array
    {
        $response = $this->getJson('/api/v10/' . $path, ['apiKey' => 'cle-de-test'])->assertOk()->assertJsonPath('success', true);
        $data = $response->json('data');
        $this->safe($data);

        return $data;
    }

    private function safe(array $data): void
    {
        foreach ($data as $key => $value) {
            $this->assertNotContains($key, [
                'otp', 'otp_expires_at', 'password', 'remember_token', 'device_token',
                'web_token', 'salary', 'permissions', 'unique_id', 'facebook_id', 'google_id',
            ], 'Une donnée interne a été sérialisée : ' . $key);
            if (is_array($value)) {
                $this->safe($value);
            }
        }
    }

    public function test_courier_detail_keeps_course_contacts_coordinates_and_proofs_without_internal_accounts(): void
    {
        Sanctum::actingAs($this->courier, ['deliveryman']);
        $data = $this->read('deliveryman/parcel/details/' . $this->parcel->id);
        $this->assertSame('2290197000002', $data['parcel']['customer_phone']);
        $this->assertSame('6.36', $data['parcel']['customer_lat']);
        $this->assertSame('2.43', $data['parcel']['customer_long']);
        $this->assertEquals(5000, $data['parcel']['cash_collection']);
        $this->assertSame(['name' => $this->merchant->user->name, 'mobile' => $this->merchant->user->mobile], $data['parcel']['merchant']['user']);
        $this->assertArrayNotHasKey('current_balance', $data['parcel']['merchant']);
        $event = $data['parcelEvents'][0];
        $this->assertSame('Preuve fictive', $event['note']);
        $this->assertSame($this->merchant->user->name, $event['created_by']);
        foreach (['delivery_man', 'pickup_man', 'transfer_delivery_man'] as $relation) {
            $this->assertSame($this->courier->name, $event[$relation]);
        }
        $history = json_encode($data['parcelEvents'], JSON_THROW_ON_ERROR);
        foreach (['"user"', '"mobile"', '"email"'] as $field) {
            $this->assertStringNotContainsString($field, $history);
        }
        $this->assertSame(static_asset('uploads/test-photo.jpg'), $event['delivered_image']);
        $this->assertSame(static_asset('uploads/test-signature.png'), $event['signature_image']);
        $this->assertNotEmpty($event['created_at']);
    }

    public function test_courier_index_serializes_the_same_safe_course_and_excludes_unassigned_parcels(): void
    {
        $foreign = $this->parcel->replicate();
        $foreign->tracking_id = 'COLIS-NON-CONFIE';
        $foreign->save();
        Sanctum::actingAs($this->courier, ['deliveryman']);
        $data = $this->read('deliveryman/parcel/index');
        $this->assertSame([$this->parcel->id], array_column($data['parcels'], 'id'));
        $this->assertSame('Destinataire test', $data['parcels'][0]['customer_name']);
        $this->getJson('/api/v10/deliveryman/parcel/details/' . $foreign->id, ['apiKey' => 'cle-de-test'])->assertNotFound();
    }

    public function test_merchant_form_references_keep_contact_and_pricing_data_without_internal_user(): void
    {
        $this->parcel->update(['status' => ParcelStatus::PENDING]);
        Sanctum::actingAs($this->merchant->user, ['merchant']);
        foreach (['parcel/create', 'parcel/edit/' . $this->parcel->id] as $path) {
            $data = $this->read($path);
            $this->assertSame($this->merchant->id, $data['merchant']['id']);
            $this->assertSame($this->merchant->cod_charges, $data['merchant']['cod_charges']);
            $this->assertEquals($this->merchant->wallet_balance, $data['merchant']['wallet_balance']);
            $this->assertSame(['name' => $this->merchant->user->name, 'mobile' => $this->merchant->user->mobile], $data['merchant']['user']);
            $this->assertNotEmpty($data['shops']);
        }
    }

    public function test_merchant_details_logs_index_and_filter_never_return_internal_actor_accounts(): void
    {
        Sanctum::actingAs($this->merchant->user, ['merchant']);
        foreach (['parcel/details/', 'parcel/logs/'] as $path) {
            $data = $this->read($path . $this->parcel->id);
            $this->assertSame('2290197000002', $data['parcel']['customer_phone']);
            $this->assertSame('Livreur test', $data['parcelEvents'][0]['delivery_man']);
            $this->assertSame('2290197000001', $data['parcelEvents'][0]['delivery_phone']);
            $this->assertSame(static_asset('uploads/test-photo.jpg'), $data['parcelEvents'][0]['delivered_image']);
            $this->assertSame(static_asset('uploads/test-signature.png'), $data['parcelEvents'][0]['signature_image']);
        }
        foreach (['parcel/index', 'parcel/filter'] as $path) {
            $data = $this->read($path);
            $this->assertSame([$this->parcel->id], array_column($data['parcels'], 'id'));
            $this->assertSame($this->merchant->user->mobile, $data['parcels'][0]['merchant_mobile']);
        }
    }
}
