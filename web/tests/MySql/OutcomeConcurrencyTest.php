<?php

namespace Tests\MySql;

use App\Enums\ApprovalStatus;
use App\Enums\ParcelStatus;
use App\Enums\Status;
use App\Enums\Wallet\WalletPaymentMethod;
use App\Enums\Wallet\WalletStatus;
use App\Enums\Wallet\WalletType;
use App\Models\Backend\BankTransaction;
use App\Models\Backend\CourierStatement;
use App\Models\Backend\DeliveryMan;
use App\Models\Backend\DeliverymanStatement;
use App\Models\Backend\Hub;
use App\Models\Backend\HubPayment;
use App\Models\Backend\InvoiceParcel;
use App\Models\Backend\Merchant;
use App\Models\Backend\MerchantStatement;
use App\Models\Backend\Merchantpanel\Invoice;
use App\Models\Backend\Parcel;
use App\Models\Backend\ParcelEvent;
use App\Models\Backend\Payment;
use App\Models\Backend\VatStatement;
use App\Models\Backend\Wallet;
use App\Models\MerchantPayment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAccountingFixtures;
use Tests\Concerns\SeedsTenant;
use Tests\TestCase;

/**
 * Deux processus PHP, deux connexions InnoDB, et une attente observée en base.
 * Suite séparée : SQLite ne prouve ni le verrou ni la relecture après attente.
 */
class OutcomeConcurrencyTest extends TestCase
{
    use BuildsAccountingFixtures;
    use SeedsTenant;

    public function createApplication(): Application
    {
        if (getenv('CONCURRENCY_TESTS_ALLOWED') !== '1'
            || getenv('DB_CONNECTION') !== 'mysql'
            || ! str_starts_with((string) getenv('DB_DATABASE'), 'beninlink_concurrency')) {
            throw new \LogicException('Cette suite détruit seulement une base MySQL jetable beninlink_concurrency*, avec CONCURRENCY_TESTS_ALLOWED=1.');
        }

        $app = require __DIR__.'/../../bootstrap/app.php';
        // Tous les paramètres viennent de la base jetable : aucun .env serveur.
        $app->loadEnvironmentFrom('.env.concurrency-unused');
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Recréation de la base jetable entre cas. Pas de rollback des anciennes
        // migrations du socle : certaines down() MySQL ont des index encore
        // utilisés par une clé étrangère, sans lien avec les courses testées.
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->seedTenant();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 12');
        if (str_contains(DB::selectOne('SELECT VERSION() AS version')->version, 'MariaDB')) {
            $this->assertSame('OFF', DB::selectOne("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")->Value,
                'Le service MariaDB doit reproduire les lectures courantes MySQL (configure-mariadb.php).');
        }
    }

    public function test_two_deliveries_credit_and_write_once_after_the_lock(): void
    {
        [$merchant, $driver, $parcel] = $this->deliveryFixture();
        $results = $this->race('parcels', $parcel->id, [
            $this->action('delivered', $driver->user_id, $parcel->id),
            $this->action('delivered', $driver->user_id, $parcel->id),
        ]);

        $this->assertOneAccepted($results);
        $this->assertSame(ParcelStatus::DELIVERED, (int) $parcel->fresh()->status);
        $this->assertSame(self::PAYABLE, (float) $merchant->fresh()->current_balance);
        $this->assertSame(self::COURSE - self::CASH, (float) $driver->fresh()->current_balance);
        $this->assertDeliveryEntries($parcel);
    }

    public function test_two_partial_deliveries_do_not_recalculate_and_credit_twice(): void
    {
        [$merchant, $driver, $parcel] = $this->deliveryFixture();
        $results = $this->race('parcels', $parcel->id, [
            $this->action('partial', $driver->user_id, $parcel->id),
            $this->action('partial', $driver->user_id, $parcel->id),
        ]);

        $this->assertOneAccepted($results);
        $this->assertSame(ParcelStatus::PARTIAL_DELIVERED, (int) $parcel->fresh()->status);
        $this->assertSame(10678.0, (float) $merchant->fresh()->current_balance);
        $this->assertSame(self::COURSE - 12000, (float) $driver->fresh()->current_balance);
        $this->assertSame(self::CASH, (float) $parcel->fresh()->old_cash_collection);
        $this->assertDeliveryEntries($parcel);
    }

