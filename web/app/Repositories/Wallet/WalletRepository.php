<?php 
namespace App\Repositories\Wallet;

use App\Enums\PayoutSetup;
use App\Enums\UserType;
use App\Enums\Wallet\WalletPaymentMethod;
use App\Enums\Wallet\WalletStatus;
use App\Enums\Wallet\WalletType;
use App\Http\Services\SmsService;
use App\Services\Sms\SmsTemplate;
use App\Models\Backend\Merchant;
use App\Models\Backend\Wallet;
use App\Repositories\Wallet\WalletInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
class WalletRepository implements WalletInterface{
    public function get($request=null){
        return Wallet::companywise()->where(function($query)use($request){
          
            if(Auth::user()->user_type == UserType::MERCHANT):
                $query->where('user_id',Auth::user()->id);
            endif;

            if(!empty($request->date)) {
                [$from, $to] = \App\Support\DateRange::parse($request->date);
                $query->whereBetween('updated_at',[$from,$to]);
            }

            if(!empty($request->merchant_id)):
                $query->where('merchant_id',$request->merchant_id);
            endif;
            if(!empty($request->status)):
                $query->where('status',$request->status);
            endif;
            if(!empty($request->search)):
                // Revue 2026-10-13 (famille S57/S60) — le `orWhere` vivait au même
                // niveau que `user_id` : `user_id = X AND tx LIKE s OR (marchand|
                // utilisateur LIKE s)`, et un marchand qui cherchait un nom lisait
                // les mouvements des autres marchands de la société. Le groupe de
                // `OR` vit dans sa fermeture, sous le périmètre.
                $query->where(function($query)use($request){
                    $query->where('transaction_id','like','%'.$request->search.'%');
                    $query->orWhere(function($query)use($request){
                        $query->whereHas('merchant',function($query)use($request){
                            $query->where('business_name','like','%'.$request->search.'%');
                        });
                        $query->orWhereHas('user',function($query)use($request){
                            $query->where('name','like','%'.$request->search.'%');
                            $query->orWhere('email','like','%'.$request->search.'%');
                            $query->orWhere('mobile','like','%'.$request->search.'%');
                        });
                    });
                });
            endif;
        })->orderByDesc('id')->paginate(10);
    }


    public function recharges($request=null){
        return Wallet::companywise()->where(function($query)use($request){
          
            $query->where('type',WalletType::INCOME);  
            if(Auth::user()->user_type == UserType::MERCHANT):
                $query->where('user_id',Auth::user()->id);
            endif;

            if(!empty($request->date)) {
                [$from, $to] = \App\Support\DateRange::parse($request->date);
                $query->whereBetween('updated_at',[$from,$to]);
            }

            if(!empty($request->merchant_id)):
                $query->where('merchant_id',$request->merchant_id);
            endif;
            if(!empty($request->status)):
                $query->where('status',$request->status);
            endif;
            if(!empty($request->search)):
                // Revue 2026-10-13 (famille S57/S60) — le `orWhere` vivait au même
                // niveau que `user_id` : `user_id = X AND tx LIKE s OR (marchand|
                // utilisateur LIKE s)`, et un marchand qui cherchait un nom lisait
                // les mouvements des autres marchands de la société. Le groupe de
                // `OR` vit dans sa fermeture, sous le périmètre.
                $query->where(function($query)use($request){
                    $query->where('transaction_id','like','%'.$request->search.'%');
                    $query->orWhere(function($query)use($request){
                        $query->whereHas('merchant',function($query)use($request){
                            $query->where('business_name','like','%'.$request->search.'%');
                        });
                        $query->orWhereHas('user',function($query)use($request){
                            $query->where('name','like','%'.$request->search.'%');
                            $query->orWhere('email','like','%'.$request->search.'%');
                            $query->orWhere('mobile','like','%'.$request->search.'%');
                        });
                    });
                });
            endif;
        })->orderByDesc('id')->paginate(10,'*','recharge_page');
    }
 
    public function getFind($id){
        return Wallet::find($id);
    }
    public function store($request){
        try {
            $wallet = new Wallet();
            $wallet->source         = Wallet::SOURCE_RECHARGE; 
            $wallet->company_id     = settings()->id;
            $wallet->user_id        = Auth::user()->id;
            $wallet->merchant_id    = Auth::user()->merchant->id; 
            $wallet->amount         = $request->amount;
            $wallet->payment_method = WalletPaymentMethod::OFFLINE;
            $wallet->type           = WalletType::INCOME;
            $wallet->status         = WalletStatus::PENDING;
            $wallet->save();
             if($wallet):
                return $wallet;
             else:
                return null;
             endif;
        } catch (\Throwable $th) {
            DB::rollBack();
            return null;
        }
    }
   
