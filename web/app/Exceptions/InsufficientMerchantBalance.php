<?php

namespace App\Exceptions;

/**
 * Le solde du marchand ne couvre pas ce retrait, une fois retranchées ses
 * demandes encore en attente.
 *
 * Revue finale 2026-10-13 (P1) — les deux contrôleurs (API et panneau
 * marchand) comparaient `montant + en attente` au solde AVANT d'ouvrir la
 * transaction : deux demandes simultanées voyaient le même disponible et
 * passaient toutes deux. Le contrôle vit désormais aussi dans le dépôt, sous
 * le verrou de la ligne du marchand, et remonte sous cette forme pour que
 * chaque appelant réponde dans sa langue : 422 côté API, message côté web.
 * Même forme que `InsufficientWalletBalance` (création de colis).
 */
class InsufficientMerchantBalance extends \Illuminate\Validation\ValidationException
{
    public function __construct(
        public readonly int $merchantId,
        public readonly float $required,
        public readonly float $available,
    ) {
        $validator = \Illuminate\Support\Facades\Validator::make([], []);
        $validator->errors()->add('amount', __('merchantmanage.not_enough_balance'));
        parent::__construct($validator);
    }
}
