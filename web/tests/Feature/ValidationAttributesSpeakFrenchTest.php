<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * **S150** — un refus de validation nomme le champ en français.
 *
 * Laravel compose « Le champ :attribute est obligatoire. » avec `validation.attributes.{champ}`,
 * sinon avec le **nom technique** du champ : « Le champ cash_collection est obligatoire. »,
 * « Le champ merchant_account est obligatoire. ». Le relevé du 2026-10-14 comptait 163 champs
 * validés par `app/` pour 27 libellés — et quatre « libellés » qui étaient des phrases
 * (« L'utilisateur est déjà assigné. »), que deux écrans affichaient comme messages.
 *
 * Règles : tout champ nommé par une règle de validation (FormRequest, `Validator::make`,
 * `$request->validate`) a son libellé dans `lang/fr/validation.php` **et** `lang/en/` ; un
 * libellé nomme le champ, il ne fait pas de phrase.
 */
class ValidationAttributesSpeakFrenchTest extends TestCase
{
    private const REGLES = 'required|nullable|sometimes|numeric|integer|string|email|min|max|in|exists|unique|digits|regex|image|mimes|date|boolean|array|bail|confirmed|same|size|between|url|alpha|accepted|present|filled|prohibited|gt|gte|lt|lte';

    /** @return array<string, list<string>> champ => fichiers qui le valident */
    private function champsValides(): array
    {
        $champs = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $fichier) {
            $source = $fichier->getContents();
            if (! preg_match('/Validator::make|->validate\(|function rules\(/', $source)) {
                continue;
            }
            preg_match_all('/[\'"]([a-zA-Z_][a-zA-Z0-9_.*]*)[\'"]\s*=>\s*(?:\[|[\'"](?:' . self::REGLES . ')[\'"|])/', $source, $regles);
            foreach ($regles[1] as $champ) {
                $champs[$champ][] = $fichier->getRelativePathname();
            }
        }
        ksort($champs);

        return $champs;
    }

    public function test_every_validated_field_has_a_label_in_both_languages(): void
    {
        $champs = $this->champsValides();
        $this->assertGreaterThan(150, count($champs), 'le parcours a bien lu les règles');

        $manquants = [];
        foreach (['fr', 'en'] as $langue) {
            $libelles = (require lang_path("{$langue}/validation.php"))['attributes'];
            foreach ($champs as $champ => $fichiers) {
                if (! array_key_exists($champ, $libelles)) {
                    $manquants[] = "{$langue} : {$champ} (" . implode(', ', array_unique($fichiers)) . ')';
                }
            }
        }

        $this->assertSame([], $manquants, "champ validé sans libellé :\n" . implode("\n", $manquants));
    }

    public function test_a_label_names_the_field_and_makes_no_sentence(): void
    {
        $phrases = [];
        foreach (['fr', 'en'] as $langue) {
            foreach ((require lang_path("{$langue}/validation.php"))['attributes'] as $champ => $libelle) {
                if (! is_string($libelle) || $libelle === '' || str_ends_with(trim($libelle), '.') || preg_match('/\b(already|déjà)\b/u', $libelle)) {
                    $phrases[] = "{$langue} : {$champ} => " . var_export($libelle, true);
                }
            }
        }

        $this->assertSame([], $phrases, "un libellé d'attribut n'est pas un message :\n" . implode("\n", $phrases));
    }

    /** Les deux messages que le socle rangeait parmi les attributs existent sous leur nom, en français. */
    public function test_the_moved_messages_exist_in_french(): void
    {
        app()->setLocale('fr');
        foreach (['user_already_assigned', 'user_already_exists', 'delivery_category_taken'] as $cle) {
            $this->assertNotSame("validation.{$cle}", __("validation.{$cle}"), "validation.{$cle} manque");
            $this->assertStringEndsWith('.', __("validation.{$cle}"));
        }
    }

    /** Ce qu'un marchand lit quand un champ manque : le nom du champ, pas son identifiant technique. */
    public function test_a_refusal_names_the_field_in_french(): void
    {
        app()->setLocale('fr');
        $erreurs = Validator::make([], ['cash_collection' => 'required', 'merchant_account' => 'required', 'zone_id' => 'required'])->errors();

        $this->assertSame('Le champ Montant à encaisser est obligatoire.', $erreurs->first('cash_collection'));
        $this->assertSame('Le champ Compte de versement est obligatoire.', $erreurs->first('merchant_account'));
        $this->assertSame('Le champ Zone est obligatoire.', $erreurs->first('zone_id'));
    }
}