    public function test_distinct_parcels_add_both_credits_to_the_shared_balances(): void
    {
        [$merchant, $driver, $first] = $this->deliveryFixture();
        $second = $this->colisConfie($merchant, $driver, 'BL-SECOND');
        $results = $this->race('merchants', $merchant->id, [
            $this->action('delivered', $driver->user_id, $first->id),
            $this->action('delivered', $driver->user_id, $second->id),
        ]);

        $this->assertSame(2, count(array_filter($results, fn ($result) => $result['accepted'])));
        $this->assertSame(2, count(array_unique(array_column($results, 'connection_id'))));
        $this->assertSame(2 * self::PAYABLE, (float) $merchant->fresh()->current_balance);
        $this->assertSame(2 * (self::COURSE - self::CASH), (float) $driver->fresh()->current_balance);
        $this->assertDeliveryEntries($first);
        $this->assertDeliveryEntries($second);
    }

    public function test_return_and_delivery_cannot_both_conclude_the_same_course(): void
    {
        [$merchant, $driver, $parcel] = $this->deliveryFixture();
        $results = $this->race('parcels', $parcel->id, [
            $this->action('delivered', $driver->user_id, $parcel->id),
            $this->action('return', $driver->user_id, $parcel->id),
        ]);

        $this->assertOneAccepted($results);
        $delivered = (int) $parcel->fresh()->status === ParcelStatus::DELIVERED;
        $this->assertContains((int) $parcel->fresh()->status, [ParcelStatus::DELIVERED, ParcelStatus::RETURN_TO_COURIER]);
        $this->assertSame($delivered ? self::PAYABLE : 0.0, (float) $merchant->fresh()->current_balance);
        $this->assertSame($delivered ? self::COURSE - self::CASH : 0.0, (float) $driver->fresh()->current_balance);
        $this->assertSame(1, ParcelEvent::where('parcel_id', $parcel->id)
            ->whereIn('parcel_status', [ParcelStatus::DELIVERED, ParcelStatus::RETURN_TO_COURIER])->count());
        $this->assertSame($delivered ? 3 : 0, MerchantStatement::where('parcel_id', $parcel->id)->count());
    }

    public function test_two_settlements_of_one_withdrawal_pay_once(): void
    {
        $merchant = Merchant::firstOrFail();
        $merchant->forceFill(['current_balance' => 50000])->save();
        $account = $this->compteDuTransporteur($merchant->company_id, 500000);
        $payment = Payment::forceCreate([
            'company_id' => $merchant->company_id, 'merchant_id' => $merchant->id,
            'amount' => 30000, 'status' => ApprovalStatus::PENDING,
        ]);
        $worker = $this->action('settle', $merchant->user_id, $payment->id, ['account' => $account->id]);

        $this->assertOneAccepted($this->race('merchants', $merchant->id, [$worker, $worker]));
        $this->assertSame(20000.0, (float) $merchant->fresh()->current_balance);
        $this->assertSame(470000.0, (float) $account->fresh()->balance);
        $this->assertSame(ApprovalStatus::PROCESSED, (int) $payment->fresh()->status);
        $this->assertSame(1, MerchantStatement::where('merchant_id', $merchant->id)->count());
        $this->assertSame(1, BankTransaction::where('account_id', $account->id)->count());
    }

