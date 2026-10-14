<?php

namespace Tests\Feature;

use App\Models\Backend\Role;
use Database\Seeders\AccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * **S150** — les libellés que les semences écrivent se lisent en français, et une base amorcée
 * avant S150 les rattrape par migration.
 *
 * Les six semences du socle (`AccountHeadSeeder`, `DeliverycategorySeeder`, `PackagingSeeder`,
 * `DepartmentSeeder`, `DesignationSeeder`, `RoleSeeder`) remplissaient les listes déroulantes
 * du back-office en anglais : « Payment received from Merchant », « Bubble Poly », « Chief
 * Executive Officer (CEO) », « Super Admin ». S92 avait traduit les sociétés, agences et
 * comptes ; ces listes restaient. Le `slug` d'un rôle, lui, est comparé par le code
 * (`where('slug', 'user')`) : il ne bouge pas.
 */
class SeededLabelsSpeakFrenchTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTenant;

    private const MIGRATION = 'database/migrations/2026_10_14_120000_translate_seeded_labels_to_french.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        $this->seed(AccountHeadSeeder::class);
    }

    /** @return array<string, array{0: string, 1: array<string, string>}> */
    private function libelles(): array
    {
        return (require base_path(self::MIGRATION))::LIBELLES;
    }

    public function test_the_seeds_write_no_english_factory_label(): void
    {
        $restes = [];
        foreach ($this->libelles() as $table => [$colonne, $libelles]) {
            foreach (DB::table($table)->pluck($colonne) as $valeur) {
                if (array_key_exists($valeur, $libelles)) {
                    $restes[] = "{$table}.{$colonne} : « {$valeur} »";
                }
            }
            $this->assertNotEmpty(array_intersect(DB::table($table)->pluck($colonne)->all(), array_values($libelles)), "{$table} : la semence a bien écrit ses libellés français");
        }

        $this->assertSame([], $restes, "libellé anglais semé :\n" . implode("\n", $restes));
    }

    public function test_role_slugs_are_the_ones_the_code_compares(): void
    {
        $this->assertSame(['super-admin', 'admin', 'user'], Role::orderBy('id')->pluck('slug')->all());
        $this->assertSame(['Super administrateur', 'Administrateur', 'Utilisateur'], Role::orderBy('id')->pluck('name')->all());
    }

    /** La migration rattrape une base anglaise, ne touche pas un libellé renommé, se rejoue sans dégât et se défait. */
    public function test_the_migration_renames_only_factory_labels_and_is_idempotent(): void
    {
        $migration = require base_path(self::MIGRATION);
        DB::table('departments')->where('title', 'Marketing')->update(['title' => 'Marketing et communication']); // renommé par le transporteur

        $migration->down();
        $this->assertSame('Super Admin', Role::where('slug', 'super-admin')->value('name'));
        $this->assertTrue(DB::table('packagings')->where('name', 'Bubble Poly')->exists());
        $this->assertTrue(DB::table('departments')->where('title', 'General Management')->exists());

        $migration->up();
        $this->assertSame('Super administrateur', Role::where('slug', 'super-admin')->value('name'));
        $this->assertSame('super-admin', Role::where('name', 'Super administrateur')->value('slug'), 'le slug ne bouge pas');
        $this->assertTrue(DB::table('packagings')->where('name', 'Sachet à bulles')->exists());
        $this->assertTrue(DB::table('departments')->where('title', 'Direction générale')->exists());
        $this->assertTrue(DB::table('departments')->where('title', 'Marketing et communication')->exists(), 'un libellé renommé appartient au transporteur');
        $this->assertTrue(DB::table('account_heads')->where('name', 'Paiement reçu du marchand')->exists());

        $avant = DB::table('designations')->orderBy('id')->pluck('title')->all();
        $migration->up();
        $this->assertSame($avant, DB::table('designations')->orderBy('id')->pluck('title')->all(), 'rejouée, la migration ne change rien');
    }
}
