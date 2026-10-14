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
class InsufficientMerchantBalance extends \Exception
{
    public function __construct(
        public readonly int $merchantId,
        public readonly float $required,
        public readonly float $available,
    ) {
        parent::__construct(sprintf(
            'Solde insuffisant pour le retrait du marchand %d : %s demandés, %s disponibles.',
            $merchantId,
            $required,
            $available,
        ));
    }
}
