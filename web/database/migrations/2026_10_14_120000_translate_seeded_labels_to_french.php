<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S150 — les libellés que les semences du socle avaient écrits en anglais se lisent en
 * français sur une installation déjà amorcée.
 *
 * Les six semences (`AccountHeadSeeder`, `DeliverycategorySeeder`, `PackagingSeeder`,
 * `DepartmentSeeder`, `DesignationSeeder`, `RoleSeeder`) parlent français depuis S150 ;
 * une base installée avant garde leurs lignes anglaises (« Payment received from
 * Merchant », « Bubble Poly », « Chief Executive Officer (CEO) », « Super Admin »…) et
 * les affiche telles quelles dans les listes déroulantes du back-office.
 *
 * ⚠️ Ne réécrit QUE les lignes encore à la valeur d'usine, mot pour mot. Un libellé que
 * le transporteur a renommé lui appartient et n'est pas touché ; une ligne déjà française
 * ne change pas. C'est ce qui rend la migration rejouable sans dégât, et réversible. Le
 * `slug` des rôles, que le code compare, n'est pas un libellé : il ne bouge pas.
 */
return new class extends Migration
{
    /** table => [colonne, [anglais d'usine => français]] */
    public const LIBELLES = [
        'account_heads' => ['name', [
            'Payment received from Merchant' => 'Paiement reçu du marchand',
            'Cash received from delivery man' => 'Espèces reçues du livreur',
            'Payment paid to merchant' => 'Paiement versé au marchand',
            'Commission paid to delivery man' => 'Commission versée au livreur',
            'Payment receive from hub' => 'Paiement reçu de l\'agence',
            'Others' => 'Autres',
        ]],
        'deliverycategories' => ['title', [
            'KG' => 'Poids (kg)',
            'Mobile' => 'Téléphone',
            'Laptop' => 'Ordinateur portable',
            'Tabs' => 'Tablette',
            'Gaming Kybord' => 'Clavier de jeu',
            'Cosmetices' => 'Cosmétiques',
        ]],
        'packagings' => ['name', [
            'Poly' => 'Sachet',
            'Bubble Poly' => 'Sachet à bulles',
            'Box' => 'Carton',
            'Box Poly' => 'Carton et sachet',
        ]],
        'departments' => ['title', [
            'General Management' => 'Direction générale',
            'Operations' => 'Opérations',
            'Finance' => 'Finances',
            'Sales' => 'Ventes',
            'Human Resource' => 'Ressources humaines',
            'Purchase' => 'Achats',
        ]],
        'designations' => ['title', [
            'Chief Executive Officer (CEO)' => 'Directeur général (DG)',
            'Chief Operating Officer (COO)' => 'Directeur des opérations',
            'Chief Financial Officer (CFO)' => 'Directeur administratif et financier (DAF)',
            'Chief Technology Officer (CTO)' => 'Directeur technique',
            'Chief Legal Officer (CLO)' => 'Directeur juridique',
            'Chief Marketing Officer (CMO)' => 'Directeur marketing',
        ]],
        'roles' => ['name', [
            'Super Admin' => 'Super administrateur',
            'Admin' => 'Administrateur',
            'User' => 'Utilisateur',
        ]],
    ];

    public function up(): void
    {
        $this->renommer(false);
    }

    public function down(): void
    {
        $this->renommer(true);
    }

    private function renommer(bool $versAnglais): void
    {
        foreach (self::LIBELLES as $table => [$colonne, $libelles]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($libelles as $anglais => $francais) {
                [$de, $vers] = $versAnglais ? [$francais, $anglais] : [$anglais, $francais];
                DB::table($table)->where($colonne, $de)->update([$colonne => $vers]);
            }
        }
    }
};
