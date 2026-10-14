<?php

use App\Enums\InvoiceStatus;
use App\Models\Backend\Merchantpanel\Invoice;

return [
    'id' => 'ID',
    InvoiceStatus::PAID => 'PAYÉ',
    InvoiceStatus::UNPAID => 'NON PAYÉ',
    InvoiceStatus::PROCESSING => 'EN TRAITEMENT',
    'paid_out' => 'Payé',
    'invoice' => 'Facture',
    'status_updated' => 'Le statut de la facture a été mis à jour avec succès',
    'status_update' => 'Mise à jour du statut',
    'paid_invoice' => 'Facture payée',
    'invoice_generated_successfully' => 'Facture générée avec succès',
    'invoice_generate_menually' => 'Générer une facture',
    'generate' => 'Générer',
    'invoice_description' => 'Après avoir cliqué sur le bouton Générer, la facture sera générée en fonction de la période de paiement du marchand.',
    'not_found' => 'Facture introuvable',
    // S150 : l'export Excel d'un relevé (InvoiceExport) parle la langue du lecteur, en FCFA.
    'export_customer' => 'Client',
    'export_address' => 'Adresse du client',
    'export_status' => 'Statut',
    'export_date' => 'Date',
    'export_amount' => 'Montant encaissé (FCFA)',
    'export_fees' => 'Frais (FCFA)',
    'export_merchant' => 'Marchand :',
    'export_location' => 'Adresse :',
    'export_date_label' => 'Date :',
    'export_total' => 'Total',
    'export_net_amount' => 'Montant net',
    'export_total_fees' => 'Total des frais',
    'export_accounting_signature' => 'Signature de la comptabilité :',
    'export_merchant_signature' => 'Signature du marchand :',
];