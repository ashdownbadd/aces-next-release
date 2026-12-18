<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use App\Features\ActivityLogs\Repositories\ActivityLogRepository;
use App\Features\ActivityLogs\Services\ActivityLogService;
use App\Features\Ledger\Repositories\JournalVoucherRepository;
use App\Features\Ledger\Services\LedgerService;
use App\Features\Loans\Repositories\LoanPaymentRepository;
use App\Features\Loans\Repositories\LoanRepository;
use App\Features\Loans\Services\AmortizationService;
use App\Features\Loans\Services\PaymentService;
use App\Foundation\Config;
use App\Foundation\Database;
use App\Foundation\Session;

if ($argc !== 7) {
    fwrite(STDERR, "Invalid worker arguments.\n");
    exit(2);
}

[, $loanIdArg, $amountArg, $idempotencyKey, $userIdArg, $directory, $operation] = $argv;
$loanId = (int) $loanIdArg;
$amount = (float) $amountArg;
$userId = (int) $userIdArg;

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');
$database = new Database($config);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = $userId;
session_write_close();

file_put_contents($directory . DIRECTORY_SEPARATOR . $operation . '.ready', 'ready');
$deadline = microtime(true) + 15.0;
while (!is_file($directory . DIRECTORY_SEPARATOR . 'go')) {
    if (microtime(true) >= $deadline) {
        file_put_contents($directory . DIRECTORY_SEPARATOR . $operation . '.result', json_encode([
            'outcome' => 'error',
            'error' => 'Timed out waiting for idempotency race barrier.',
        ], JSON_THROW_ON_ERROR));
        exit(1);
    }
    usleep(10000);
}

$repository = new LoanPaymentRepository($database);
$voucherRepository = new JournalVoucherRepository($database);
$service = new PaymentService(
    repository: $repository,
    ledger: new LedgerService($voucherRepository),
    journalVoucherRepository: $voucherRepository,
    loanRepository: new LoanRepository($database),
    amortization: new AmortizationService(),
    activityLog: new ActivityLogService(new ActivityLogRepository($database)),
    session: new Session(),
    database: $database,
);

try {
    $result = $service->apply(
        loanId: $loanId,
        amountPaid: $amount,
        remarks: 'Concurrent same-idempotency-key integration test',
        idempotencyKey: $idempotencyKey,
    );
    $payload = [
        'outcome' => 'success',
        'operation' => $operation,
        'payment_id' => (int) $result['payment_id'],
        'amount_paid' => (float) $result['amount_paid'],
    ];
} catch (Throwable $exception) {
    $payload = [
        'outcome' => 'rejected',
        'operation' => $operation,
        'error' => $exception->getMessage(),
    ];
}

file_put_contents(
    $directory . DIRECTORY_SEPARATOR . $operation . '.result',
    json_encode($payload, JSON_THROW_ON_ERROR),
);
