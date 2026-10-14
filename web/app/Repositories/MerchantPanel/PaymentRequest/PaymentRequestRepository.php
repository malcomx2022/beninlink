<?php
namespace App\Repositories\MerchantPanel\PaymentRequest;

use App\Enums\ApprovalStatus;
use App\Enums\UserType;
use App\Exceptions\InsufficientMerchantBalance;
use App\Models\Backend\Payment;
use App\Models\Backend\Merchant;
use App\Models\MerchantPayment;
use App\Services\Payments\MerchantWithdrawalService;
use App\Repositories\MerchantPanel\PaymentRequest\PaymentRequestInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * S7 — une demande de retrait n'est lisible, modifiable et supprimable que
 * par le marchand qui l'a déposée. Le socle lisait `Payment::where('id')`
 * nu (montant, compte destinataire, statut d'un autre marchand).
 */
class PaymentRequestRepository implements PaymentRequestInterface {

    private function ownedPayments(){
        return Payment::companywise()->where('merchant_id', Auth::user()->merchant?->id);
    }

    /**
     * Revue 2026-10-13 — ce que le marchand connecté a DÉJÀ promis sur son solde :
     * la somme de ses retraits encore en attente, hors celui qu'il modifie. Le
     * socle comparait chaque demande seule au solde : trois demandes de 100 000
     * sur un solde de 100 000 passaient toutes, et chacune se réglait. Lue par
     * l'API et par le panneau marchand, qui partagent ce dépôt.
     */
    public function montantEnAttente(?int $sauf = null): float
    {
        return (float) $this->ownedPayments()
            ->where('status', ApprovalStatus::PENDING)
            ->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))
            ->sum('amount');
    }

    public function all(){
        //
    }

    public function get($id){
        return $this->ownedPayments()->find($id);
    }

    public function store($request){
        try {
            return $this->savePending($request);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $th) {
            return false;
        }
    }
    public function edit($id){
        //
    }

    public function update($request){
        try {
            return $this->savePending($request, (int) $request->id);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $th) {
            return false;
        }
    }

    public function delete($id){
        return app(MerchantWithdrawalService::class)->withPayment((int) $id, function (Payment $payment) {
            return (int) $payment->merchant_id === (int) Auth::user()->merchant?->id
                && (int) $payment->status === ApprovalStatus::PENDING
                && (bool) $payment->delete();
        });
    }

    private function savePending($request, ?int $paymentId = null): bool
    {
        $service = app(MerchantWithdrawalService::class);

        return $service->withMerchant((int) Auth::user()->merchant?->id, function (Merchant $merchant) use ($request, $paymentId, $service) {
            $account = MerchantPayment::where('merchant_id', $merchant->id)
                ->lockForUpdate()->find($request->merchant_account);
            if (! $account) {
                return false; // S81 : le compte appartient toujours au marchand.
            }

            $payment = $paymentId === null ? new Payment() : $this->ownedPayments()->lockForUpdate()->find($paymentId);
            if (! $payment || ($paymentId !== null && (int) $payment->status !== ApprovalStatus::PENDING)) {
                return false;
            }

            if (filter_var($request->amount, FILTER_VALIDATE_INT) === false || (int) $request->amount < 1) {
                return false;
            }
            $pending = $service->pendingAmount($merchant, $paymentId);
            $available = (float) $merchant->current_balance - $pending;
            if ((int) $request->amount > $available) {
                throw new InsufficientMerchantBalance((int) $merchant->id, (float) $request->amount, $available);
            }

            $payment->company_id = $merchant->company_id;
            $payment->merchant_id = $merchant->id;
            $payment->amount = (int) $request->amount;
            $payment->merchant_account = $account->id;
            $payment->description = $request->description;
            $payment->created_by = UserType::MERCHANT;
            $payment->status = ApprovalStatus::PENDING;

            return $payment->save();
        });
    }

}
