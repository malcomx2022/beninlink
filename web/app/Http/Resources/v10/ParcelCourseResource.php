<?php

namespace App\Http\Resources\v10;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** Fiche de course : le contrat brut des apps, sans sérialiser les comptes internes. */
class ParcelCourseResource extends JsonResource
{
    public function toArray($request)
    {
        $parcel = Arr::only($this->resource->attributesToArray(), [
            'id', 'tracking_id', 'status', 'customer_name', 'customer_phone',
            'customer_address', 'customer_lat', 'customer_long', 'invoice_no',
            'weight', 'delivery_type_id', 'cash_collection', 'delivery_charge',
            'cod_amount', 'vat_amount', 'total_delivery_amount', 'current_payable',
            'packaging_amount', 'liquid_fragile_amount', 'note', 'pickup_date',
            'delivery_date', 'pickup_address', 'pickup_phone', 'created_at', 'updated_at',
        ]);

        $merchant = $this->merchant;
        $parcel['merchant'] = $merchant ? [
            'id' => $merchant->id,
            'business_name' => $merchant->business_name,
            'address' => $merchant->address,
            'user' => $merchant->user ? [
                'name' => $merchant->user->name,
                'mobile' => $merchant->user->mobile,
            ] : null,
        ] : null;
        $parcel['merchant_shop'] = $this->merchantShop
            ? Arr::only($this->merchantShop->attributesToArray(), ['id', 'name', 'contact_no', 'address', 'merchant_lat', 'merchant_long'])
            : null;
        $parcel['delivery_category'] = $this->deliveryCategory
            ? ['id' => $this->deliveryCategory->id, 'title' => $this->deliveryCategory->title]
            : null;
        $parcel['packaging'] = $this->packaging
            ? Arr::only($this->packaging->attributesToArray(), ['id', 'name', 'price'])
            : null;

        return $parcel;
    }
}
