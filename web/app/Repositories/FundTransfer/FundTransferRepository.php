<?php
namespace App\Repositories\FundTransfer;
use App\Models\Backend\FundTransfer;
use App\Models\Backend\Account;
use App\Models\Backend\BankTransaction;
use App\Repositories\FundTransfer\FundTransferInterface;
use App\Enums\Status;
use App\Enums\AccountHeads;
use App\Enums\UserType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FundTransferRepository implements FundTransferInterface
{
    use \App\Traits\GuardsForeignIdentifiers;

    public function all(){
        return FundTransfer::companywise()->orderByDesc('id')->with('fromAccount','fromAccount.user','fromAccount.user.upload','toAccount','toAccount.user','toAccount.user.upload')->paginate(10);
    }

    public function get($id){
        // S30 — lecture nue du virement interne d'une autre societe.
        return FundTransfer::companywise()->find($id);
    }

    public function accounts(){
        return Account::companywise()->get();
    }

    public function store($request){
        try {
            // S64 — LE DEFAUT LE PLUS LOURD DE LA SERIE : un VIREMENT entre deux
            // comptes lus NUMENT.
            //
            // Les deux lignes qui suivaient debitaient `from_account` et
            // creditaient `to_account` sans jamais verifier qu'ils sont de la
            // maison. Un administrateur pouvait donc SORTIR DE L'ARGENT du compte
            // bancaire d'un transporteur concurrent et le verser sur le sien — et
            // la ligne de virement enregistree portait NOTRE `company_id`, donc
            // la victime ne la voyait meme pas dans son journal.
            //
            // ⚠️ La carte des contreparties de S48 ne couvrait PAS ce cas :
            // elle connait `account_id`, pas `from_account` / `to_account`. Une
            // aide partagee ne couvre que les champs de sa carte — c'est
            // exactement la lecon de S46 et de S47, sur les noms cette fois.
            //
            // Le refus vaut `false`, comme les autres echecs du depot : le
            // controleur rend alors `fund_transfer.error_msg`, et surtout AUCUNE
            // ecriture n'a eu lieu (la garde precede `beginTransaction`).
            if ($this->identifiantsHorsPerimetre($request, [
                'from_account' => Account::class,
                'to_account'   => Account::class,
            ])) {
                return false;
            }

            DB::beginTransaction();
            // check balance in from account and minus balance
            $from_account = Account::companywise()->lockForUpdate()->find($request->from_account);
            if($from_account->balance < $request->amount){
                DB::rollBack();
                return 2;
            }
            elseif($request->amount <= 0){
                DB::rollBack();
                return 3;
            }
            $from_account->balance              = $from_account->balance - $request->amount;
            $from_account->save();
            // add balance in to account
            $to_account                         = Account::companywise()->lockForUpdate()->find($request->to_account);
            $to_account->balance                = $to_account->balance + $request->amount;
            $to_account->save();
            // add row fund transter
            $fund_transfer                      = new FundTransfer();
            $fund_transfer->company_id          = settings()->id;
            $fund_transfer->from_account        = $request->from_account;
            $fund_transfer->to_account          = $request->to_account;
            $fund_transfer->amount              = $request->amount;
            $fund_transfer->date                = $request->date;
            $fund_transfer->description         = $request->description;
            $fund_transfer->save();
            // add row bank transactions (expense)
            $transaction                        = new BankTransaction();
            $transaction->company_id            = settings()->id;
            $transaction->fund_transfer_id      = $fund_transfer->id;
            $transaction->account_id            = $request->from_account;
            $transaction->type                  = AccountHeads::EXPENSE;
            $transaction->amount                = $request->amount;
            $transaction->date                  = $request->date;
            $transaction->note                  = __('fund_transfer.expense');
            $transaction->save();
            // add row bank transactions (income)
            $transaction                        = new BankTransaction();
            $transaction->company_id            = settings()->id;
            $transaction->fund_transfer_id      = $fund_transfer->id;
            $transaction->account_id            = $request->to_account;
            $transaction->type                  = AccountHeads::INCOME;
            $transaction->amount                = $request->amount;
            $transaction->date                  = $request->date;
            $transaction->note                  = __('fund_transfer.income');
            $transaction->save();
            DB::commit();
            return 1;
        }
        catch (\Exception $e) {
            DB::rollBack();
            return false;
        }
    }

    public function update($id, $request)
    {
        try {
            // S81 (T5) — LE MEME DEFAUT QUE `store()` EN S64, ONZE LIGNES PLUS BAS
            // QUE SA GARDE. Le virement est bien lu par `companywise()` (S30), mais
            // les deux comptes de la NOUVELLE ecriture etaient lus nus :
            //
            //     $from_account = Account::find($request->from_account);
            //     $to_account   = Account::find($request->to_account);
            //
            // puis debites et credites. Depuis S64, « modifier » un virement de la
            // maison suffisait donc a sortir de l'argent du compte d'un concurrent,
            // ce que « creer » ne permettait plus. Et le filet des lectures nues
            // (S65) l'absolvait : il tenait pour garde toute occurrence du NOM du
            // champ entre la garde et la lecture — ici `$fund_transfer->from_account`,
            // une colonne du modele deja charge, pas la requete. Le filet exige
            // desormais que le nom soit lu sur `$request` (S81).
            //
            // La garde precede `beginTransaction` : un refus ne laisse rien derriere
            // lui, ni solde rendu ni ecriture effacee.
            if ($this->identifiantsHorsPerimetre($request, [
                'from_account' => Account::class,
                'to_account'   => Account::class,
            ])) {
                return false;
            }

            DB::beginTransaction();
            // select fund transfer row
            // S30 — lecture NUE avant un VIREMENT : cette methode deplace un montant
            // d'un compte a un autre. Sur le virement d'une autre societe, elle
            // rejouait le mouvement sur SES comptes.
            $fund_transfer = FundTransfer::companywise()->lockForUpdate()->find($id);

            if (blank($fund_transfer)) {
                DB::rollBack();
                return false;
            }

            // return balance from account
            $from_account = Account::lockForUpdate()->find($fund_transfer->from_account);
            $from_account->balance = $from_account->balance + $fund_transfer->amount;
            $from_account->save();
            // minus balance to account
            $to_account = Account::lockForUpdate()->find($fund_transfer->to_account);
            $to_account->balance = $to_account->balance - $fund_transfer->amount;
            $to_account->save();
            // delete transaction rows
            $transactions           = BankTransaction::where('fund_transfer_id', $fund_transfer->id)->pluck('id')->all();
            BankTransaction::whereIn('id', $transactions)->delete();
            // from account check balance and minus balance
            $from_account = Account::companywise()->lockForUpdate()->find($request->from_account);
            if($from_account->balance < $request->amount){
                DB::rollBack();
                return 2;
            }
            elseif($request->amount <= 0){
                DB::rollBack();
                return 3;
            }
            $from_account->balance              = $from_account->balance - $request->amount;
            $from_account->save();
            // To account add balance
            $to_account = Account::companywise()->lockForUpdate()->find($request->to_account);
            $to_account->balance                = $to_account->balance + $request->amount;
            $to_account->save();
            // fund transfer row update
            $fund_transfer->from_account        = $request->from_account;
            $fund_transfer->to_account          = $request->to_account;
            $fund_transfer->amount              = $request->amount;
            $fund_transfer->date                = $request->date;
            $fund_transfer->description         = $request->description;
            $fund_transfer->save();
            // add row bank transactions (expense)
            $transaction                        = new BankTransaction();
            $transaction->company_id            = settings()->id;
            $transaction->fund_transfer_id      = $fund_transfer->id;
            $transaction->account_id            = $request->from_account;
            $transaction->type                  = AccountHeads::EXPENSE;
            $transaction->amount                = $request->amount;
            $transaction->date                  = $request->date;
            $transaction->note                  = __('fund_transfer.expense');
            $transaction->save();
            // add row bank transactions (income)
            $transaction                        = new BankTransaction();
            $transaction->company_id            = settings()->id;
            $transaction->fund_transfer_id      = $fund_transfer->id;
            $transaction->account_id            = $request->to_account;
            $transaction->type                  = AccountHeads::INCOME;
            $transaction->amount                = $request->amount;
            $transaction->date                  = $request->date;
            $transaction->note                  = __('fund_transfer.income');
            $transaction->save();
            DB::commit();
            return 1;
        }
        catch (\Exception $e) {
            DB::rollBack();
            return false;
        }
    }

    public function delete($id){
        try {
            DB::beginTransaction();
            // select fund transfer row
            $fund_transfer         = FundTransfer::lockForUpdate()->find($id);
            if($fund_transfer->company_id == settings()->id):
                // return balance in from account
                $from_account          = Account::lockForUpdate()->find($fund_transfer->from_account);
                $from_account->balance = $from_account->balance + $fund_transfer->amount;
                $from_account->save();
                // minus balance in to account
                $to_account            = Account::lockForUpdate()->find($fund_transfer->to_account);
                $to_account->balance   = $to_account->balance - $fund_transfer->amount;
                $to_account->save();
                // delete transactions row
                $transactions          = BankTransaction::where('fund_transfer_id', $fund_transfer->id)->pluck('id')->all();
                BankTransaction::whereIn('id', $transactions)->delete();
                // delete fund transfer row
                $fund_transfer->delete();
                DB::commit();
                return true;
            endif;
            DB::rollBack();
            return false;
        }
        catch (\Exception $e) {
            DB::rollBack();
            return false;
        }
    }


    public function fundTransferSearch($request){
        // S60 — LE PIEGE DU `orWhere`, deuxieme occurrence apres S57.
        //
        // La chaine etait :
        //
        //     FundTransfer::companywise()
        //         ->whereHas('fromAccount', ...)
        //         ->orWhereHas('toAccount', ...)
        //
        // soit, en SQL : `company_id = X AND fromAccount... OR toAccount...`.
        // Le `OR` de PREMIER NIVEAU sort du perimetre : un virement d'une AUTRE
        // societe dont le compte DESTINATAIRE correspondait a la recherche
        // remontait, et la vue `fund_transfer/index` rend le numero de compte,
        // la banque, l'agence, le mobile, le nom et l'e-mail du titulaire —
        // plus, ici, le SOLDE et le SOLDE D'OUVERTURE des deux comptes.
        //
        // C'est l'ecran voisin de celui que S58 a corrige : la meme table, les
        // memes donnees, l'autre porte. `companywise()` y etait pourtant deja.
        //
        // ⚠️ Poser `companywise()` ne suffit donc PAS — il etait la. Ce qu'il
        // faut, c'est ENFERMER le groupe de `OR` dans une fermeture, pour que la
        // portee se conjugue au groupe entier et non a son premier membre. Le
        // sabotage qui retire la fermeture EN GARDANT `companywise()` est rouge.
        //
        // `BankTransactionRepository::filterSearch()` fait cela correctement
        // depuis toujours : tout son `OR` vit dans un seul `where(fermeture)`.
        return FundTransfer::companywise()->where(function ($query) use ($request) {
            $query->whereHas('fromAccount',function($query) use($request){
                $query->where('account_holder_name','Like','%'.$request->search.'%');
                $query->orWhere('account_no','Like','%'.$request->search.'%');
                $query->orWhere('branch_name','Like','%'.$request->search.'%');
                $query->orWhere('mobile','Like','%'.$request->search.'%');
                $query->orWhere('account_type','Like','%'.$request->search.'%');
                $query->orWhereHas('user',function($query) use($request){
                    $query->where('name','Like','%'.$request->search.'%');
                });
            })
            ->orWhereHas('toAccount',function($query) use($request){
                $query->where('account_holder_name','Like','%'.$request->search.'%');
                $query->orWhere('account_no','Like','%'.$request->search.'%');
                $query->orWhere('branch_name','Like','%'.$request->search.'%');
                $query->orWhere('mobile','Like','%'.$request->search.'%');
                $query->orWhere('account_type','Like','%'.$request->search.'%');
                $query->orWhereHas('user',function($query) use($request){
                    $query->where('name','Like','%'.$request->search.'%');
                });
            });
        });

    }

    public function fundTransferFilter($request){
        return FundTransfer::companywise()->orderByDesc('id')->where(function( $query ) use ( $request ) {
            if($request->date) {
                $date = explode('To', $request->date);
                if(is_array($date)) {
                    $from   = Carbon::parse(trim($date[0]))->startOfDay()->toDateTimeString();
                    $to     = Carbon::parse(trim($date[1]))->endOfDay()->toDateTimeString();
                    $query->whereBetween('updated_at', [$from, $to]);
                }
            }
            if(!blank($request->from_account)):
                $query->where('from_account',$request->from_account);
            endif; 
            if(!blank($request->to_account)):
                $query->where('to_account',$request->to_account);
            endif; 
        });
    }


}
