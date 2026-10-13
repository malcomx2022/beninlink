<?php

namespace App\Http\Resources\v10;

use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        // Revue 2026-10-13 — le compte de versement d'une demande peut avoir été
        // supprimé depuis (`payment-account/delete/{id}`) : la liste des retraits
        // tombait alors en 500. Les champs du compte sont rendus `null`, la
        // demande reste lisible (montant, statut, date).
        $compte = $this->merchantAccount;

        return [
            "id"                => $this->id,
            "transaction_id"    => (string)$this->transaction_id,
            "description"       => $this->description,
            "amount"            => (string) $this->amount,
            "currency"          => settings()->currency,
            "payment_method"    => $compte?->payment_method,
            "paymentMethodName" => $compte ? __('merchant.'.$compte->payment_method) : null,
            "bank_name"         => $compte?->bank_name,
            "holder_name"       => $compte?->holder_name,
            "account_no"        => $compte ? (string) $compte->account_no : null,
            "branch_name"       => $compte?->branch_name,
            "routing_no"        => $compte ? (string) $compte->routing_no : null,
            "mobile_company"    => $compte?->mobile_company,
            "mobile_no"         => $compte?->mobile_no,
            "account_type"      => $compte?->account_type,
            "status"            => (int) $this->status,
            "statusName"        => trans("approvalstatus.".$this->status),
            'request_date'      => dateTimeFormat($this->created_at),
            'created_at'        => dateTimeFormat($this->created_at),
            'updated_at'        => dateTimeFormat($this->updated_at),
        ];
    }

}
