<?php

use App\Models\User;
use App\Repositories\HubManage\HubPayment\HubPaymentInterface;
use App\Repositories\Invoice\InvoiceInterface;
use App\Repositories\MerchantManage\Payment\PaymentInterface;
use App\Repositories\MerchantPanel\PaymentRequest\PaymentRequestInterface;
use App\Repositories\Parcel\ParcelInterface;
use App\Repositories\Merchant\MerchantInterface;
use App\Repositories\Wallet\WalletInterface;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

if (getenv('CONCURRENCY_TESTS_ALLOWED') !== '1'
    || getenv('DB_CONNECTION') !== 'mysql'
    || ! str_starts_with((string) getenv('DB_DATABASE'), 'beninlink_concurrency')) {
    fwrite(STDERR, 'Base MySQL jetable requise.');
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->loadEnvironmentFrom('.env.concurrency-unused');
$app->make(Kernel::class)->bootstrap();

// Aucun SMS, courriel, push ou paiement réel depuis les ouvriers de test.
Http::fake();
Mail::fake();
Bus::fake();
DB::statement('SET SESSION innodb_lock_wait_timeout = 12');
$action = json_decode(base64_decode($argv[1]), true, flags: JSON_THROW_ON_ERROR);
Auth::setUser(User::findOrFail($action['user']));
$connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
$validationRejected = false;

try {
    $accepted = match ($action['operation']) {
        'delivered' => app(ParcelInterface::class)->parcelDelivered($action['id'], new Request(['note' => 'Test concurrent fictif'])),
        'partial' => app(ParcelInterface::class)->parcelPartialDelivered($action['id'], new Request(['cash_collection' => 12000, 'note' => 'Test concurrent fictif'])),
        'return' => app(ParcelInterface::class)->returntoQourier($action['id'], new Request(['note' => 'Test concurrent fictif'])),
        'settle' => app(PaymentInterface::class)->processed(new Request(['id' => $action['id'], 'from_account' => $action['account'], 'transaction_id' => 'FAKE-RACE'])),
        'request' => app(PaymentRequestInterface::class)->store(new Request(['amount' => 60000, 'merchant_account' => $action['account'], 'description' => 'Test concurrent fictif'])),
        'update-request' => app(PaymentRequestInterface::class)->update(new Request(['id' => $action['id'], 'amount' => 60000, 'merchant_account' => $action['account'], 'description' => 'Test concurrent fictif'])),
        'otp' => app(MerchantInterface::class)->otpVerification(new Request(['mobile' => '2290197010999', 'otp' => '54321'])),
        'recharge' => app(WalletInterface::class)->approved($action['id']),
        'wallet-delete' => app(WalletInterface::class)->delete($action['id']),
        'hub-payout' => app(HubPaymentInterface::class)->processed(new Request(['id' => $action['id'], 'from_account' => $action['account'], 'transaction_id' => 'FAKE-RACE'])),
        'invoice' => app(InvoiceInterface::class)->store($action['id']),
        default => throw new LogicException('Opération inconnue.'),
    };
} catch (ValidationException $exception) {
    $accepted = false;
    $validationRejected = true;
}

echo json_encode(['accepted' => (bool) $accepted, 'validation_rejected' => $validationRejected, 'connection_id' => $connectionId], JSON_THROW_ON_ERROR);
