<?php
namespace App\Repositories\MerchantManage\Payment;

use App\Enums\AccountHeads;
use App\Enums\ApprovalStatus;
use App\Enums\UserType;
use App\Models\Backend\Account;
use App\Models\Backend\BankTransaction;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Payment;
use App\Models\Backend\Upload;
use App\Repositories\MerchantManage\Payment\PaymentInterface;
use Carbon\Carbon;
use App\Models\MerchantPayment;
use App\Services\Payments\MerchantWithdrawalService;

class PaymentRepository implements PaymentInterface{
    use \App\Traits\GuardsForeignIdentifiers;


    public function all(){
        return Payment::companywise()->orderBy('id','desc')->paginate(10);
    }

    public function get($id){
        // S30 — lecture nue : la demande de versement d'un marchand d'une AUTRE
        // societe — montant, compte de destination, statut.
        return Payment::companywise()->find($id);
    }
    public function store($request){
        try {
            $service = app(MerchantWithdrawalService::class);
            return $service->withMerchant((int) $request->merchant, function (Merchant $merchant) use ($request, $service) {
                if (! $this->validRequest($request, $merchant, $service)) {
                    return false;
                }
                $account = $request->isprocess ? Account::companywise()->lockForUpdate()->find($request->from_account) : null;
                if ($request->isprocess && (! $account || (int) $request->amount > (float) $account->balance)) {
                    return false;
                }
                $payment = new Payment();
                $this->fillRequest($payment, $request, $merchant);
                $payment->save();
                if ($account) {
                    $this->moveSettlement($payment, $merchant, $account, -1);
                }
                return true;
            });
        } catch (\Throwable $th) {
            return false;
        }
    }

    public function edit($id){
        //
    }

    public function update($request){
        try {
            $service = app(MerchantWithdrawalService::class);
            return $service->withPayment((int) $request->id, function (Payment $payment, Merchant $oldMerchant, Merchant $merchant) use ($request, $service) {
                if ((int) $payment->status !== ApprovalStatus::PENDING
                    || ! $this->validRequest($request, $merchant, $service, $payment->id)) {
                    return false;
                }
                $account = $request->isprocess ? Account::companywise()->lockForUpdate()->find($request->from_account) : null;
                if ($request->isprocess && (! $account || (int) $request->amount > (float) $account->balance)) {
                    return false;
                }
                $this->fillRequest($payment, $request, $merchant);
                $payment->save();
                if ($account) {
                    $this->moveSettlement($payment, $merchant, $account, -1);
                }
                return true;
            }, (int) $request->merchant);
        } catch (\Throwable $th) {
            return false;
        }
    }

    public function delete($id){
        return app(MerchantWithdrawalService::class)->withPayment((int) $id, function (Payment $payment) {
            return (int) $payment->status !== ApprovalStatus::PROCESSED && (bool) $payment->delete();
        });
    }
    // Request image Store in Upload Model and image copy file attach in public/upload/user folder.
    public function file($image_id = '', $image)
    {
        try {
            $image_name = '';
            if(!blank($image)){
                $destinationPath       = public_path('uploads/reference');
                $profileImage          = date('YmdHis') . "." . safeUploadExtension($image);
                $image->move($destinationPath, $profileImage);
                $image_name            = 'uploads/reference/'.$profileImage;
            }

            if(blank($image_id)){
                $upload                = new Upload();
            }else{
                $upload                = Upload::find($image_id);
                unlink($upload->original);
            }

            $upload->original          = $image_name;
            $upload->save();
            return $upload->id;

        }
        catch (\Exception $e) {
            return false;
        }
    }


    public function getSingleMerchantPayments($merchant_id){
        return Payment::companywise()->where('merchant_id',$merchant_id)->orderBy('id','desc')->paginate(10);
    }

    public function reject($id){
        return app(MerchantWithdrawalService::class)->withPayment((int) $id, function (Payment $payment) {
            if ((int) $payment->status !== ApprovalStatus::PENDING) {
                return false;
            }
            $payment->status = ApprovalStatus::REJECT;
            return $payment->save();
        });
    }

    public function cancelReject($id){
        $service = app(MerchantWithdrawalService::class);
        return $service->withPayment((int) $id, function (Payment $payment, Merchant $merchant) use ($service) {
            if ((int) $payment->status !== ApprovalStatus::REJECT
                || ! $this->wholePositiveAmount($payment->amount)
                || (float) $payment->amount + $service->pendingAmount($merchant) > (float) $merchant->current_balance) {
                return false;
            }
            $payment->status = ApprovalStatus::PENDING;
            return $payment->save();
        });
    }

