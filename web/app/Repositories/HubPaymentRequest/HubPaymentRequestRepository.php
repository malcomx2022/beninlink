<?php
namespace App\Repositories\HubPaymentRequest;

use App\Enums\ApprovalStatus;
use App\Enums\UserType;
use App\Models\Backend\HubPayment;
use App\Models\Backend\Hub;
use App\Repositories\HubPaymentRequest\HubPaymentRequestInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class HubPaymentRequestRepository implements HubPaymentRequestInterface {

    /**
     * Revue 2026-12-25 — la demande de SON agence, encore en attente, sous verrou.
     * Le perimetre s'arretait a la societe : une agence reecrivait la demande
     * d'une autre, et la rattachait a elle. Le statut n'etait lu que dans le
     * controleur, avant le verrou.
     */
    private function demandeVerrouillee($id): ?HubPayment
    {
        return HubPayment::companywise()
            ->where('hub_id', auth()->user()->hub_id)
            ->where('status', ApprovalStatus::PENDING)
            ->lockForUpdate()->find($id);
    }

    public function all(){
        //
    }

    public function get($id){
        // S30 — lecture nue de la demande de versement d'un entrepot d'une autre societe.
        return HubPayment::companywise()->where('id',$id)->first();
    }

    public function store($request){
        try {
            $payment                    = new HubPayment();
            $payment->company_id        = settings()->id;
            $payment->hub_id            = auth()->user()->hub_id;
            $payment->amount            = $request->amount;
            $payment->description       = $request->description;
            $payment->created_by        = UserType::INCHARGE;
            $payment->save();
            return true;

        } catch (\Throwable $th) {
            return false;
        }
    }
    public function edit($id){
        //
    }

    public function update($id,$request){
        try {
            return DB::transaction(function () use ($id, $request) {
            // S30 — lecture nue : la demande d'une autre societe se reecrivait, et la
            // ligne suivante la RATTACHAIT a l'entrepot de l'agent connecte.
            $payment                   = $this->demandeVerrouillee($id);

            if (blank($payment)) {
                return false;
            }

            $payment->hub_id           = auth()->user()->hub_id;
            $payment->amount           = $request->amount;
            $payment->description      = $request->description;
            $payment->created_by       = UserType::INCHARGE;
            $payment->save(); 
            return true;
            });

        } catch (\Throwable $th) {
            return false;
        }
    }

    public function delete($id){
        return DB::transaction(function () use ($id) {
            $payment = $this->demandeVerrouillee($id);

            return blank($payment) ? false : (bool) $payment->delete();
        });
    }

}
