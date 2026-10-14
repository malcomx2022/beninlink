<?php

namespace App\Http\Controllers\Api\V10;

use App\Exceptions\InsufficientMerchantBalance;
use App\Http\Controllers\Controller;
use App\Http\Requests\MerchantPanel\PaymentRequest\StoreRequest;
use App\Http\Resources\v10\PaymentResource;
use App\Models\Backend\Merchant;
use App\Models\Backend\Payment;
use App\Models\MerchantPayment;
use App\Repositories\MerchantManage\Payment\PaymentInterface;
use App\Repositories\MerchantPanel\PaymentRequest\PaymentRequestInterface;
use App\Traits\ApiReturnFormatTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Enums\ApprovalStatus;
use Illuminate\Support\Facades\Validator;

class PaymentRequestController extends Controller
{
    use ApiReturnFormatTrait;
    protected $repo;
    protected $merchantPayments;
    public function __construct(PaymentInterface $merchantPayments,PaymentRequestInterface $repo)
    {
        $this->merchantPayments=$merchantPayments;
        $this->repo=$repo;
    }
    public function index(){
        try {
            $payments  =  $this->merchantPayments->getSingleMerchantPayments(auth()->user()->merchant->id);
            return $this->responseWithSuccess(__('paymentrequest.title'), ['payments'=> PaymentResource::collection($payments)], 200);
        }catch (\Exception $exception){
            return $this->responseWithError(__('paymentrequest.title'), [], 500);

        }
    }

    public function create(){
        $merchant           = Merchant::find(auth()->user()->merchant->id);
        $merchantAccounts   = MerchantPayment::where('merchant_id',$merchant->id)->get();

        try {
            return $this->responseWithSuccess(__('paymentrequest.title'), ['merchant'=> $merchant, 'merchantAccounts' => $merchantAccounts], 200);
        }catch (\Exception $exception){
            return $this->responseWithError(__('paymentrequest.title'), [], 500);
        }

    }

    public function store(Request $request){

        $validator = new StoreRequest();
        $validator = Validator::make($request->all(), $validator->rules());

        if ($validator->fails()) {
            return $this->responseWithError(__('paymentrequest.title'), ['message' => $validator->errors()], 422);
        }
        $account = auth()->user()->merchant;
        $balance = (double) $account->current_balance;
        // Revue 2026-10-13 — chaque demande était comparée SEULE au solde : trois
        // demandes de 100 000 sur un solde de 100 000 passaient toutes, et chacune
        // se réglait. Le solde disponible retranche les demandes encore en attente.
        if((double) $request->amount + $this->repo->montantEnAttente() > $balance){
            return $this->responseWithError(__('merchantmanage.not_enough_balance'), [], 422);
        }
        if(!$this->ownsAccount($request->merchant_account)){
            return $this->responseWithError(__('paymentrequest.title'), ['message' => ['merchant_account' => [__('validation.exists', ['attribute' => 'merchant_account'])]]], 422);
        }

        try {
            $enregistre = $this->repo->store($request);
        } catch (InsufficientMerchantBalance $e) {
            // Le disponible a changé entre la comparaison ci-dessus et le verrou (revue finale, P1).
            return $this->responseWithError(__('merchantmanage.not_enough_balance'), [], 422);
        }
        if($enregistre){
            return $this->responseWithSuccess(__('paymentrequest.added_msg'), [], 200);
        }else{
            return $this->responseWithError(__('paymentrequest.error_msg'), [], 500);
        }

    }

    public function edit($id){
        $singlePayment      = $this->repo->get($id);
        if (blank($singlePayment)) {
            return $this->responseWithError(__('paymentrequest.error_msg'), [], 404);
        }
        $merchantAccounts   = MerchantPayment::where('merchant_id',auth()->user()->merchant->id)->get();
        return $this->responseWithSuccess(__('paymentrequest.title'), ['payment'=> new PaymentResource($singlePayment), 'merchantAccounts'=> $merchantAccounts], 200);
    }

    public function update(Request $request,$id){

        $validator = new StoreRequest();
        $validator = Validator::make($request->all(), $validator->rules());

        if ($validator->fails()) {
            return $this->responseWithError(__('paymentrequest.title'), ['message' => $validator->errors()], 422);
        }

        $payment            = $this->repo->get($id);
        if (blank($payment)) {
            return $this->responseWithError(__('paymentrequest.error_msg'), [], 404);
        }
        if($payment->status == ApprovalStatus::PENDING){
            $account=auth()->user()->merchant;
            $balance=(double) $account->current_balance;

            // Les autres demandes en attente comptent ; celle-ci est remplacée.
            if((double) $request->amount + $this->repo->montantEnAttente($payment->id) > $balance){
                return $this->responseWithError(__('merchantmanage.not_enough_balance'), [], 422);
            }
            if(!$this->ownsAccount($request->merchant_account)){
                return $this->responseWithError(__('paymentrequest.title'), ['message' => ['merchant_account' => [__('validation.exists', ['attribute' => 'merchant_account'])]]], 422);
            }

            // Revue 2026-10-13 (forme S83) — le dépôt relit la demande par `$request->id` :
            // l'URL vérifiée « en attente » et le corps pouvaient désigner deux demandes,
            // dont une déjà réglée. La ressource est celle de l'URL, point.
            $request->merge(['id' => $payment->id]);
            try {
                $modifie = $this->repo->update($request);
            } catch (InsufficientMerchantBalance $e) {
                return $this->responseWithError(__('merchantmanage.not_enough_balance'), [], 422);
            }
            if($modifie){
                return $this->responseWithSuccess(__('paymentrequest.update_msg'), [], 200);
            }else{
                return $this->responseWithError(__('paymentrequest.error_msg'), [], 500);
            }

        } else {
            return $this->responseWithError(__('paymentrequest.error_msg'), [], 500);
        }

    }

    public function delete($id){

        try {

            $payment = $this->repo->get($id);
            if (blank($payment)) {
                return $this->responseWithError(__('paymentrequest.error_msg'), [], 404);
            }
            if($payment->status == ApprovalStatus::PENDING){
                $this->repo->delete($id);
                return $this->responseWithSuccess(__('paymentrequest.deleted_msg'), [], 200);
            } else {
                return $this->responseWithError(__('paymentrequest.error_msg'), [], 500);
            }
        }catch (\Exception $exception) {
            return $this->responseWithError(__('paymentrequest.error_msg'), [], 500);

        }
    }

    /**
     * Le compte de règlement désigné doit appartenir au marchand connecté.
     *
     * Le socle enregistrait `merchant_account` tel quel : un marchand pouvait
     * désigner le compte d'un autre, et `PaymentResource` lui en renvoyait
     * ensuite le détail (banque, numéro, titulaire) dans sa propre liste.
     */
    private function ownsAccount($accountId): bool
    {
        return MerchantPayment::where('merchant_id', auth()->user()->merchant->id)
            ->where('id', $accountId)
            ->exists();
    }

}