    /**
     * Regler une demande de retrait : le transporteur sort l'argent, la creance
     * du marchand s'eteint.
     *
     * Quatre garanties, ajoutees le 2026-09-05 en couvrant l'etape de tests, et
     * qui appliquent ici des decisions deja prises ailleurs :
     *
     * 1. **Une seule fois.** Aucun controle de statut : regler deux fois la
     *    meme demande sortait l'argent deux fois — creance du marchand sous
     *    zero, compte du transporteur debite du double. Meme defaut que F1 sur
     *    les recharges, du cote sortant.
     * 2. **Chez soi.** `Payment::where('id',...)` nu : un administrateur reglait
     *    la demande d'une AUTRE societe, depuis son propre compte bancaire.
     * 3. **Le compte payeur aussi.** `Account::find()` acceptait le compte d'un
     *    autre transporteur.
     * 4. **Tout ou rien**, et l'ecriture porte enfin le marchand : le socle ne
     *    renseignait pas `merchant_id` ICI (il le fait dans `store()` et
     *    `cancelProcess()`), si bien que le retrait n'apparaissait au releve
     *    d'aucun marchand — le solde baissait sans ligne pour l'expliquer.
     */
    public function processed($request){
        try {
            return app(MerchantWithdrawalService::class)->withPayment((int) $request->id, function (Payment $payment, Merchant $merchant) use ($request) {
                if ((int) $payment->status !== ApprovalStatus::PENDING
                    || ! $this->wholePositiveAmount($payment->amount)
                    || (float) $payment->amount > (float) $merchant->current_balance) {
                    return false;
                }
                if (filled($payment->merchant_account) && ! MerchantPayment::where('merchant_id', $merchant->id)
                    ->lockForUpdate()->find($payment->merchant_account)) {
                    return false;
                }
                $account = Account::companywise()->lockForUpdate()->find($request->from_account);
                if (! $account || (float) $payment->amount > (float) $account->balance) {
                    return false;
                }
                $this->moveSettlement($payment, $merchant, $account, -1);
                $payment->transaction_id = $request->transaction_id;
                $payment->from_account = $account->id;
                if ($request->reference_file) {
                    $payment->reference_file = $this->file('', $request->reference_file);
                }
                $payment->status = ApprovalStatus::PROCESSED;
                return $payment->save();
            });
        } catch (\Throwable $th) {
            return false;
        }
    }

    /**
     * Annuler un reglement : l'argent revient des deux cotes.
     *
     * Memes gardes que `processed()`, et pour la meme raison : sans controle de
     * statut, annuler une demande JAMAIS reglee creditait le marchand d'un
     * argent qu'il n'avait pas recu et rechargeait le compte du transporteur.
     */
    public function cancelProcess($id){
        try {
            return app(MerchantWithdrawalService::class)->withPayment((int) $id, function (Payment $payment, Merchant $merchant) {
                if ((int) $payment->status !== ApprovalStatus::PROCESSED) {
                    return false;
                }
                $account = Account::companywise()->lockForUpdate()->find($payment->from_account);
                if (! $account) {
                    return false;
                }
                $this->moveSettlement($payment, $merchant, $account, 1);
                $payment->status = ApprovalStatus::PENDING;
                $payment->transaction_id = null;
                $payment->from_account = null;
                return $payment->save();
            });
        } catch (\Throwable $th) {
            return false;
        }
    }


    /** Le socle stocke en DECIMAL : « 30000.00 » vaut 30000 FCFA, « 12.50 » ne se décaisse pas. */
    private function wholePositiveAmount($amount): bool
    {
        $value = (float) $amount;
        return is_finite($value) && $value > 0 && floor($value) === $value;
    }

    /** Toutes ces lectures se font sous le verrou du marchand. */
    private function validRequest($request, Merchant $merchant, MerchantWithdrawalService $service, ?int $except = null): bool
    {
        if (filter_var($request->amount, FILTER_VALIDATE_INT) === false || (int) $request->amount < 1) {
            return false;
        }
        if (filled($request->merchant_account) && ! MerchantPayment::where('merchant_id', $merchant->id)
            ->lockForUpdate()->find($request->merchant_account)) {
            return false;
        }
        return (int) $request->amount + $service->pendingAmount($merchant, $except) <= (float) $merchant->current_balance;
    }

    private function fillRequest(Payment $payment, $request, Merchant $merchant): void
    {
        $payment->company_id = $merchant->company_id;
        $payment->merchant_id = $merchant->id;
        $payment->amount = (int) $request->amount;
        $payment->merchant_account = $request->merchant_account;
        $payment->description = $request->description;
        $payment->created_by = UserType::ADMIN;
        $payment->status = $request->isprocess ? ApprovalStatus::PROCESSED : ApprovalStatus::PENDING;
        if ($request->isprocess) {
            $payment->transaction_id = $request->transaction_id;
            $payment->from_account = $request->from_account;
        }
        if ($request->reference_file) {
            $payment->reference_file = $this->file('', $request->reference_file);
        }
    }

    /** Les deux soldes et leurs traces restent dans la transaction des verrous. */
    private function moveSettlement(Payment $payment, Merchant $merchant, Account $account, int $direction): void
    {
        $type = $direction < 0 ? AccountHeads::EXPENSE : AccountHeads::INCOME;
        $statement = new MerchantStatement();
        $statement->forceFill([
            'company_id' => $merchant->company_id,
            'merchant_id' => $merchant->id,
            'type' => $type,
            'amount' => $payment->amount,
            'date' => now(),
            'note' => __('merchantmanage.payment_withdrawal'),
        ])->save();
        $merchant->current_balance = (float) $merchant->current_balance + $direction * (float) $payment->amount;
        $merchant->save();

        $transaction = new BankTransaction();
        $transaction->forceFill([
            'company_id' => $merchant->company_id,
            'account_id' => $account->id,
            'type' => $type,
            'amount' => $payment->amount,
            'date' => now(),
            'note' => __('merchantmanage.merchant_payment_withdrawal'),
        ])->save();
        $account->balance = (float) $account->balance + $direction * (float) $payment->amount;
        $account->save();
    }

    public function filter($request){
        return Payment::companywise()->where(function($query) use ($request){
            if($request->date) {
                $date = explode('To', $request->date);
                if(is_array($date)) {
                    $from   = Carbon::parse(trim($date[0]))->startOfDay()->toDateTimeString();
                    $to     = Carbon::parse(trim($date[1]))->endOfDay()->toDateTimeString();
                    $query->whereBetween('updated_at', [$from, $to]);
                }
            }

            if($request->merchant_id){
                $query->where('merchant_id',$request->merchant_id);
            }
            if($request->merchant_account){
                $query->where('merchant_account',$request->merchant_account);
            }
            if($request->from_account){
                $query->where('from_account',$request->from_account);
            }

        })->paginate(10);
    }


}
