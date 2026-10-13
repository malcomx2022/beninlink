<?php

// Provisionnement du seul service jetable de la suite, jamais du serveur.
if (getenv('CONCURRENCY_TESTS_ALLOWED') !== '1'
    || getenv('DB_CONNECTION') !== 'mysql'
    || ! str_starts_with((string) getenv('DB_DATABASE'), 'beninlink_concurrency')) {
    fwrite(STDERR, "Base jetable beninlink_concurrency* requise.\n");
    exit(2);
}

$pdo = new PDO(
    'mysql:host='.getenv('DB_HOST').';port='.(getenv('DB_PORT') ?: '3306').';dbname='.getenv('DB_DATABASE'),
    getenv('DB_USERNAME'), getenv('DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (str_contains($version, 'MariaDB')) {
    $pdo->exec('SET GLOBAL innodb_snapshot_isolation=OFF');
}
echo "Service jetable prêt pour les lectures courantes MySQL sous verrou.\n";
