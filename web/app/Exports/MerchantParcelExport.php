<?php

namespace App\Exports;

use App\Http\Resources\MerchantParcelExportResource;
use App\Repositories\MerchantPanel\MerchantParcel\MerchantParcelInterface;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * S150 — les en-têtes de l'export (CSV / Excel) du panneau marchand parlent la langue
 * du lecteur et comptent en FCFA : le socle les écrivait en anglais, avec un « (TK) ».
 */
class MerchantParcelExport implements FromCollection,WithHeadings
{
    /**
    * @return \Illuminate\Support\Collection
    */

    public function __construct($merchantParcel)
    {
        $this->merchantParcel = $merchantParcel;
    }

    public function headings(): array
    {
        return [
            __('parcel.invoice_id'),
            __('parcel.tracking_id'),
            __('parcel.customer_name'),
            __('parcel.customer_phone'),
            __('parcel.customer_address'),
            __('parcel.status'),
            __('parcel.cash_collection') . ' (FCFA)',
            __('parcel.delivery_charge'),
            __('parcel.vat'),
            __('levels.cod_charge'),
            __('parcel.total_charge'),
            __('parcel.current_payable'),
        ];
    }

    public function collection()
    {
         return MerchantParcelExportResource::collection($this->merchantParcel);

    }
}
