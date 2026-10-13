<?php

namespace App\Http\Controllers\Backend\MerchantPanel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\StoreRequest;
use App\Models\Backend\Wallet;
use App\Repositories\Wallet\WalletInterface;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WalletController extends Controller
{
    protected $repo;
    public function __construct(WalletInterface $repo)
    {
        $this->repo   = $repo;
    }
    public function index(Request $request){
        $wallets                  = $this->repo->get($request);
        $recharge_transactions    = $this->repo->recharges($request);
        return view('backend.merchant_panel.mywallet.index',compact('wallets','request','recharge_transactions'));
    }
    public function recharge(\App\Services\Payments\FedaPayGateway $fedapay){
        // Bouton Mobile Money affiché si la passerelle répond ET n'a pas été
        // coupée depuis Réglages → Pay-out (F2). `isConfigured()` seul ne
        // suffisait pas : il retombe sur la clé plateforme, donc le bouton
        // apparaissait chez tout le monde sans qu'on puisse le retirer.
        $fedapayEnabled = $fedapay->isEnabled(settings()->id);
        return view('backend.merchant_panel.mywallet.recharge', compact('fedapayEnabled'));
    }

    public function rechargeAdd(Request $request){
         $validator = Validator::make($request->all(),[
            'amount'   => ['required','numeric','gt:0']
         ]);
        
         if($validator->fails()): 
            Toastr::error($validator->errors()->first(),__('message.error'));
            return redirect()->back()->withErrors($validator->errors());
         endif;
     
        if($wallet = $this->repo->store($request)):
            // $this->repo->approved($wallet->id);
            Toastr::success(__('parcel.wallet_addedd_successfully'),__('message.success'));
            return redirect()->back();
        endif;

        Toastr::error(__('parcel.error_msg'),__('message.error'));
        return redirect()->back();
    }
 
    //admin panel
    public function requestIndex(Request $request){
      
        $wallets                  = $this->repo->get($request);
        $recharge_transactions    = $this->repo->recharges($request);
        return view('backend.wallet_request.index',compact('wallets','request','recharge_transactions'));
    }
 
    /**
     * Le portefeuille visé appartient-il à la société connectée ?
     *
     * ⚠️ `approved()`, `rejected()` et `delete()` adressent la ligne par son
     * identifiant **sans scope de société** — et ce n'est pas un oubli côté
     * service : le webhook FedaPay les appelle sans session, la société venant
     * alors de la transaction. Mais les trois routes d'administration, elles,
     * ont une session : sans ce garde, un administrateur de la société A
     * pouvait approuver, rejeter ou supprimer la recharge d'un marchand de la
     * société B en forgeant l'identifiant, donc déplacer de l'argent chez elle.
     */
    private function proprieteVerifiee($id): void
    {
        abort_if(blank(Wallet::companywise()->find($id)), 404);
    }

    public function approve($id){
        $this->proprieteVerifiee($id);

        // Revue 2026-10-13 — une recharge FedaPay en attente est une transaction que
        // le marchand n'a PAS payée (ou pas encore) : seul le webhook signé la crédite
        // (« seule source de vérité »). Le bouton « Approuver » de la liste la
        // créditait pourtant sans argent, comme une recharge hors ligne.
        if (Wallet::companywise()->whereKey($id)->where('source', 'FedaPay')->exists()):
            Toastr::error(__('parcel.wallet_fedapay_manual_approval_refused'),__('message.error'));
            return redirect()->back();
        endif;

        if($this->repo->approved($id)):
            Toastr::success(__('parcel.wallet_request_approved_successfully'));
            return redirect()->route('wallet.request.index');
        else:
            Toastr::error(__('parcel.error_msg'),__('message.error'));
            return redirect()->back();
        endif;
    }
 
    public function reject($id){
        $this->proprieteVerifiee($id);

        if($this->repo->rejected($id)):
            Toastr::success(__('parcel.wallet_request_rejected_successfully'));
            return redirect()->route('wallet.request.index');
        else:
            Toastr::error(__('parcel.error_msg'),__('message.error'));
            return redirect()->back();
        endif;
    }


    //admin wallet  
 
    public function adminstore(StoreRequest $request)
    {
      
        if($this->repo->adminstore($request)):
            Toastr::success(__('parcel.wallet_recharge_successfully'),__('message.success'));
            return redirect()->route('wallet.request.index');
        else:
            Toastr::error(__('parcel.error_msg'),__('message.error'));
            return redirect()->back();
        endif;
    }
    
    public function delete($id)
    {
        $this->proprieteVerifiee($id);

        if($this->repo->delete($id)):
            Toastr::success(__('parcel.wallet_recharge_update_successfully'),__('message.success'));
            return redirect()->back();
        else:
            Toastr::error(__('Something went wrong.'), __('message.error'));
            return redirect()->back();
        endif;
    }


}
