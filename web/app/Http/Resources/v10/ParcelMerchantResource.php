<?php

namespace App\Http\Resources\v10;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** Paramètres du marchand dans ses formulaires colis, sans le compte utilisateur brut. */
class ParcelMerchantResource extends JsonResource
{
    public function toArray($request)
    {
        $merchant = Arr::only($this->resource->attributesToArray(), [
            'id', 'business_name', 'merchant_unique_id', 'address', 'vat', 'vat_status',
            'cod_charges', 'wallet_balance', 'wallet_use_activation', 'current_balance',
        ]);
        $merchant['user'] = $this->user ? [
            'name' => $this->user->name,
            'mobile' => $this->user->mobile,
        ] : null;

        return $merchant;
    }
}
