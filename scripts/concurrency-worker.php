<?php

use App\Application\Payments\PaymentOutbox;
use App\Domain\Payments\CreatePayment;
use App\Domain\Payments\Money;
use App\Domain\Payments\ProviderScenario;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('PAYMENTHUB_CONCURRENCY_TEST') !== '1'
    || ! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'paymenthub_test') {
    fwrite(STDERR, "Refusing to run outside the dedicated MySQL test database.\n");
    exit(2);
}

set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
});

$mode = $argv[1] ?? '';
$outbox = app(PaymentOutbox::class);

if ($mode === 'enqueue') {
    for ($i = 1; $i <= 80; $i++) {
        $outbox->enqueue(
            new CreatePayment('concurrency-fixture', 'request-'.$i, new Money(100 + $i, 'ARS'), 'order-'.$i),
            $i % 2 === 0 ? 'atlas' : 'nova',
            ProviderScenario::Approved,
        );
    }
    echo json_encode(['submissions' => 80], JSON_THROW_ON_ERROR)."\n";
} elseif ($mode === 'drain') {
    $processed = 0;
    while ($processed < 1000 && $outbox->runOne()) {
        $processed++;
    }
    echo json_encode(['processed' => $processed], JSON_THROW_ON_ERROR)."\n";
} elseif ($mode === 'verify') {
    $payments = DB::table('payments')->where('merchant', 'concurrency-fixture');
    $ids = (clone $payments)->pluck('id');
    $jobs = DB::table('payment_outbox')->whereIn('payment_id', $ids);
    $audit = DB::table('payment_transitions')->whereIn('payment_id', $ids);
    $result = [
        'unique_payments' => (clone $payments)->count(),
        'succeeded' => (clone $payments)->where('status', 'succeeded')->where('version', 2)->count(),
        'outbox_records' => (clone $jobs)->count(),
        'completed_single_attempt' => (clone $jobs)->where('status', 'done')->where('attempts', 1)->whereNotNull('provider_reference')->count(),
        'unique_provider_references' => (clone $jobs)->distinct()->count('provider_reference'),
        'audit_records' => (clone $audit)->count(),
        'complete_audit_chains' => (clone $audit)->select('payment_id')->groupBy('payment_id')
            ->havingRaw('COUNT(*) = 3 AND SUM(CASE WHEN version = 0 AND from_status IS NULL AND to_status = ? THEN 1 ELSE 0 END) = 1 AND SUM(CASE WHEN version = 1 AND from_status = ? AND to_status = ? THEN 1 ELSE 0 END) = 1 AND SUM(CASE WHEN version = 2 AND from_status = ? AND to_status = ? THEN 1 ELSE 0 END) = 1', ['pending', 'pending', 'processing', 'processing', 'succeeded'])->get()->count(),
    ];
    echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
} else {
    fwrite(STDERR, "Unknown test mode.\n");
    exit(2);
}