    public function paymentStatus($orderId,$transactionId,$status){
        try {
           $wallet                   = $this->getFind($orderId);
           $wallet->transaction_id   = $transactionId;
           $wallet->status           = $status;
           $wallet->save();
           return true;
        } catch (\Throwable $th) {
           return false; 
        }
    }
    /**
     * Approuver une demande de recharge : crediter le solde du marchand une fois.
     *
     * ⚠️ Cette methode etait « ni transactionnelle ni idempotente » : elle
     * creditait le solde a chaque appel, sans jamais regarder l'etat de la ligne.
     * Deux chemins y menent — le bouton « Approuver » de l'ecran Demandes de
     * recharge, et le webhook signe de FedaPay — et rien ne les reliait : une
     * recharge FedaPay en attente, indiscernable d'une recharge manuelle dans la
     * liste (elle s'y affiche « Hors ligne »), etait approuvee par
     * l'administrateur puis creditee une seconde fois par le webhook. Un simple
     * double-clic sur « Approuver » produisait le meme doublement.
     *
     * Deux garde-fous, tous deux necessaires :
     *   - **seule une ligne EN ATTENTE** est approuvee ; un second appel ressort
     *     sans rien ecrire ;
     *   - **verrou de ligne** (`lockForUpdate`) dans une transaction, sans quoi
     *     deux appels simultanes liraient tous deux « en attente ». C'est le
     *     meme garde-fou que `FedaPayController::approve()` pose sur la
     *     transaction FedaPay ; il manquait ici, du cote du portefeuille.
     *
     * Le SMS part **hors transaction** : un envoi lent ne doit pas tenir le
     * verrou, et son echec ne doit pas defaire un credit deja acquis.
     * Revue 2026-12-25 — ni le NIER : un operateur SMS injoignable faisait rendre
     * `false` apres un credit reussi, donc « Erreur » a l'administrateur. Et le
     * solde du marchand se lit sous verrou, comme `WalletDebit` : une course
     * creee au meme instant effacait la recharge, ou l'inverse.
     */
    public function approved($id){
        try {

            $credited = DB::transaction(function () use ($id) {
                $wallet = Wallet::whereKey($id)->lockForUpdate()->first();

                if (blank($wallet) || (int) $wallet->status !== WalletStatus::PENDING) {
                    return null; // deja traitee, rejetee, ou inexistante
                }

                $merchant = Merchant::lockForUpdate()->find($wallet->merchant_id);
                if (blank($merchant)) {
                    return null;
                }

                $merchant->wallet_balance = ($merchant->wallet_balance + $wallet->amount);
                $merchant->save();

                $wallet->status           = WalletStatus::APPROVED;
                $wallet->save();

                return ['wallet' => $wallet, 'merchant' => $merchant];
            });

            if (blank($credited)) {
                return false;
            }

            $wallet   = $credited['wallet'];
            $merchant = $credited['merchant'];

            // F4 — la societe vient du PORTEFEUILLE, jamais de `settings()`.
            // Appelee depuis le webhook FedaPay, cette methode n'a ni session ni
            // sous-domaine : `settings()` y retombait sur la societe 1. Le
            // marchand recevait donc un SMS au nom commercial et a la devise
            // d'un autre locataire, emis avec les identifiants d'operateur SMS
            // de cette autre societe et factures a elle.
            // La marque et la devise du message suivent la meme regle : c'est
            // `SmsTemplate::forCompany()` qui les lit sur CETTE societe.
            // `afterCommit` : le webhook appelle ici depuis SA transaction.
            DB::afterCommit(fn () => $this->prevenir($wallet, $merchant, fn ($sms) => $sms->render('wallet_recharged', [
                'merchant' => $merchant->business_name,
                'amount'   => $sms->amount($wallet->amount),
            ])));

            return true; 
        } catch (\Throwable $th) {
        
           return false;
        }
    }
     
    /** Le SMS de recharge : une information, jamais une condition du credit. */
    private function prevenir(Wallet $wallet, Merchant $merchant, \Closure $message): void
    {
        try {
            app(SmsService::class)->forCompany($wallet->company_id)
                ->sendSms($merchant->user->mobile, $message(SmsTemplate::forCompany($wallet->company_id)));
        } catch (\Throwable $th) {
            Log::warning('Portefeuille : SMS de recharge non envoye', ['wallet_id' => $wallet->id, 'erreur' => $th->getMessage()]);
        }
    }

