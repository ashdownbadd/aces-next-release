<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use App\Features\ActivityLogs\Repositories\ActivityLogRepository;
use App\Features\ActivityLogs\Services\ActivityLogService;
use App\Features\Ledger\Repositories\JournalVoucherRepository;
use App\Features\Ledger\Services\LedgerService;
use App\Features\Loans\Repositories\LoanRepository;
use App\Features\Loans\Services\AmortizationService;
use App\Features\Loans\Services\LoanService;
use App\Features\Authentication\Repositories\UserRepository;
use App\Foundation\Config;
use App\Foundation\Database;
use App\Foundation\Session;

if ($argc !== 5) {
    fwrite(STDERR, "Invalid worker arguments.\n");
    exit(2);
}

[, $operation, $loanIdArg, $userIdArg, $directory] = $argv;
$loanId = (int) $loanIdArg;
$userId = (int) $userIdArg;

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');
$database = new Database($config);
$pdo = $database->connection();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = $userId;
session_write_close();

$repository = new LoanRepository($database);
$loan = $repository->find($loanId);
if ($loan === null || ($loan['application_status'] ?? null) !== 'Under Review') {
    file_put_contents($directory . DIRECTORY_SEPARATOR . $operation . '.ready', 'invalid-state');
    file_put_contents($directory . DIRECTORY_SEPARATOR . $operation . '.result', json_encode([
        'outcome' => 'error',
        'error' => 'Loan was not Under Review when worker initialized.',
    ], JSON_THROW_ON_ERROR));
    exit(1);
}

// Signal that this independent process has observed Under Review, then wait
// until the parent releases both decision workers together.
file_put_contents($directory . DIRECTORY_SEPARATOR . $operation . '.ready', 'ready');
$deadline = microtime(true) + 15.0;
while (! is_file($directory . DIRECTORY_SEPARATOR . 'go')) {
    if (microtime(true) >= $deadline) {
        file_put_contents($directory . DIRECTORY_SEPARATOR . $operation . '.result', json_encode([
            'outcome' => 'error',
            'error' => 'Timed out waiting for race barrier.',
        ], JSON_THROW_ON_ERROR));
        exit(1);
    }
    usleep(10000);
}

$service = new LoanService(
    repository: $repository,
    ledger: new LedgerService(new JournalVoucherRepository($database)),
    amortization: new AmortizationService(),
    activityLog: new ActivityLogService(new ActivityLogRepository($database)),
    session: new Session(),
    users: new UserRepository($database),
);

try {
    if ($operation === 'approve') {
        $service->approve($loanId);
    } elseif ($operation === 'reject') {
        $service->reject($loanId, 'Concurrent decision race test');
    } else {
        throw new RuntimeException('Unknown decision operation.');
    }

    $result = ['outcome' => 'success', 'operation' => $operation];
} catch (Throwable $exception) {
    $result = [
        'outcome' => 'rejected',
        'operation' => $operation,
        'error' => $exception->getMessage(),
    ];
}

file_put_contents(
    $directory . DIRECTORY_SEPARATOR . $operation . '.result',
    json_encode($result, JSON_THROW_ON_ERROR),
);
