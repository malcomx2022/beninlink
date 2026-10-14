<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MountsTenantRoutes;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * **S150** — une session neuve du back-office parle français, quoi que dise le navigateur.
 *
 * Le site et le back-office ne négocient pas leur langue par `Accept-Language` (c'est l'API
 * qui le fait, S90) : la locale par défaut (`config('app.locale')`, `fr`) s'applique à qui
 * n'a rien choisi, et `LanguageManager` ne sert que les langues de `config/locales.php`. Ce
 * test fixe les deux : un navigateur anglais lit du français ; une session qui porte une
 * locale non servie (`zh`) retombe sur le français et la session est nettoyée ; une langue
 * servie choisie par l'utilisateur (`en`) est respectée.
 */
class FreshSessionSpeaksFrenchTest extends TestCase
{
    use MountsTenantRoutes;
    use RefreshDatabase;
    use SeedsTenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenant();
        $this->mountTenantRoutes(); // la page de connexion est celle du site d'un transporteur
    }

    public function test_a_fresh_session_reads_the_login_page_in_french(): void
    {
        $page = $this->get(self::HOTE . '/login')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="fr"', $page);
        $this->assertStringContainsString('Se connecter', $page);
        $this->assertStringNotContainsString('Sign in', $page);
    }

    public function test_an_english_browser_still_reads_french_by_default(): void
    {
        $page = $this->withHeaders(['Accept-Language' => 'en-US,en;q=0.9'])->get(self::HOTE . '/login')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="fr"', $page);
        $this->assertStringContainsString('Se connecter', $page);
    }

    public function test_an_unserved_locale_in_session_falls_back_to_french_and_is_forgotten(): void
    {
        $reponse = $this->withSession(['locale' => 'zh'])->get(self::HOTE . '/login')->assertOk();

        $this->assertStringContainsString('<html lang="fr"', $reponse->getContent());
        $reponse->assertSessionMissing('locale');
    }

    public function test_a_served_language_chosen_by_the_user_is_respected(): void
    {
        $page = $this->withSession(['locale' => 'en'])->get(self::HOTE . '/login')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="en"', $page);
        $this->assertStringContainsString('Sign in', $page);
    }
}
