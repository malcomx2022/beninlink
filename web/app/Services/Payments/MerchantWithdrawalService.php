<?php

namespace App\Services\Payments;

use App\Enums\ApprovalStatus;
use App\Models\Backend\Merchant;
use App\Models\Backend\Payment;
use Closure;
use Illuminate\Support\Facades\DB;

/** Le marchand est le verrou commun aux demandes et à leur règlement. */
class MerchantWithdrawalService
{
    public function withMerchant(int $merchantId, Closure $action): bool
    {
        return DB::transaction(function () use ($merchantId, $action) {
            $merchant = Merchant::companywise()->lockForUpdate()->find($merchantId);

            return $merchant ? (bool) $action($merchant) : false;
        }, 3);
    }

    public function withPayment(int $paymentId, Closure $action, ?int $destinationMerchantId = null): bool
    {
        // Cette lecture sert uniquement à choisir le verrou, jamais à décider
        // du statut ou du montant. La ligne est relue après ce verrou.
        $merchantId = Payment::companywise()->whereKey($paymentId)->value('merchant_id');
        if (! $merchantId) {
            return false;
        }

        return DB::transaction(function () use ($merchantId, $paymentId, $action, $destinationMerchantId) {
            // La modification administrative peut changer le marchand d'une
            // demande en attente : prendre les deux verrous dans le même ordre.
            $ids = array_unique([(int) $merchantId, $destinationMerchantId ?? (int) $merchantId]);
            $merchants = Merchant::companywise()->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($merchants->count() !== count($ids)) {
                return false;
            }
            $merchant = $merchants->get((int) $merchantId);
            $payment = Payment::companywise()->where('merchant_id', $merchant->id)
                ->lockForUpdate()->find($paymentId);

            return $payment ? (bool) $action($payment, $merchant, $merchants->get($destinationMerchantId ?? (int) $merchantId)) : false;
        }, 3);
    }

    public function pendingAmount(Merchant $merchant, ?int $except = null): float
    {
        // Lecture courante MySQL : un snapshot ouvert avant l'attente du verrou
        // ne doit pas masquer la demande qui vient d'être validée.
        return (float) Payment::companywise()->where('merchant_id', $merchant->id)
            ->where('status', ApprovalStatus::PENDING)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->lockForUpdate()->get(['amount'])->sum('amount');
    }
}
