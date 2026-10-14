<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * **S150** — le back-office est français par défaut jusque dans ce que les filets S117 à S119 ne
 * lisaient pas : les **attributs** affichés (`title`, `data-title`, `aria-label`, `placeholder`),
 * la **langue déclarée** de la page (`<html lang>`), les **scripts écrits dans une vue**
 * (`confirm()`, libellés d'un sélecteur de période, titre d'un marqueur), la langue des
 * **bibliothèques** (moment, Select2, datepicker, Summernote, Google Maps).
 *
 * Le relevé du 2026-10-14 : 34 `aria-label="Close"`, 17 info-bulles « Add », « Print »,
 * « Parcel Map », cinq titres de fenêtre modale (« Recharge your Wallet », « Salary Reports »),
 * sept pages servies déclarées `lang="en"`, deux scripts de vue en anglais, dix cartes Google
 * chargées sans langue, et quatre bibliothèques laissées à leur anglais d'usine.
 *
 * Règles tenues ici : un attribut affiché passe par `__()` ; la langue d'une page servie est
 * celle de l'application ; un script de vue lit `trad` ou `@json(__())` ; une carte Google se
 * charge dans la langue de la page ; le pied de page fait parler les bibliothèques.
 */
class BackOfficeAttributesSpeakFrenchTest extends TestCase
{
    /** Vues qu'aucun utilisateur n'atteint, et pourquoi (S117), plus les écrans de modules retirés. */
    private const EXEMPTEES = [
        'installer/' => 'installateur du socle, fermé sur toute base installée (S88)',
        'welcome.blade.php' => 'page d\'accueil par défaut de Laravel, aucune route ne la sert',
        'backend/payout/' => 'module « payout » coupé (D10)',
        'backend/merchant_panel/sslecommerz/' => 'pages de démonstration SSLCommerz, aucune route ne les sert (S116)',
        'backend/merchant_panel/onlinepayment/' => 'module coupé (D10) ou passerelle désactivée (S21)',
        'backend/addons/' => 'routes retirées (S124), vues conservées en code mort neutralisé',
    ];

    /** Attributs dont le navigateur ou le lecteur d'écran affiche la valeur. */
    private const ATTRIBUTS = ['title', 'data-title', 'aria-label', 'placeholder', 'data-placeholder', 'data-original-title', 'alt'];

    /** Valeurs d'attribut qui ne sont pas du texte : un rôle ARIA, un exemple de code pays. */
    private const TELS_QUELS = ['breadcrumb', 'TG'];

    /** Formes par lesquelles un script de vue affiche un texte (mêmes familles que S119). */
    private const FORMES = [
        '/\b(?:confirm|alert)\(\s*[\'"][^\'"]*\p{L}{2,}/u',
        '/\b(?:title|text|html|label|cancelLabel|applyLabel|customRangeLabel|placeholder|confirmButtonText|cancelButtonText)\s*:\s*[\'"][^\'"]*\p{L}{3,}[^\'"]*[\'"]/u',
        '/[\'"](?:Today|Yesterday|Last \d+ Days|This Month|Last Month|Clear|Apply|Cancel)[\'"]\s*:/',
    ];

