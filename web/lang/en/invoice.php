<?php

use App\Enums\InvoiceStatus;
use App\Models\Backend\Merchantpanel\Invoice;

return [
            'id'                      => 'ID',
            InvoiceStatus::PAID       => 'PAID',
            InvoiceStatus::UNPAID     => 'UNPAID',
            InvoiceStatus::PROCESSING => 'PROCESSING',
            'paid_out'                => 'Paid Out',
            'invoice'                 => 'Invoice',
            'status_updated'          => 'Invoice Status Updated successfully',
            'status_update'           => 'Status Update',
            'paid_invoice'            => 'Paid invoice',

            'invoice_generated_successfully' => 'Invoice Generated successfully',
            'invoice_generate_menually' => 'Invoice Generate',
            'generate'                 => 'Generate',
            'invoice_description'     =>'After clicking the Generate button, the invoice will be generated depending on the payment period of the merchant.',


           'not_found' => 'Invoice not found',
            // S150: the statement Excel export (InvoiceExport) speaks the reader's language.
            'export_customer' => 'Customer',
            'export_address' => 'Customer address',
            'export_status' => 'Status',
            'export_date' => 'Date',
            'export_amount' => 'Amount collected (FCFA)',
            'export_fees' => 'Fees (FCFA)',
            'export_merchant' => 'Merchant:',
            'export_location' => 'Address:',
            'export_date_label' => 'Date:',
            'export_total' => 'Total',
            'export_net_amount' => 'Net amount',
            'export_total_fees' => 'Total fees',
            'export_accounting_signature' => 'Accounting signature:',
            'export_merchant_signature' => 'Merchant signature:',
];
