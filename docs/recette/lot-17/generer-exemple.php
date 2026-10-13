<?php

/**
 * Exemple documentaire uniquement : réutilise le décor de SettlementStatementTest.
 * PHP 8.3, dépendances de dev, SQLite en mémoire, sans cache de configuration.
 * Ne pas exécuter sur un serveur déployé ; voir le README pour le conteneur isolé.
 */
$root = dirname(__DIR__, 3);
if (getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== ':memory:'
    || is_file($root . '/web/bootstrap/cache/config.php')) {
    throw new RuntimeException('Exemple réservé à testing / SQLite en mémoire sans config en cache.');
}
$destination = $argv[1] ?? '';
if (! is_dir($destination)) {
    throw new RuntimeException('Fournir un répertoire de sortie existant.');
}
require $root . '/web/vendor/autoload.php';
(new PHPUnit\TextUI\Configuration\Builder())->build(['phpunit', '--configuration', $root . '/web/phpunit.xml']);

$fixture = new class('test_le_releve_genere_porte_un_numero_conforme_et_le_net_attendu') extends Tests\Feature\SettlementStatementTest {
    public function createApplication(): Illuminate\Foundation\Application
    {
        $app = require dirname(__DIR__, 3) . '/web/bootstrap/app.php';
        // Après lecture de la configuration, avant les providers et leur accès DB.
        $app->beforeBootstrapping(Illuminate\Foundation\Bootstrap\RegisterProviders::class,
            static function (Illuminate\Foundation\Application $app): void {
                $config = $app->make('config');
                $database = $config->get('database.connections.' . $config->get('database.default'));
                if (! $app->environment('testing') || ($database['driver'] ?? null) !== 'sqlite'
                    || ($database['database'] ?? null) !== ':memory:' || ! empty($database['url'])) {
                    fwrite(STDERR, "Exemple refusé : SQLite en mémoire sans URL requis.\n");
                    exit(1);
                }
            });
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }
};
(new ReflectionMethod($fixture, 'setUp'))->invoke($fixture);
try {
    app()->setLocale('fr');
    Illuminate\Support\Facades\Mail::fake();
    Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-10-13 12:00:00', 'UTC'));
    $merchant = App\Models\Backend\Merchant::firstOrFail();
    $merchant->forceFill([
        'business_name' => 'PME EXEMPLE FICTIF', 'merchant_unique_id' => 'DEMO017',
        'ifu' => '0000000000002', 'rccm' => 'EXEMPLE-FICTIF-PME', 'address' => 'Adresse fictive',
    ])->save();
    $merchant->user->forceFill(['mobile' => '', 'email' => 'exemple@example.test'])->save();
    App\Models\Backend\GeneralSettings::findOrFail($merchant->company_id)->forceFill([
        'name' => 'TRANSPORTEUR EXEMPLE FICTIF', 'ifu' => '0000000000001',
        'rccm' => 'EXEMPLE-FICTIF-TRANSPORTEUR', 'address' => 'Adresse fictive',
        'phone' => '', 'email' => 'transporteur@example.test',
    ])->save();

    // Réemploi exact des trois colis de la fiche comptable, sans copier leurs calculs.
    $invoice = (new ReflectionMethod(Tests\Feature\SettlementStatementTest::class, 'genererReleve'))->invoke($fixture);
    $invoice->forceFill(['status' => App\Enums\InvoiceStatus::PAID, 'paid_on' => '2026-10-14'])->save();
    $invoice = $invoice->fresh();
    $statement = App\Services\Invoicing\SettlementStatement::for($invoice);
    $lines = App\Services\Invoicing\SyscohadaJournal::linesFor($invoice);
    $balance = App\Services\Invoicing\SyscohadaJournal::balance($lines);
    if (! $statement['totals']['consistent'] || $balance['desequilibrees'] !== []
        || $balance['debit'] !== $balance['credit']) {
        throw new RuntimeException('Exemple incohérent ou journal déséquilibré.');
    }
    file_put_contents($destination . '/releve-fictif.pdf', App\Services\Invoicing\SettlementPdf::render($invoice));
    file_put_contents($destination . '/journal-fictif.csv', App\Services\Invoicing\SyscohadaJournal::csv([$invoice]));
    file_put_contents($destination . '/exemple.json', json_encode([
        'schema_version' => 1, 'synthetic' => true, 'currency' => 'XOF',
        'fixture' => 'SettlementStatementTest::genererReleve',
        'number' => $statement['number'], 'issued_on' => $statement['issued_on']->toDateString(),
        'paid_on' => '2026-10-14', 'totals' => $statement['totals'],
        'lines' => $statement['lines'], 'balance' => $balance,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
} finally {
    Carbon\Carbon::setTestNow();
    (new ReflectionMethod($fixture, 'tearDown'))->invoke($fixture);
}