    /** Seule une demande EN ATTENTE se rejette : creditee, elle garderait son credit. */
    public function rejected($id){
        try {
            return DB::transaction(function () use ($id) {
                $wallet = Wallet::whereKey($id)->where('status', WalletStatus::PENDING)->lockForUpdate()->first();
                if (blank($wallet)) {
                    return false;
                }
                $wallet->status = WalletStatus::REJECTED;
                $wallet->save();

                return true;
            });
        } catch (\Throwable $th) {
           return false;
        }
    }

    public function expense($request){
        $wallet                 = new Wallet();
        // La societe vient de l'appelant quand il la connait : en console
        // (regularisation) il n'y a pas de locataire et `settings()` retombe
        // sur la societe 1, ce qui rattacherait l'ecriture au mauvais
        // transporteur. En requete web les deux valeurs sont identiques.
        $wallet->company_id     = $request->company_id ?? settings()->id;
        $wallet->source         = \App\Services\Parcel\WalletDebit::SOURCE.$request->tracking_id; 
        $wallet->user_id        = $request->user_id;
        $wallet->merchant_id    = $request->merchant_id; 
        $wallet->amount         = $request->amount;
        $wallet->payment_method = WalletPaymentMethod::WALLET;
        $wallet->type           = WalletType::EXPENSE;
        $wallet->status         = WalletStatus::APPROVED;
        $wallet->save();
    }



    //admin wallet
    public function adminstore($request){
        // S52 — ⚠️ LE PIRE DE CE LOT. `Merchant::find()` etait nu, et ce chemin
        // ne fait pas que lire : il CREDITE `wallet_balance` du marchand, ecrit
        // une ligne de portefeuille portant NOTRE `company_id`, puis ENVOIE UN SMS
        // au numero de ce marchand. Une recharge saisie chez nous creditait donc
        // le portefeuille d'un marchand d'une AUTRE societe et lui envoyait un
        // message a notre nom.
        $merchant = Merchant::companywise()->find($request->merchant_id);

        if (blank($merchant)) {
            return false;
        }

        try {
            DB::beginTransaction();
            $wallet                 = new Wallet();
            $wallet->company_id     = settings()->id; 
            $wallet->source         = Wallet::SOURCE_RECHARGE; 
            $wallet->user_id        = $merchant->user_id;
            $wallet->merchant_id    = $merchant->id; 
            $wallet->transaction_id = $request->transaction_id;
            $wallet->amount         = $request->amount;
            $wallet->payment_method = WalletPaymentMethod::OFFLINE;
            $wallet->type           = WalletType::INCOME;
            $wallet->status         = WalletStatus::APPROVED;
            $wallet->save();
            $merchant = Merchant::companywise()->lockForUpdate()->findOrFail($merchant->id);
            $merchant->wallet_balance  = ($merchant->wallet_balance + $request->amount);
            $merchant->save();
            DB::commit();

            // Hors transaction, comme `approved()`.
            $this->prevenir($wallet, $merchant, fn ($sms) => $sms->render('wallet_recharged_with_reference', [
                'merchant'  => $merchant->business_name,
                'amount'    => $sms->amount($wallet->amount),
                'reference' => $wallet->transaction_id,
            ]));
            return true;
        } catch (\Throwable $th) {
         
            DB::rollBack();
            return false;
        }
    }

    /**
     * Supprimer un mouvement, c'est l'ANNULER : une recharge se reprend, un debit
     * se rend. Revue 2026-12-25 — le socle retranchait toujours le montant, si
     * bien que supprimer un debit de course le prelevait une seconde fois. Sans
     * verrou, un double-clic annulait aussi deux fois.
     */
    public function delete($id){
        try {
            return DB::transaction(function () use ($id) {
                $wallet   = Wallet::whereKey($id)->lockForUpdate()->firstOrFail();
                $merchant = Merchant::lockForUpdate()->findOrFail($wallet->merchant_id);

                if ((int) $wallet->status === WalletStatus::APPROVED) {
                    $sens = (int) $wallet->type === WalletType::EXPENSE ? 1 : -1;
                    $merchant->wallet_balance = $merchant->wallet_balance + $sens * $wallet->amount;
                    $merchant->save();
                }

                return (bool) $wallet->delete();
            });
        } catch (\Throwable $th) {
            return false;
        }

    }
} 