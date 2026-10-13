<?php

namespace App\Http\Resources\v10;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** Événement brut consommé par l'app livreur, avec les seuls contacts utiles à la course. */
class ParcelCourseEventResource extends JsonResource
{
    public function toArray($request)
    {
        $event = Arr::only($this->resource->attributesToArray(), [
            'id', 'parcel_id', 'parcel_status', 'note', 'created_at', 'updated_at',
            'delivery_man_id', 'pickup_man_id', 'transfer_delivery_man_id', 'hub_id',
        ]);
        $event['delivered_image'] = $this->delivered_image ? static_asset($this->delivered_image) : null;
        $event['signature_image'] = $this->signature_image ? static_asset($this->signature_image) : null;
        $event['delivery_man'] = self::contact($this->deliveryMan);
        $event['pickupman'] = self::contact($this->pickupman);
        $event['transfer_deliveryman'] = self::contact($this->transferDeliveryman);
        $event['hub'] = $this->hub
            ? Arr::only($this->hub->attributesToArray(), ['id', 'name', 'phone', 'address'])
            : null;
        $event['user'] = $this->user ? ['name' => $this->user->name] : null;

        return $event;
    }

    private static function contact($deliveryman): ?array
    {
        return $deliveryman ? [
            'id' => $deliveryman->id,
            'user' => $deliveryman->user ? [
                'name' => $deliveryman->user->name,
                'mobile' => $deliveryman->user->mobile,
            ] : null,
        ] : null;
    }
}
