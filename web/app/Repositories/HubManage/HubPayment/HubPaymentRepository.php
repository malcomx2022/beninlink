<?php
namespace App\Repositories\HubManage\HubPayment;

use App\Enums\AccountHeads;
use App\Enums\ApprovalStatus;
use App\Enums\UserType;
use App\Models\Backend\Account;
use App\Models\Backend\BankTransaction;
use App\Models\Backend\HubPayment;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Payment;
use App\Models\Backend\Upload;
use App\Repositories\HubManage\HubPayment\HubPaymentInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use App\Models\Backend\Hub;

class HubPaymentRepository implements HubPaymentInterface{
    use \App\Traits\GuardsForeignIdentifiers;


    /**
     * Revue 2026-12-25 — le versement, relu SOUS VERROU, dans l'etat attendu.
     *
     * L'ecran n'offre « Decaisser », « Rejeter », « Modifier » et « Supprimer »
     * que sur un versement en attente, mais le depot ne le verifiait pas : un
     * double-clic, ou une page restee ouverte, decaissait deux fois. Meme garde
     * que les retraits marchands (`PaymentRepository`). A appeler DANS une
     * transaction ; `null` = refus, sans rien ecrire.
     */
    private function versementVerrouille($id, int $statut): ?HubPayment
    {
        return HubPayment::companywise()->whereKey($id)->where('status', $statut)->lockForUpdate()->first();
    }

    public function all(){
        return HubPayment::companywise()->orderBy('id','desc')->paginate(10);
    }

    public function get($id){
        // S29 — lecture nue : un versement a un entrepot d'une AUTRE societe —
        // montant, compte d'origine, numero de transaction.
        return HubPayment::companywise()->find($id);
    }
    public function store($request){
        // S51 — ⚠️ CE CHEMIN DEPLACE DE L'ARGENT. `from_account` n'etait pas
        // seulement ecrit dans la ligne : quelques lignes plus bas, le socle
        // fait `Account::find($payment->from_account)` et lui SOUSTRAIT le
        // montant. Un versement saisi chez nous debitait donc le compte de
        // tresorerie d'une AUTRE societe, en lui attachant une transaction
        // bancaire portant NOTRE `company_id`. Meme famille que S48, sur le
        // module des versements qu'il ne couvrait pas.
        if ($this->identifiantsHorsPerimetre($request, [
            'hub_id'       => Hub::class,
            'from_account' => Account::class,
        ])) {
            return false;
        }

        try {
            DB::beginTransaction();
            $payment                              = new HubPayment();
            $payment->company_id                  = settings()->id;
            $payment->hub_id                      = $request->hub_id;
            $payment->amount                      = $request->amount;
            //is process
            if($request->isprocess){
                $payment->transaction_id           = $request->transaction_id;
                $payment->from_account             = $request->from_account;
                $payment->status                   = ApprovalStatus::PROCESSED;
            }else{
                $payment->status                   = ApprovalStatus::PENDING;
            }
            $payment->created_by                   = UserType::ADMIN;

            if($request->reference_file){
                $payment->reference_file           = $this->file('',$request->reference_file);
            }
            $payment->description                  = $request->description;
            $payment->save();

            if($request->isprocess):
                //bank transaction statements
                $bank_transaction                   =  new BankTransaction();
                $bank_transaction->company_id       =  settings()->id;
                $bank_transaction->account_id       =  $payment->from_account;
                $bank_transaction->type             =  AccountHeads::EXPENSE;
                $bank_transaction->amount           =  $payment->amount;
                $bank_transaction->date             =  date('Y-m-d H:i:s');
                $bank_transaction->note             =  $request->description;
                $bank_transaction->save();
                if($bank_transaction):
                    //minus amount from courier account
                    $courier_account                = Account::companywise()->lockForUpdate()->findOrFail($payment->from_account);
                    $courier_account->balance       = $courier_account->balance - $payment->amount;
                    $courier_account->save();
                endif;
            endif;
            DB::commit();
            return true;

        } catch (\Throwable $th) {
            DB::rollBack();
            return false;
        }
    }

    public function edit($id){
        //
    }

    public function update($id,$request){
        // Memes references que `store()` (S51), que la modification ne controlait pas.
        if ($this->identifiantsHorsPerimetre($request, [
            'hub_id'       => Hub::class,
            'from_account' => Account::class,
        ])) {
            return false;
        }

        try {
            DB::beginTransaction();
            // S29 — VOL DE LIGNE : recherche nue, puis `company_id` ecrase par la
            // societe connectee — la ligne d'une autre societe etait TRANSFEREE.
            $payment                      = $this->versementVerrouille($id, ApprovalStatus::PENDING);

            if (blank($payment)) {
                DB::rollBack();
                return false;
            }
            $payment->company_id          = settings()->id;
            $payment->hub_id              = $request->hub_id;
            $payment->amount              = $request->amount;
            if($request->isprocess){
                $payment->transaction_id  = $request->transaction_id;
                $payment->from_account    = $request->from_account;
                $payment->status          = ApprovalStatus::PROCESSED;
            }
            $payment->created_by          = UserType::ADMIN;
            if($request->reference_file){
                if($payment->referencefile !==null && File::exists($payment->referencefile->original)  ):
                    unlink($payment->referencefile->original);
                endif;
                $payment->reference_file  = $this->file('',$request->reference_file);
            }
            $payment->description         = $request->description;
            $payment->save();

            if($request->isprocess):

                $bank_transaction                   =  new BankTransaction();
                $bank_transaction->company_id       =  settings()->id;
                $bank_transaction->account_id       =  $payment->from_account;
                $bank_transaction->type             =  AccountHeads::EXPENSE;
                $bank_transaction->amount           =  $payment->amount;
                $bank_transaction->date             =  date('Y-m-d H:i:s');
                $bank_transaction->note             =  $request->description;
                $bank_transaction->save();
                if($bank_transaction):
                    //minus amount from courier account
                    $courier_account                = Account::companywise()->lockForUpdate()->findOrFail($payment->from_account);
                    $courier_account->balance       = $courier_account->balance - $payment->amount;
                    $courier_account->save();
                endif;

            endif;
            DB::commit();
            return true;

        } catch (\Throwable $th) {
            DB::rollBack();
            return false;
        }
    }

