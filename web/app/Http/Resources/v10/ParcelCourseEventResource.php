<?php

namespace App\Http\Resources\v10;

use Illuminate\Http\Resources\Json\JsonResource;

/** Historique de course : noms et preuves, aucun compte utilisateur sérialisé. */
class ParcelCourseEventResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'parcel_id' => $this->parcel_id,
            'parcel_status' => $this->parcel_status === null ? null : (int) $this->parcel_status,
            'parcel_status_name' => __('parcelLogs.' . $this->parcel_status),
            'note' => $this->note,
            'created_at' => $this->created_at,
            'delivered_image' => $this->delivered_image ? static_asset($this->delivered_image) : null,
            'signature_image' => $this->signature_image ? static_asset($this->signature_image) : null,
            'hub' => $this->hub?->name,
            'delivery_man' => $this->deliveryMan?->user?->name,
            'pickup_man' => $this->pickupman?->user?->name,
            'transfer_delivery_man' => $this->transferDeliveryman?->user?->name,
            'created_by' => $this->user?->name,
        ];
    }
}
