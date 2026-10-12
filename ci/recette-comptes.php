<?php
// Diagnostic opérateur, hors routes HTTP : le guard valide uniquement les deux
// paires déclarées. Pas de session, de jeton, de recherche d'un autre compte.
function recetteCompte(object $guard, array $credentials, int $role, int $active): string
{
    try {
        if (!$guard->validate($credentials)) {
            return 'INVALID_CREDENTIALS';
        }
        $user = $guard->getLastAttempted();
        if (!$user) {
            return 'UNAVAILABLE';
        }
        if ((int) $user->user_type !== $role) {
            return 'ROLE_MISMATCH';
        }
        return (int) $user->status === $active ? 'READY' : 'ACCOUNT_INACTIVE';
    } catch (Throwable $exception) {
        return 'UNAVAILABLE';
    }
}

function recettePaires(string $json): array
{
    $pairs = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($pairs) || array_keys($pairs) !== ['mobile', 'mobile-livreur']) {
        throw new RuntimeException('Configuration invalide');
    }
    foreach ($pairs as $pair) {
        if (!is_array($pair) || array_keys($pair) !== ['unique_id', 'password']) {
            throw new RuntimeException('Configuration invalide');
        }
        foreach ($pair as $value) {
            if (!is_string($value) || $value === '' || strlen($value) > 4096) {
                throw new RuntimeException('Configuration invalide');
            }
        }
    }
    return $pairs;
}

function recetteControle(): array
{
    $result = ['mobile' => 'UNAVAILABLE', 'mobile-livreur' => 'UNAVAILABLE'];
    $level = ob_get_level();
    // Même un exit/fatal pendant le bootstrap ne doit pas vider une sortie
    // applicative dans le journal public du SDK SSH.
    ob_start(static fn (string $output): string => '');
    ini_set('display_errors', '0');
    try {
        $pairs = recettePaires(getenv('RECETTE_ACTORS') ?: '');
        // Le répertoire est celui du Laravel déjà déployé, pas un autre .env.
        require getcwd().'/vendor/autoload.php';
        $app = require getcwd().'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (rtrim((string) $app['config']->get('app.url'), '/') !== 'https://recette.beninlink.app') {
            return $result;
        }
        $roles = ['mobile' => App\Enums\UserType::MERCHANT, 'mobile-livreur' => App\Enums\UserType::DELIVERYMAN];
        foreach ($roles as $label => $role) {
            $result[$label] = recetteCompte($app['auth']->guard(), $pairs[$label], $role, App\Enums\Status::ACTIVE);
        }
    } catch (Throwable $exception) {
        // Ne pas rendre les messages de bootstrap/SQL, les modèles ou les paires.
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }
    return $result;
}

if (!defined('RECETTE_COMPTES_TEST')) {
    fwrite(STDOUT, 'BENINLINK_RECETTE='.json_encode([
        'schemaVersion' => 1, 'apps' => recetteControle(),
    ], JSON_THROW_ON_ERROR).PHP_EOL);
}
