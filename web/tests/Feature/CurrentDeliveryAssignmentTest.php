<?php

namespace Tests\Feature;

use App\Enums\ParcelStatus;
use App\Enums\StatementType;
use App\Models\Backend\CourierStatement;
use App\Models\Backend\DeliveryMan;
use App\Models\Backend\DeliverymanStatement;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Parcel;
use App\Models\Backend\ParcelEvent;
use App\Repositories\Parcel\ParcelInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Concerns\BuildsAccountingFixtures;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/** Les anciens événements ne désignent plus le livreur qui conclut la course. */
class CurrentDeliveryAssignmentTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;
    use BuildsAccountingFixtures;

    private Merchant $merchant;
    private DeliveryMan $oldDriver;
    private DeliveryMan $currentDriver;
    private Parcel $parcel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        $this->merchant = Merchant::firstOrFail();
        $this->merchant->current_balance = 0;
        $this->merchant->save();
        $this->actingAs($this->merchant->user);
        $this->oldDriver = $this->livreur('1');
        $this->currentDriver = $this->livreur('2');
        $this->parcel = $this->colisConfie($this->merchant, $this->oldDriver, 'BL-CURRENT-DRIVER');
    }

    private function historyEndingWithAssignment(): void
    {
        $this->evenement($this->parcel, $this->oldDriver, ParcelStatus::DELIVERY_RE_SCHEDULE);
        $this->evenement($this->parcel, $this->currentDriver, ParcelStatus::DELIVERY_MAN_ASSIGN);
        $this->actingAs($this->currentDriver->user);
    }

    private function historyEndingWithRescheduling(): void
    {
        $this->evenement($this->parcel, $this->oldDriver, ParcelStatus::DELIVERY_RE_SCHEDULE);
        $this->evenement($this->parcel, $this->currentDriver, ParcelStatus::DELIVERY_RE_SCHEDULE);
        $this->parcel->status = ParcelStatus::DELIVERY_RE_SCHEDULE;
        $this->parcel->save();
        $this->actingAs($this->currentDriver->user);
    }

    public function test_full_delivery_uses_the_latest_assignment_even_after_an_older_rescheduling(): void
    {
        $this->historyEndingWithAssignment();
        $this->assertTrue(app(ParcelInterface::class)->parcelDelivered($this->parcel->id, new Request()));

        $this->assertSame(0.0, (float) $this->oldDriver->fresh()->current_balance);
        $this->assertSame(self::COURSE - self::CASH, (float) $this->currentDriver->fresh()->current_balance);
        $this->assertSame([$this->currentDriver->id], DeliverymanStatement::distinct()->pluck('delivery_man_id')->all());
    }

    public function test_partial_delivery_uses_the_latest_assignment_even_after_an_older_rescheduling(): void
    {
        $this->historyEndingWithAssignment();
        $this->assertTrue(app(ParcelInterface::class)->parcelPartialDelivered($this->parcel->id, new Request(['cash_collection' => 12000])));

        $this->assertSame(0.0, (float) $this->oldDriver->fresh()->current_balance);
        $this->assertSame(self::COURSE - 12000, (float) $this->currentDriver->fresh()->current_balance);
        $this->assertSame([$this->currentDriver->id], DeliverymanStatement::distinct()->pluck('delivery_man_id')->all());
    }

    public function test_cancelling_full_delivery_reverses_the_same_driver_as_the_delivery(): void
    {
        $this->historyEndingWithRescheduling();
        $repository = app(ParcelInterface::class);
        $this->assertTrue($repository->parcelDelivered($this->parcel->id, new Request()));
        $this->actingAs($this->merchant->user);
        $this->assertTrue($repository->parcelDeliveredCancel($this->parcel->id, new Request()));

        $this->assertSame(0.0, (float) $this->oldDriver->fresh()->current_balance);
        $this->assertSame(0.0, (float) $this->currentDriver->fresh()->current_balance);
        $this->assertSame(0.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame([$this->currentDriver->id], DeliverymanStatement::distinct()->pluck('delivery_man_id')->all());
    }

    public function test_cancelling_partial_delivery_reverses_the_same_driver_as_the_delivery(): void
    {
        $this->historyEndingWithRescheduling();
        $repository = app(ParcelInterface::class);
        $this->assertTrue($repository->parcelPartialDelivered($this->parcel->id, new Request(['cash_collection' => 12000])));
        $this->actingAs($this->merchant->user);
        $this->assertTrue($repository->parcelPartialDeliveredCancel($this->parcel->id, new Request()));

        $this->assertSame(0.0, (float) $this->oldDriver->fresh()->current_balance);
        $this->assertSame(0.0, (float) $this->currentDriver->fresh()->current_balance);
        $this->assertSame(0.0, (float) $this->merchant->fresh()->current_balance);
        $this->assertSame([$this->currentDriver->id], DeliverymanStatement::distinct()->pluck('delivery_man_id')->all());
    }

    public function test_a_previous_driver_cannot_return_a_course_that_now_belongs_to_someone_else(): void
    {
        $this->historyEndingWithAssignment();
        $this->actingAs($this->oldDriver->user);
        $count = ParcelEvent::count();
        $this->assertFalse(app(ParcelInterface::class)->returntoQourier($this->parcel->id, new Request()));

        $this->assertSame($count, ParcelEvent::count());
        $this->assertSame(ParcelStatus::DELIVERY_MAN_ASSIGN, (int) $this->parcel->fresh()->status);
        $this->assertSame(0, MerchantStatement::count());
        $this->actingAs($this->currentDriver->user);
        $this->assertTrue(app(ParcelInterface::class)->returntoQourier($this->parcel->id, new Request()));
    }

    public function test_assignment_and_rescheduling_cannot_reopen_a_delivered_parcel(): void
    {
        $this->historyEndingWithAssignment();
        $repository = app(ParcelInterface::class);
        $this->assertTrue($repository->parcelDelivered($this->parcel->id, new Request()));
        $this->actingAs($this->merchant->user);
        $events = ParcelEvent::count();
        $statements = MerchantStatement::count();
        $request = new Request(['delivery_man_id' => $this->oldDriver->id, 'date' => '2026-10-20']);

        foreach (['deliverymanAssign', 'deliveryReschedule', 'deliverymanAssignCancel', 'deliveryReScheduleCancel'] as $method) {
            $this->assertFalse($repository->$method($this->parcel->id, $request), $method);
        }

        $this->assertSame(ParcelStatus::DELIVERED, (int) $this->parcel->fresh()->status);
        $this->assertSame($events, ParcelEvent::count());
        $this->assertSame($statements, MerchantStatement::count());
        $this->assertSame(self::COURSE - self::CASH, (float) $this->currentDriver->fresh()->current_balance);
    }

    public function test_assignment_and_rescheduling_can_still_be_cancelled_from_their_own_states(): void
    {
        $repository = app(ParcelInterface::class);
        $request = new Request(['delivery_man_id' => $this->currentDriver->id, 'date' => '2026-10-20']);
        $this->assertTrue($repository->deliverymanAssign($this->parcel->id, $request));
        $assignment = ParcelEvent::whereIn('parcel_status', [ParcelStatus::DELIVERY_MAN_ASSIGN, ParcelStatus::DELIVERY_RE_SCHEDULE])->sole();
        $this->assertSame($this->currentDriver->id, (int) $assignment->delivery_man_id);
        $this->assertTrue($repository->deliverymanAssignCancel($this->parcel->id, new Request()));
        $this->assertFalse($repository->deliverymanAssignCancel($this->parcel->id, new Request()));
        $this->assertSame(ParcelStatus::RECEIVED_WAREHOUSE, (int) $this->parcel->fresh()->status);

        $this->assertTrue($repository->deliveryReschedule($this->parcel->id, $request));
        $this->assertSame(ParcelStatus::DELIVERY_RE_SCHEDULE, (int) $this->parcel->fresh()->status);
        $this->assertTrue($repository->deliveryReScheduleCancel($this->parcel->id, new Request()));
        $this->assertFalse($repository->deliveryReScheduleCancel($this->parcel->id, new Request()));
        $this->assertSame(ParcelStatus::RECEIVED_WAREHOUSE, (int) $this->parcel->fresh()->status);
        $this->assertSame(0, MerchantStatement::count());
        $this->assertSame(0.0, (float) $this->currentDriver->fresh()->current_balance);
    }

    public function test_bulk_assignment_keeps_terminal_parcels_and_replaces_a_single_current_course(): void
    {
        $repository = app(ParcelInterface::class);
        $open = $this->colisConfie($this->merchant, $this->oldDriver, 'BL-OPEN-BULK');
        $this->assertTrue($repository->parcelDelivered($this->parcel->id, new Request()));
        $terminalEvents = ParcelEvent::where('parcel_id', $this->parcel->id)->count();

        $this->assertTrue($repository->deliveryManAssignMultipleParcel(new Request([
            'parcel_ids_' => [$open->id, $this->parcel->id],
            'delivery_man_id' => $this->currentDriver->id,
        ])));

        $this->assertSame(ParcelStatus::DELIVERED, (int) $this->parcel->fresh()->status);
        $this->assertSame($terminalEvents, ParcelEvent::where('parcel_id', $this->parcel->id)->count());
        $assignment = ParcelEvent::where('parcel_id', $open->id)
            ->whereIn('parcel_status', [ParcelStatus::DELIVERY_MAN_ASSIGN, ParcelStatus::DELIVERY_RE_SCHEDULE])->sole();
        $this->assertSame($this->currentDriver->id, (int) $assignment->delivery_man_id);
        $this->assertSame(ParcelStatus::DELIVERY_MAN_ASSIGN, (int) $open->fresh()->status);
    }

    /** @dataProvider changedFeeCases */
    public function test_cancellation_reverses_the_booked_fee_after_the_driver_tariff_changes(string $delivery, string $cancel, array $body): void
    {
        $this->historyEndingWithAssignment();
        $repository = app(ParcelInterface::class);
        $this->assertTrue($repository->$delivery($this->parcel->id, new Request($body)));
        $this->currentDriver->delivery_charge = 900;
        $this->currentDriver->save();
        $this->actingAs($this->merchant->user);

        $this->assertTrue($repository->$cancel($this->parcel->id, new Request()));
        $this->assertSame(0.0, (float) $this->currentDriver->fresh()->current_balance);
        $this->assertSame(0.0, (float) $this->merchant->fresh()->current_balance);
        foreach ([DeliverymanStatement::class, CourierStatement::class, MerchantStatement::class] as $statement) {
            $this->assertSame(0.0,
                (float) $statement::where('parcel_id', $this->parcel->id)->where('type', StatementType::INCOME)->sum('amount')
                    - (float) $statement::where('parcel_id', $this->parcel->id)->where('type', StatementType::EXPENSE)->sum('amount'),
                $statement);
        }
    }

    public static function changedFeeCases(): array
    {
        return [
            'livraison complète' => ['parcelDelivered', 'parcelDeliveredCancel', []],
            'livraison partielle' => ['parcelPartialDelivered', 'parcelPartialDeliveredCancel', ['cash_collection' => 12000]],
        ];
    }
}
