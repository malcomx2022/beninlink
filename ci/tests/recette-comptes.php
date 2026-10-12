<?php
define('RECETTE_COMPTES_TEST', true);
require __DIR__.'/../recette-comptes.php';

function check(bool $condition): void {
    if (!$condition) throw new RuntimeException('Assertion du contrôle échouée');
}

$credentials = ['unique_id' => 'factice', 'password' => "factice'\"\n$(exit 73)"];
$guard = new class {
    public array $credentials;
    public bool $valid = false;
    public int $reads = 0;
    public ?object $user = null;
    public bool $throws = false;
    public function validate(array $credentials): bool {
        $this->credentials = $credentials;
        if ($this->throws) throw new RuntimeException('message privé factice');
        return $this->valid;
    }
    public function getLastAttempted(): ?object { $this->reads++; return $this->user; }
};
check(recetteCompte($guard, $credentials, 2, 1) === 'INVALID_CREDENTIALS');
check($guard->reads === 0 && $guard->credentials === $credentials);
$guard->valid = true;
$guard->user = (object) ['user_type' => 3, 'status' => 1];
check(recetteCompte($guard, $credentials, 2, 1) === 'ROLE_MISMATCH');
$guard->user = (object) ['user_type' => '2', 'status' => '0'];
check(recetteCompte($guard, $credentials, 2, 1) === 'ACCOUNT_INACTIVE');
$guard->user->status = '1';
check(recetteCompte($guard, $credentials, 2, 1) === 'READY');
$guard->user = null;
check(recetteCompte($guard, $credentials, 2, 1) === 'UNAVAILABLE');
$guard->throws = true;
ob_start();
check(recetteCompte($guard, $credentials, 2, 1) === 'UNAVAILABLE');
check(ob_get_clean() === '');
$pairs = ['mobile' => $credentials, 'mobile-livreur' => $credentials];
check(recettePaires(json_encode($pairs)) === $pairs);
foreach (['{', '{}', json_encode(['mobile' => $credentials]), json_encode($pairs + ['admin' => $credentials]), json_encode(['mobile' => ['unique_id' => 'x', 'password' => ''], 'mobile-livreur' => $credentials])] as $bad) {
    $refused = false;
    try { recettePaires($bad); } catch (Throwable $exception) { $refused = true; }
    check($refused);
}
// Sans Laravel dans ce répertoire : échec fermé, sortie de bootstrap absorbée.
putenv('RECETTE_ACTORS='.json_encode($pairs));
ob_start();
check(recetteControle() === ['mobile' => 'UNAVAILABLE', 'mobile-livreur' => 'UNAVAILABLE']);
check(ob_get_clean() === '');
// Un bootstrap qui s'arrête sans lever d'exception ne publie pas sa sortie.
$dir = sys_get_temp_dir().'/recette-comptes-'.bin2hex(random_bytes(8));
mkdir($dir.'/vendor', 0700, true);
try {
    file_put_contents($dir.'/vendor/autoload.php', '<?php echo "sortie-privee-factice"; exit(0);');
    $process = proc_open([PHP_BINARY, __DIR__.'/../recette-comptes.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir);
    check(is_resource($process));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    check(proc_close($process) === 0 && $output === '');
} finally {
    unlink($dir.'/vendor/autoload.php');
    rmdir($dir.'/vendor');
    rmdir($dir);
}
fwrite(STDOUT, "Contrôle comptes : validation, rôles, statut, refus et confidentialité vérifiés.\n");
