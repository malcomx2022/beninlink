<?php

namespace Database\Seeders;

use App\Enums\AccountHeads;
use App\Enums\Status;
use App\Models\Backend\AccountHead;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AccountHeadSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {


        //income
        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::INCOME;
        $account_heads->name   = 'Paiement reçu du marchand';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();

        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::INCOME;
        $account_heads->name   = 'Espèces reçues du livreur';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();

        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::INCOME;
        $account_heads->name   = 'Autres';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();


        //expense
        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::EXPENSE;
        $account_heads->name   = 'Paiement versé au marchand';
        $account_heads->status = Status::INACTIVE;
        $account_heads->save();

        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::EXPENSE;
        $account_heads->name   = 'Commission versée au livreur';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();

        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::EXPENSE;
        $account_heads->name   = 'Autres';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();

        // Décision métier 2026-09-05 : chapitre des dépenses d'acquisition. Les
        // dépenses de la société plateforme saisies ici alimentent le CAC du
        // reporting SaaS (config/saas_reporting.php, mot-clé « acquisition »).
        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::EXPENSE;
        $account_heads->name   = 'Marketing et acquisition clients';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();

        $account_heads         = new AccountHead();
        $account_heads->type   = AccountHeads::INCOME;
        $account_heads->name   = 'Paiement reçu de l\'agence';
        $account_heads->status = Status::ACTIVE;
        $account_heads->save();


    }
}