    public function test_simultaneous_requests_cannot_reserve_more_than_the_balance(): void
    {
        $merchant = Merchant::firstOrFail();
        $merchant->forceFill(['current_balance' => 100000])->save();
        $account = MerchantPayment::forceCreate([
            'merchant_id' => $merchant->id, 'payment_method' => 1,
            'bank_name' => 'Compte fictif', 'holder_name' => 'PME fictive',
            'account_no' => 'FAKE-CONCURRENCY', 'status' => Status::ACTIVE,
        ]);
        $worker = $this->action('request', $merchant->user_id, $merchant->id, ['account' => $account->id]);
        $results = $this->race('merchants', $merchant->id, [$worker, $worker]);

        $this->assertOneAccepted($results);
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['validation_rejected'])));
        $reserved = (float) Payment::where('merchant_id', $merchant->id)->where('status', ApprovalStatus::PENDING)->sum('amount');
        $this->assertSame(60000.0, $reserved);
        $this->assertLessThanOrEqual(100000, $reserved);
        $this->assertSame(100000.0, (float) $merchant->fresh()->current_balance);
        $this->assertSame(0, MerchantStatement::count());
    }

    public function test_two_confirmations_consume_the_same_signup_code_once(): void
    {
        $user = Merchant::firstOrFail()->user;
        $user->forceFill([
            'mobile' => '2290197010999', 'status' => Status::ACTIVE,
            'verification_status' => Status::INACTIVE, 'otp' => '54321',
            'otp_expires_at' => now()->addMinutes(5),
        ])->save();
        $worker = $this->action('otp', $user->id, $user->id);

        $this->assertOneAccepted($this->race('users', $user->id, [$worker, $worker]));
        $this->assertSame(Status::ACTIVE, (int) $user->fresh()->verification_status);
        $this->assertNull($user->fresh()->otp);
        $this->assertNull($user->fresh()->otp_expires_at);
    }

    public function test_concurrent_changes_to_pending_requests_keep_the_combined_limit(): void
    {
        $merchant = Merchant::firstOrFail();
        $merchant->forceFill(['current_balance' => 100000])->save();
        $account = MerchantPayment::forceCreate([
            'merchant_id' => $merchant->id, 'payment_method' => 1,
            'bank_name' => 'Compte fictif', 'holder_name' => 'PME fictive',
            'account_no' => 'FAKE-UPDATES', 'status' => Status::ACTIVE,
        ]);
        $payments = [];
        for ($index = 0; $index < 2; $index++) {
            $payments[] = Payment::forceCreate([
                'company_id' => $merchant->company_id, 'merchant_id' => $merchant->id,
                'merchant_account' => $account->id, 'amount' => 40000,
                'status' => ApprovalStatus::PENDING,
            ]);
        }
        $results = $this->race('merchants', $merchant->id, [
            $this->action('update-request', $merchant->user_id, $payments[0]->id, ['account' => $account->id]),
            $this->action('update-request', $merchant->user_id, $payments[1]->id, ['account' => $account->id]),
        ]);

        $this->assertOneAccepted($results);
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['validation_rejected'])));
        $this->assertEqualsCanonicalizing([40000.0, 60000.0], array_map(fn ($payment) => (float) $payment->fresh()->amount, $payments));
        $this->assertSame(100000.0, (float) Payment::where('merchant_id', $merchant->id)->where('status', ApprovalStatus::PENDING)->sum('amount'));
        $this->assertSame(100000.0, (float) $merchant->fresh()->current_balance);
    }

    /** Revue 2026-12-25 : le solde prépayé était relu sans verrou, une recharge effaçait l'autre. */
    public function test_two_recharges_of_one_merchant_add_up(): void
    {
        [$merchant, $user] = $this->walletMerchant();
        $rows = [$this->walletRow($merchant, WalletStatus::PENDING), $this->walletRow($merchant, WalletStatus::PENDING)];

        $results = $this->race('merchants', $merchant->id, array_map(
            fn ($row) => $this->action('recharge', $user, $row->id), $rows));

        $this->assertSame(2, count(array_filter($results, fn ($result) => $result['accepted'])));
        $this->assertSame(12000.0, (float) $merchant->fresh()->wallet_balance);
    }

    public function test_two_deletions_of_one_recharge_take_it_back_once(): void
    {
        [$merchant, $user] = $this->walletMerchant();
        $worker = $this->action('wallet-delete', $user, $this->walletRow($merchant, WalletStatus::APPROVED)->id);

        $this->assertOneAccepted($this->race('wallets', $worker['id'], [$worker, $worker]));
        $this->assertSame(9000.0, (float) $merchant->fresh()->wallet_balance);
    }

    public function test_two_payouts_of_one_hub_payment_pay_once(): void
    {
        $merchant = Merchant::firstOrFail();
        $account = $this->compteDuTransporteur($merchant->company_id, 500000);
        $payment = HubPayment::forceCreate([
            'company_id' => $merchant->company_id, 'hub_id' => Hub::firstOrFail()->id,
            'amount' => 30000, 'status' => ApprovalStatus::PENDING,
        ]);
        $worker = $this->action('hub-payout', $merchant->user_id, $payment->id, ['account' => $account->id]);

        $this->assertOneAccepted($this->race('hub_payments', $payment->id, [$worker, $worker]));
        $this->assertSame(470000.0, (float) $account->fresh()->balance);
        $this->assertSame(1, BankTransaction::where('account_id', $account->id)->count());
    }

    /** La tâche de minuit et le bouton « Générer » au même instant. */
    public function test_two_generations_issue_one_statement_for_the_same_parcels(): void
    {
        [$merchant, , $parcel] = $this->deliveryFixture();
        $parcel->forceFill(['status' => ParcelStatus::DELIVERED])->save();
        $worker = $this->action('invoice', $merchant->user_id, $merchant->id);

        $this->race('merchants', $merchant->id, [$worker, $worker]);

        $this->assertSame(1, Invoice::where('merchant_id', $merchant->id)->count());
        $this->assertSame(1, InvoiceParcel::where('parcel_id', $parcel->id)->count());
    }

    private function walletMerchant(): array
    {
        $merchant = Merchant::firstOrFail();
        $merchant->forceFill(['wallet_balance' => 10000])->save();

        return [$merchant, $merchant->user_id];
    }

    private function walletRow(Merchant $merchant, int $status): Wallet
    {
        return Wallet::forceCreate([
            'company_id' => $merchant->company_id, 'user_id' => $merchant->user_id, 'merchant_id' => $merchant->id,
            'source' => Wallet::SOURCE_RECHARGE, 'amount' => 1000, 'type' => WalletType::INCOME,
            'payment_method' => WalletPaymentMethod::OFFLINE, 'status' => $status,
        ]);
    }

    private function deliveryFixture(): array
    {
        $merchant = Merchant::firstOrFail();
        $merchant->forceFill(['current_balance' => 0])->save();
        $this->actingAs($merchant->user);
        $driver = $this->livreur();

        return [$merchant, $driver, $this->colisConfie($merchant, $driver)];
    }

    private function action(string $operation, int $user, int $id, array $extra = []): array
    {
        return array_merge(['operation' => $operation, 'user' => $user, 'id' => $id], $extra);
    }

    private function assertOneAccepted(array $results): void
    {
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['accepted'])));
        $this->assertSame(2, count(array_unique(array_column($results, 'connection_id'))), 'Deux connexions MySQL distinctes.');
    }

    private function assertDeliveryEntries(Parcel $parcel): void
    {
        $this->assertSame(3, MerchantStatement::where('parcel_id', $parcel->id)->count());
        $this->assertSame(2, DeliverymanStatement::where('parcel_id', $parcel->id)->count());
        $this->assertSame(2, CourierStatement::where('parcel_id', $parcel->id)->count());
        $this->assertSame(1, VatStatement::where('parcel_id', $parcel->id)->count());
        $this->assertSame(2, ParcelEvent::where('parcel_id', $parcel->id)->count(), 'Affectation puis une seule issue.');
    }

    private function race(string $table, int $id, array $actions): array
    {
        $processes = [];
        $results = [];
        DB::beginTransaction();
        try {
            DB::table($table)->where('id', $id)->lockForUpdate()->first();
            foreach ($actions as $action) {
                $pipes = [];
                $process = proc_open([
                    PHP_BINARY, __DIR__.'/race-worker.php', base64_encode(json_encode($action, JSON_THROW_ON_ERROR)),
                ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($process);
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $processes[] = [$process, $pipes];
            }

            $deadline = microtime(true) + 8;
            $mysql = config('database.connections.mysql');
            $monitor = new \PDO('mysql:host='.$mysql['host'].';port='.$mysql['port'].';dbname='.$mysql['database'], $mysql['username'], $mysql['password']);
            do {
                foreach ($processes as [$process, $pipes]) {
                    if (! proc_get_status($process)['running']) {
                        $this->fail('Un ouvrier a quitté avant le verrou : '.stream_get_contents($pipes[2]).' '.stream_get_contents($pipes[1]));
                    }
                }
                // MariaDB peut garder un instantané vide de INNODB_LOCK_WAITS.
                // Le moniteur InnoDB indique les attentes effectives à chaque appel.
                $status = $monitor->query('SHOW ENGINE INNODB STATUS')->fetch(\PDO::FETCH_ASSOC)['Status'];
                $waiters = [];
                $transactions = explode('LIST OF TRANSACTIONS FOR EACH SESSION:', $status)[1] ?? '';
                foreach (preg_split('/(?=---TRANSACTION)/', $transactions) as $transaction) {
                    if (str_contains($transaction, 'LOCK WAIT')
                        && str_contains($transaction, 'of table `'.$mysql['database'].'`.`'.$table.'`')
                        && preg_match('/(?:MariaDB|MySQL) thread id (\d+),/', $transaction, $match)) {
                        $waiters[] = (int) $match[1];
                    }
                }
                if (count($waiters) >= 2) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);
            $this->assertGreaterThanOrEqual(2, count($waiters), 'Les deux requêtes doivent attendre réellement le verrou InnoDB de '.$table.'.');
            DB::commit();

            foreach ($processes as [$process, $pipes]) {
                stream_set_blocking($pipes[1], true);
                stream_set_blocking($pipes[2], true);
                $output = stream_get_contents($pipes[1]);
                $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $this->assertSame(0, proc_close($process), $error.' '.$output);
                $results[] = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
            }
            $processes = [];
            $this->assertEqualsCanonicalizing($waiters, array_column($results, 'connection_id'), 'Les connexions dont l’attente a été observée sont celles des deux ouvriers.');

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as [$process, $pipes]) {
                proc_terminate($process);
                foreach ([1, 2] as $pipe) {
                    if (is_resource($pipes[$pipe])) {
                        fclose($pipes[$pipe]);
                    }
                }
                proc_close($process);
            }
        }
    }
}