    /** @return iterable<string, \Symfony\Component\Finder\SplFileInfo> */
    private function vuesServies(): iterable
    {
        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php')->sortByName() as $vue) {
            $chemin = str_replace('\\', '/', $vue->getRelativePathname());
            foreach (array_keys(self::EXEMPTEES) as $exemptee) {
                if ($chemin === $exemptee || (str_ends_with($exemptee, '/') && str_starts_with($chemin, $exemptee))) {
                    continue 2;
                }
            }
            yield $chemin => $vue;
        }
    }

    public function test_every_exempted_view_still_exists(): void
    {
        foreach (array_keys(self::EXEMPTEES) as $exemptee) {
            $this->assertFileExists(resource_path('views/' . rtrim($exemptee, '/')), "{$exemptee} : exemption sans objet, la retirer");
        }
    }

    public function test_no_displayed_attribute_holds_hardcoded_text(): void
    {
        $litteraux = [];
        $lues = 0;
        $forme = '/\s(' . implode('|', self::ATTRIBUTS) . ')="([^"{]*\p{L}{2,}[^"]*)"/u';
        foreach ($this->vuesServies() as $chemin => $vue) {
            $lues++;
            $source = preg_replace('/\{\{--.*?--\}\}|<script\b.*?<\/script>|<style\b.*?<\/style>|<!--.*?-->/s', ' ', $vue->getContents());
            if (preg_match_all($forme, $source, $trouves, PREG_SET_ORDER)) {
                foreach ($trouves as [, $attribut, $valeur]) {
                    if (! in_array(trim($valeur), self::TELS_QUELS, true)) {
                        $litteraux[] = "{$chemin} : {$attribut}=\"{$valeur}\"";
                    }
                }
            }
        }

        $this->assertGreaterThan(300, $lues, 'le parcours a bien lu les vues');
        $this->assertSame([], $litteraux, "attribut écrit en dur :\n" . implode("\n", $litteraux));
    }

    public function test_every_served_page_declares_the_application_language(): void
    {
        $anglaises = [];
        foreach ($this->vuesServies() as $chemin => $vue) {
            if (preg_match_all('/<html\b[^>]*\blang=("[^"]*"|\'[^\']*\')/i', $vue->getContents(), $langues)) {
                foreach ($langues[1] as $langue) {
                    if (! str_contains($langue, 'app()->getLocale()')) {
                        $anglaises[] = "{$chemin} : lang={$langue}";
                    }
                }
            }
        }

        $this->assertSame([], $anglaises, "page servie dans une langue figée :\n" . implode("\n", $anglaises));
    }

    public function test_no_inline_script_displays_a_literal(): void
    {
        $litteraux = [];
        foreach ($this->vuesServies() as $chemin => $vue) {
            if (! preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $vue->getContents(), $scripts)) {
                continue;
            }
            foreach ($scripts[1] as $script) {
                // ce que Blade rend (traduit) n'est pas un littéral du script
                $script = preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}|@json\((?:[^()]|\([^()]*\))*\)|\/\*.*?\*\/|^\s*\/\/.*$/ms', '', $script);
                foreach (self::FORMES as $forme) {
                    if (preg_match_all($forme, $script, $trouves)) {
                        foreach ($trouves[0] as $trouve) {
                            $litteraux[] = "{$chemin} : " . trim($trouve);
                        }
                    }
                }
            }
        }

        $this->assertSame([], $litteraux, "texte écrit en dur dans un script de vue :\n" . implode("\n", $litteraux));
    }

    public function test_google_maps_loads_in_the_page_language(): void
    {
        $sansLangue = [];
        $cartes = 0;
        foreach ($this->vuesServies() as $chemin => $vue) {
            if (preg_match_all('/maps\.googleapis\.com\/maps\/api\/js\?[^"\']*/', $vue->getContents(), $appels)) {
                foreach ($appels[0] as $appel) {
                    $cartes++;
                    if (! str_contains($appel, 'language={{ app()->getLocale() }}') || ! str_contains($appel, 'region=BJ')) {
                        $sansLangue[] = "{$chemin} : {$appel}";
                    }
                }
            }
        }

        $this->assertGreaterThanOrEqual(10, $cartes, 'le parcours a bien lu les cartes');
        $this->assertSame([], $sansLangue, "carte Google chargée sans la langue de la page :\n" . implode("\n", $sansLangue));
    }

    /** Le pied de page rend `trad` puis fait parler moment, Select2, datepicker et Summernote — avant ET après les scripts empilés. */
    public function test_the_footer_makes_the_libraries_speak_the_page_language(): void
    {
        $pied = file_get_contents(resource_path('views/backend/partials/footer.blade.php'));

        $moment = strpos($pied, 'moment.min.js');
        $momentFr = strpos($pied, "/libs/js/i18n/moment-fr.js");
        $trad = strpos($pied, "var trad = @json(__('js'));");
        $langue = strpos($pied, "/libs/js/i18n/langue.js");
        $pile = strpos($pied, "@stack('scripts')");
        $summernoteFr = strpos($pied, "/libs/js/i18n/summernote-fr-FR.js");
        $rejoue = strpos($pied, '<script>appliquerLangue();</script>');

        foreach (compact('moment', 'momentFr', 'trad', 'langue', 'pile', 'summernoteFr', 'rejoue') as $nom => $position) {
            $this->assertNotFalse($position, "pied de page : {$nom} absent");
        }
        $this->assertLessThan($momentFr, $moment, 'la locale de moment se charge après moment');
        $this->assertLessThan($langue, $trad, 'langue.js lit trad : il se charge après');
        $this->assertLessThan($pile, $langue, 'les défauts sont posés avant les scripts empilés');
        $this->assertLessThan($summernoteFr, $pile, 'la langue de Summernote se charge après la vue qui charge Summernote');
        $this->assertLessThan($rejoue, $summernoteFr, 'puis les défauts sont reposés');
    }

    /** `langue.js` ne lit que des clés de `trad` qui existent, dans les deux langues servies ; les fichiers vendus sont ceux attendus. */
    public function test_the_language_script_reads_only_existing_catalogue_keys(): void
    {
        $script = file_get_contents(public_path('backend/libs/js/i18n/langue.js'));
        preg_match_all('/\btrad\.([a-z0-9_]+)/', $script, $cles);
        $this->assertNotEmpty($cles[1]);
        foreach (['fr', 'en'] as $langue) {
            $catalogue = require lang_path("{$langue}/js.php");
            foreach (array_unique($cles[1]) as $cle) {
                $this->assertArrayHasKey($cle, $catalogue, "langue.js lit trad.{$cle}, absente de lang/{$langue}/js.php");
            }
        }
        $this->assertStringContainsString('window.appliquerLangue = appliquerLangue;', $script);
        $this->assertDoesNotMatchRegularExpression('/[\'"][A-Z][a-z]+ [a-z]+/', $script, 'langue.js n\'écrit aucun texte en dur');

        $moment = file_get_contents(public_path('backend/libs/js/i18n/moment-fr.js'));
        $this->assertStringContainsString("defineLocale('fr'", $moment);
        $summernote = file_get_contents(public_path('backend/libs/js/i18n/summernote-fr-FR.js'));
        $this->assertStringStartsWith('// S150', $summernote);
        $this->assertStringContainsString('if (window.jQuery && jQuery.summernote) {', $summernote, 'gardé : sans Summernote sur la page, rien à étendre');
        $this->assertStringContainsString("'fr-FR': {", $summernote);
    }
}