    public function delete($id){

        return DB::transaction(function () use ($id) {
            $payment = $this->versementVerrouille($id, ApprovalStatus::PENDING);

            return blank($payment) ? false : (bool) $payment->delete();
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


    public function getSingleHubPayments($hub_id){
        return HubPayment::companywise()->where('hub_id',$hub_id)->orderBy('id','desc')->paginate(10);
    }

    public function reject($id){

        try {
            DB::beginTransaction();
            $payment                   = $this->versementVerrouille($id, ApprovalStatus::PENDING);
            if(!blank($payment)):
                $payment->status           = ApprovalStatus::REJECT;
                $payment->save();
    
                DB::commit();
                return true;
            endif;
            DB::rollBack();
            return false;
            
        } catch (\Throwable $th) {
            DB::rollBack();
            return false;
        }
    }

    public function cancelReject($id){

        try {
            DB::beginTransaction();
            $payment                   = $this->versementVerrouille($id, ApprovalStatus::REJECT);
            if(!blank($payment)):
                $payment->status           = ApprovalStatus::PENDING;
                $payment->save();
                DB::commit();
                return true;
            endif;
            DB::rollBack();
            return false;

        } catch (\Throwable $th) {
            DB::rollBack();
            return false;
        }
    }

    public function processed($request){
        try {
            DB::beginTransaction();
            // S29 — meme lecture nue, et c'est le DECAISSEMENT lui-meme. ⚠️ Ici
            // l'identifiant voyage dans le CORPS de la requete (`$request->id`), pas
            // dans l'URL : `WebIsolationCoverageTest` ne pouvait pas le voir — sa
            // surface est celle des routes a parametre. Angle mort du filet, note
            // dans CARTOGRAPHIE.md.
            $payment                           = $this->versementVerrouille($request->id, ApprovalStatus::PENDING);

            if (blank($payment)) {
                DB::rollBack();
                return false;
            }

            //bank transaction statements
            $bank_transaction                   =  new BankTransaction();
            $bank_transaction->company_id       =  settings()->id;
            $bank_transaction->account_id       =  $request->from_account;
            $bank_transaction->type             =  AccountHeads::EXPENSE;
            $bank_transaction->amount           =  $payment->amount;
            $bank_transaction->date             =  date('Y-m-d H:i:s');
            $bank_transaction->note             =  __('hub_payment.hub_payment_withdrawal');
            $bank_transaction->save();

            if($bank_transaction):
                //minus amount from courier account
                $courier_account                = Account::companywise()->lockForUpdate()->findOrFail($request->from_account);
                $courier_account->balance       = $courier_account->balance - $payment->amount;
                $courier_account->save();
            endif;

            $payment->transaction_id            = $request->transaction_id;
            $payment->from_account              = $request->from_account;
            if($request->reference_file):
                if(isset($payment->referencefile) && File::exists($payment->referencefile->original)):
                    unlink($payment->referencefile->original);
                endif;
                $payment->reference_file        = $this->file('',$request->reference_file);
            endif;
            $payment->status                    = ApprovalStatus::PROCESSED;
            $payment->save();

            DB::commit();
            return true;

        } catch (\Throwable $th) {
            DB::rollBack();
            return false;
        }
    }

    public function cancelProcess($id){

        try {
            DB::beginTransaction();
            // S29 — lecture NUE avant un mouvement d'argent : l'annulation d'un
            // decaissement CREDITE notre compte bancaire du montant lu. Sur le
            // versement d'une autre societe, on encaissait donc son montant.
            $payment                            = $this->versementVerrouille($id, ApprovalStatus::PROCESSED);

            if (blank($payment)) {
                DB::rollBack();
                return false;
            }

            $bank_transaction                   =  new BankTransaction();
            $bank_transaction->company_id       =  settings()->id;
            $bank_transaction->account_id       =  $payment->from_account;
            $bank_transaction->type             =  AccountHeads::INCOME;
            $bank_transaction->amount           =  $payment->amount;
            $bank_transaction->date             =  date('Y-m-d H:i:s');
            $bank_transaction->note             =  __('hub_payment.cancel_hub_payment_withdrawal');
            $bank_transaction->save();
            if($bank_transaction):
                //plus amount from courier account
                $courier_account                = Account::companywise()->lockForUpdate()->findOrFail($payment->from_account);
                $courier_account->balance       = $courier_account->balance + $payment->amount;
                $courier_account->save();
            endif;

            $payment->status           = ApprovalStatus::PENDING;
            $payment->transaction_id   = null;
            $payment->from_account     = null;
            $payment->save();
            DB::commit();
            return true;

        } catch (\Throwable $th) {
            DB::rollBack();
            return false;
        }
    }
}
