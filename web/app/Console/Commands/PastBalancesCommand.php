<?php

namespace App\Console\Commands;

use App\Enums\AccountHeads;
use App\Enums\ApprovalStatus;
use App\Enums\Wallet\WalletStatus;
use App\Enums\Wallet\WalletType;
use App\Models\Backend\FedaPayTransaction;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan beninlink:soldes-passes` — ce que les défauts d'argent corrigés
 * par la revue du 2026-12-25 ont pu laisser en base.
 *
 * Les correctifs (`docs/REVUE_COMPLETE_2026_12_25.md`) n'agissent que sur les
 * mouvements à venir. Six contrôles cherchent la trace des anciens :
 *
 *   1. portefeuille prépayé : le solde répond-il à ses mouvements approuvés ?
 *   2. FedaPay : un paiement confirmé sans crédit ou sans abonnement, ou l'inverse ;
 *   3. versements d'agence : décaissés plus d'une fois ;
 *   4. comptes de trésorerie : le solde répond-il à ses écritures ?
 *   5. remises d'espèces : la caisse de chaque agence répond-elle à ses remises ?
 *   6. relevés : un même colis facturé sur deux relevés.
 *
 * ## Elle ne corrige RIEN, et n'a pas d'option pour le faire
 *
 * Un écart n'a pas une cause unique : chacun se rapproche d'abord de la pièce
 * (tableau de bord FedaPay, relevé bancaire, cahier de caisse). La lecture se
 * fait dans une transaction `READ ONLY` : une écriture ajoutée ici par erreur
 * serait refusée par la base, et l'image est la même du début à la fin, sans
 * quoi une recharge arrivée pendant le contrôle passerait pour un écart.
 *
 * ## Ce qu'elle ne voit pas
 *
 * Une double saisie **complète** (deux salaires, deux recettes identiques) garde
 * solde et écritures d'accord : seul le rapprochement avec la banque la montre.
 * `merchants.current_balance` est l'affaire de `beninlink:ecarts-marchands`, les
 * colis jamais débités celle de `beninlink:colis-non-debites`.
 *
 * Aucune lecture de `settings()` : hors requête, il retombe sur la société 1 (F4).
 */
class PastBalancesCommand extends Command
{
    protected $signature = 'beninlink:soldes-passes
        {--societe= : Ne contrôler qu\'une société (son identifiant)}';

    protected $description = 'Constate les écarts d\'argent laissés par les défauts corrigés le 2026-12-25 — ne corrige rien';

    /** En dessous, c'est du bruit de virgule flottante, pas un écart. */
    private const EPSILON = 0.005;

    /** Libellés français écrits en base avant que « Centre » ne devienne « agence ». */
    private const ANCIEN_DECAISSEMENT = 'Retrait du paiement de Centre';
    private const ANCIENNE_ANNULATION = 'Annuler le retrait du paiement de Centre';

    private int $constats = 0;

    public function handle(): int
    {
        $this->constats = 0;
        $societe = $this->option('societe');
        if ($societe !== null && !DB::table('general_settings')->where('id', $societe)->exists()) {
            $this->error('Société introuvable.');

            return self::FAILURE;
        }

        $this->enLectureSeule(function () {
            $this->portefeuilles();
            $this->fedapay();
            $this->versementsAgence();
            $this->comptes();
            $this->remises();
            $this->releves();
        });

        $this->newLine();
        if ($this->constats === 0) {
            $this->info('Aucun écart : les six contrôles sont vides.');

            return self::SUCCESS;
        }

        $this->warn(sprintf('%d ligne(s) à examiner.', $this->constats));
        $this->comment('Constat seul : rien n\'a été écrit. Rapprocher chaque ligne de sa pièce avant toute correction.');

        return self::SUCCESS;
    }

    private function enLectureSeule(\Closure $lecture): void
    {
        // Ne vaut que pour la transaction qui suit. SQLite (les tests) ne connaît pas l'ordre.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        }

        DB::transaction($lecture);
    }

    /* ───────────── les six contrôles ───────────── */

    private function portefeuilles(): void
    {
        $sommes = $this->entreesMoinsSorties(
            DB::table('wallets')->where('status', WalletStatus::APPROVED),
            'merchant_id',
            WalletType::INCOME,
            WalletType::EXPENSE,
        );
        $rejetees = DB::table('wallets')
            ->where('status', WalletStatus::REJECTED)->where('type', WalletType::INCOME)
            ->get(['merchant_id', 'amount'])->groupBy('merchant_id');

        $lignes = [];
        foreach ($this->societe(DB::table('merchants'))->orderBy('id')->get(['id', 'company_id', 'business_name', 'wallet_balance']) as $marchand) {
            $attendu = (float) ($sommes[$marchand->id] ?? 0);
            $ecart = round((float) $marchand->wallet_balance - $attendu, 2);
            if ($this->nul($ecart)) {
                continue;
            }

            $piste = match (true) {
                $ecart > 0 && $rejetees->get($marchand->id, collect())->contains(fn ($r) => $this->nul((float) $r->amount - $ecart))
                    => 'une recharge rejetée du même montant : créditée puis rejetée ?',
                $ecart < 0 => 'recharge simultanée perdue, ou débit supprimé (écart = 2 × son montant) ?',
                default => 'à rapprocher',
            };
            $lignes[] = [$marchand->company_id, $marchand->id, $marchand->business_name,
                $this->montant($marchand->wallet_balance), $this->montant($attendu), $this->montant($ecart), $piste];
        }

        $this->rendre(
            '1. Portefeuilles prépayés',
            ['Société', 'Marchand', 'Nom', 'Solde', 'Mouvements', 'Écart', 'Piste'],
            $lignes,
        );
    }

    private function fedapay(): void
    {
        $approuve = FedaPayTransaction::STATUS_APPROVED;
        $lignes = [];

        $recharges = $this->societe(DB::table('fedapay_transactions as f'), 'f.company_id')
            ->leftJoin('wallets as w', 'w.id', '=', 'f.wallet_id')
            ->where('f.purpose', FedaPayTransaction::PURPOSE_WALLET)
            ->where(fn ($q) => $q->where('f.status', $approuve)->orWhere('w.status', WalletStatus::APPROVED))
            ->orderBy('f.id')
            ->get(['f.company_id', 'f.reference', 'f.merchant_id', 'f.amount', 'f.status', 'f.approved_at', 'f.created_at',
                'w.id as wallet_id', 'w.status as wallet_status', 'w.amount as wallet_amount']);

        foreach ($recharges as $r) {
            $credite = (int) $r->wallet_status === WalletStatus::APPROVED;
            $constat = match (true) {
                $r->status === $approuve && $r->wallet_id === null => 'payé, demande supprimée depuis',
                $r->status === $approuve && !$credite => 'payé, JAMAIS CRÉDITÉ',
                $r->status !== $approuve => 'crédité à la main, paiement non confirmé',
                !$this->nul((float) $r->amount - (float) $r->wallet_amount) => 'crédité d\'un autre montant',
                default => null,
            };
            if ($constat !== null) {
                $lignes[] = [$r->company_id, $r->reference, 'marchand ' . $r->merchant_id, $this->montant($r->amount),
                    $r->approved_at ?? $r->created_at, $constat];
            }
        }

        // L'abonnement s'ouvre juste après `approved_at` : un abonnement antérieur
        // au paiement n'en est pas la contrepartie.
        $abonnements = $this->societe(DB::table('fedapay_transactions as f'), 'f.company_id')
            ->where('f.purpose', FedaPayTransaction::PURPOSE_SUBSCRIPTION)
            ->where('f.status', $approuve)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('subscriptions as s')
                ->whereColumn('s.user_id', 'f.user_id')
                ->whereColumn('s.plan_id', 'f.plan_id')
                ->whereColumn('s.created_at', '>=', 'f.approved_at'))
            ->orderBy('f.id')
            ->get(['f.company_id', 'f.reference', 'f.plan_id', 'f.amount', 'f.approved_at']);

        foreach ($abonnements as $a) {
            $lignes[] = [$a->company_id, $a->reference, 'plan ' . $a->plan_id, $this->montant($a->amount),
                $a->approved_at, 'payé, abonnement JAMAIS OUVERT'];
        }

        $this->rendre('2. Paiements FedaPay', ['Société', 'Référence', 'Pour', 'Montant', 'Date', 'Constat'], $lignes);
    }

    /**
     * Aucune colonne ne relie un versement à son écriture : on compare des
     * **nombres**, par compte et par montant. L'écriture se reconnaît au libellé
     * du décaissement (dans la langue de l'opérateur d'alors), ou, pour un
     * versement décaissé dès la saisie, à sa description recopiée en note.
     */
    private function versementsAgence(): void
    {
        $versements = $this->societe(DB::table('hub_payments'))
            ->get(['id', 'company_id', 'from_account', 'amount', 'description', 'status']);
        $sortie = $this->libelles('hub_payment.hub_payment_withdrawal', self::ANCIEN_DECAISSEMENT);
        $retour = $this->libelles('hub_payment.cancel_hub_payment_withdrawal', self::ANCIENNE_ANNULATION);

        $cle = fn ($compte, $montant) => $compte . '|' . number_format((float) $montant, 2, '.', '');
        $directs = $versements->mapWithKeys(fn ($v) => [$v->company_id . '|' . number_format((float) $v->amount, 2, '.', '') . '|' . $v->description => true]);

        $net = [];
        $ecritures = $this->societe(DB::table('bank_transactions'))
            ->whereNull('expense_id')->whereNull('income_id')->whereNull('fund_transfer_id')->whereNull('cash_received_dvry')
            ->orderBy('id')->get(['company_id', 'account_id', 'type', 'amount', 'note']);
        foreach ($ecritures as $e) {
            $k = $cle($e->account_id, $e->amount);
            if ((int) $e->type === AccountHeads::INCOME) {
                if (isset($retour[$e->note])) {
                    $net[$k] = ($net[$k] ?? 0) - 1;
                }
            } elseif (isset($sortie[$e->note])
                || isset($directs[$e->company_id . '|' . number_format((float) $e->amount, 2, '.', '') . '|' . $e->note])) {
                $net[$k] = ($net[$k] ?? 0) + 1;
            }
        }

        $decaisses = $versements->where('status', ApprovalStatus::PROCESSED)->groupBy(fn ($v) => $cle($v->from_account, $v->amount));
        $societes = DB::table('accounts')->pluck('company_id', 'id');

        $lignes = [];
        foreach (collect($net)->keys()->merge($decaisses->keys())->unique()->sort() as $k) {
            [$compte, $montant] = explode('|', $k);
            $groupe = $decaisses->get($k, collect());
            $ecart = ($net[$k] ?? 0) - $groupe->count();
            if ($ecart === 0) {
                continue;
            }
            $lignes[] = [$societes[$compte] ?? '—', $compte ?: '—', $this->montant($montant), $net[$k] ?? 0, $groupe->count(),
                $groupe->pluck('id')->implode(', ') ?: '—',
                $ecart > 0
                    ? sprintf('sorti %d fois de trop : %s', $ecart, $this->montant($ecart * (float) $montant))
                    : 'sortie introuvable, ou annulée deux fois : à vérifier'];
        }

        $this->rendre(
            '3. Versements d\'agence',
            ['Société', 'Compte', 'Montant', 'Sorties nettes', 'Versements décaissés', 'N° des versements', 'Constat'],
            $lignes,
        );
    }

    private function comptes(): void
    {
        $sommes = $this->entreesMoinsSorties(DB::table('bank_transactions'), 'account_id', AccountHeads::INCOME, AccountHeads::EXPENSE);

        // Une recette « reçue d'une agence » (rubrique 7) sort du compte de
        // l'agence SANS écriture bancaire : comportement du socle, pas un écart.
        $agences = DB::table('incomes')->where('account_head_id', 7)->whereNotNull('hub_user_account_id')
            ->groupBy('hub_user_account_id')->selectRaw('hub_user_account_id as cle, SUM(amount) as total')->pluck('total', 'cle');

        $lignes = [];
        foreach ($this->societe(DB::table('accounts'))->orderBy('id')
            ->get(['id', 'company_id', 'account_holder_name', 'balance', 'opening_balance']) as $compte) {
            $attendu = (float) ($sommes[$compte->id] ?? 0) - (float) ($agences[$compte->id] ?? 0);
            $ecart = round((float) $compte->balance - $attendu, 2);

            // L'écran écrit le solde d'ouverture en écriture ; un compte créé
            // autrement ne la porte pas, et son ouverture suffit alors à l'expliquer.
            if ($this->nul($ecart) || $this->nul($ecart - (float) $compte->opening_balance)) {
                continue;
            }
            $lignes[] = [$compte->company_id, $compte->id, $compte->account_holder_name ?? '—',
                $this->montant($compte->balance), $this->montant($attendu), $this->montant($ecart)];
        }

        $this->rendre('4. Comptes de trésorerie', ['Société', 'Compte', 'Titulaire', 'Solde', 'Écritures', 'Écart'], $lignes,
            'Causes possibles : deux mouvements simultanés, recette ou salaire interrompu, fiche du compte ré-enregistrée '
            . '(elle ramène le solde à l\'ouverture), paiement par une ancienne passerelle en ligne (sans écriture).');
    }

    private function remises(): void
    {
        // Seules les remises renseignent à la fois le livreur et le compte.
        $caisse = $this->entreesMoinsSorties(
            DB::table('hub_statements')->whereNotNull('delivery_man_id')->whereNotNull('account_id'),
            'hub_id',
            AccountHeads::EXPENSE, // une remise reçue s'écrit en DÉPENSE au relevé d'agence
            AccountHeads::INCOME,
        );
        $remises = DB::table('cash_received_from_deliverymen')->groupBy('hub_id')
            ->selectRaw('hub_id as cle, SUM(amount) as total')->pluck('total', 'cle');

        $lignes = [];
        foreach ($this->societe(DB::table('hubs'))->orderBy('id')->get(['id', 'company_id', 'name']) as $agence) {
            $ecrit = (float) ($caisse[$agence->id] ?? 0);
            $recu = (float) ($remises[$agence->id] ?? 0);
            if ($this->nul($ecrit - $recu)) {
                continue;
            }
            $lignes[] = [$agence->company_id, $agence->id, $agence->name,
                $this->montant($recu), $this->montant($ecrit), $this->montant($ecrit - $recu)];
        }

        $this->rendre('5. Remises d\'espèces par agence', ['Société', 'Agence', 'Nom', 'Remises', 'Relevé d\'agence', 'Écart'], $lignes,
            'Deux écarts opposés dans une même société : une remise corrigée ou supprimée depuis l\'autre agence.');
    }

    private function releves(): void
    {
        $doubles = $this->societe(DB::table('invoice_parcels'))->whereNotNull('parcel_id')
            ->groupBy('parcel_id')->havingRaw('COUNT(DISTINCT invoice_id) > 1')->pluck('parcel_id');

        $lignes = [];
        foreach ($doubles->chunk(500) as $lot) {
            $factures = DB::table('invoice_parcels as l')
                ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->leftJoin('parcels as p', 'p.id', '=', 'l.parcel_id')
                ->whereIn('l.parcel_id', $lot->all())->orderBy('l.id')
                ->get(['l.parcel_id', 'l.current_payable', 'i.company_id', 'i.merchant_id', 'i.invoice_id', 'p.tracking_id']);
            foreach ($factures->groupBy('parcel_id') as $id => $groupe) {
                $premier = $groupe->first();
                $lignes[] = [$premier->company_id, $premier->merchant_id, $premier->tracking_id ?? '#' . $id,
                    $groupe->pluck('invoice_id')->unique()->implode(', '), $this->montant($premier->current_payable)];
            }
        }

        $this->rendre('6. Colis sur deux relevés', ['Société', 'Marchand', 'Colis', 'Relevés', 'Net du colis'], $lignes);
    }

    /* ───────────── outils ───────────── */

    /** Le périmètre demandé, sinon toutes les sociétés. */
    private function societe(Builder $requete, string $colonne = 'company_id'): Builder
    {
        return $requete->when($this->option('societe'), fn ($q, $id) => $q->where($colonne, $id));
    }

    /** Σ(entrées) − Σ(sorties), par valeur de `$cle`. */
    private function entreesMoinsSorties(Builder $requete, string $cle, int $entree, int $sortie): Collection
    {
        return $requete->groupBy($cle)
            ->selectRaw("$cle as cle, SUM(CASE WHEN type = ? THEN amount WHEN type = ? THEN -amount ELSE 0 END) as total", [$entree, $sortie])
            ->pluck('total', 'cle');
    }

    /** Un libellé dans toutes les langues du socle : il a été écrit dans celle de l'opérateur. */
    private function libelles(string $cle, string $ancien): array
    {
        $textes = [$ancien];
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) as $dossier) {
            $textes[] = (string) __($cle, [], basename($dossier));
        }

        return array_flip(array_unique($textes));
    }

    private function nul(float $valeur): bool
    {
        return abs($valeur) < self::EPSILON;
    }

    /** Au centime seulement s'il y en a : un arrondi cacherait ce qui identifie l'écart. */
    private function montant(float|int|string|null $valeur): string
    {
        $valeur = (float) $valeur;
        $decimales = $this->nul($valeur - round($valeur)) ? 0 : 2;

        return number_format($valeur, $decimales, ',', "\xC2\xA0") . "\xC2\xA0F";
    }

    private function rendre(string $titre, array $entetes, array $lignes, ?string $note = null): void
    {
        $this->newLine();
        if ($lignes === []) {
            $this->info($titre . ' : rien à signaler.');

            return;
        }

        $this->constats += count($lignes);
        $this->warn(sprintf('%s : %d ligne(s) à examiner.', $titre, count($lignes)));
        $this->table($entetes, $lignes);
        if ($note !== null) {
            $this->line($note);
        }
    }
}
