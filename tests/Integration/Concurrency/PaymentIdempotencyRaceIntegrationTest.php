<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use App\Features\ActivityLogs\Repositories\ActivityLogRepository;
use App\Features\ActivityLogs\Services\ActivityLogService;
use App\Features\Ledger\Repositories\JournalVoucherRepository;
use App\Features\Ledger\Services\LedgerService;
use App\Features\Loans\Domain\AmortizationType;
use App\Features\Loans\Domain\CollateralType;
use App\Features\Loans\Domain\LoanType;
use App\Features\Loans\DTOs\LoanData;
use App\Features\Loans\Repositories\LoanPaymentRepository;
use App\Features\Loans\Repositories\LoanRepository;
use App\Features\Loans\Services\AmortizationService;
use App\Features\Loans\Services\LoanService;
use App\Features\Authentication\Repositories\UserRepository;
use App\Foundation\Config;
use App\Foundation\Database;
use App\Foundation\Session;

function idempotencyRaceAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            '%s Expected %s, got %s.',
            $message,
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');
$database = new Database($config);
$pdo = $database->connection();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$userId = (int) $pdo->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetchColumn();
$memberId = (int) $pdo->query("SELECT id FROM members WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($userId <= 0 || $memberId <= 0) {
    throw new RuntimeException('An active user and member are required.');
}
$_SESSION['user_id'] = $userId;

$loanRepository = new LoanRepository($database);
$voucherRepository = new JournalVoucherRepository($database);
$ledger = new LedgerService($voucherRepository);
$activityLog = new ActivityLogService(new ActivityLogRepository($database));
$amortization = new AmortizationService();
$session = new Session();
$loanService = new LoanService(
    repository: $loanRepository,
    ledger: $ledger,
    amortization: $amortization,
    activityLog: $activityLog,
    session: $session,
    users: new UserRepository($database),
);

$loanId = null;
$paymentId = null;
$raceDirectory = null;
$workers = [];

try {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    echo "================================================\n";
    echo "ACES PAYMENT IDEMPOTENCY RACE INTEGRATION TEST\n";
    echo "================================================\n";

    $loanId = $loanService->create(new LoanData(
        memberId: $memberId,
        loanType: LoanType::PRODUCTIVITY_LOAN,
        collateral: CollateralType::POST_DATED_CHECK,
        principalAmount: 6000.00,
        interestRate: 2.00,
        amortizationType: AmortizationType::STRAIGHT_LINE,
        paymentFrequency: null,
        termsMonths: 3,
        startDate: '2026-09-20',
    ));
    $loanService->submit($loanId);
    $loanService->approve($loanId);
    $loanService->release($loanId, '2026-09-20');

    $beforeStatement = $pdo->prepare(
        'SELECT id, rem_principal, rem_interest, rem_penalty, status
         FROM loan_amortizations WHERE loan_id = :loan_id ORDER BY period ASC'
    );
    $beforeStatement->execute(['loan_id' => $loanId]);
    $beforeRows = $beforeStatement->fetchAll(PDO::FETCH_ASSOC);
    if ($beforeRows === []) {
        throw new RuntimeException('Released test loan has no amortization schedule.');
    }

    $idempotencyKey = bin2hex(random_bytes(20));
    $raceDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aces-payment-idempotency-' . bin2hex(random_bytes(8));
    if (!mkdir($raceDirectory, 0700) && !is_dir($raceDirectory)) {
        throw new RuntimeException('Could not create temporary idempotency race directory.');
    }

    $workerPath = __DIR__ . DIRECTORY_SEPARATOR . 'PaymentIdempotencyRaceWorker.php';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    try {
        foreach (['apply-a', 'apply-b'] as $operation) {
            $command = [PHP_BINARY, $workerPath, (string) $loanId, '100.00', $idempotencyKey, (string) $userId, $raceDirectory, $operation];
            $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 3));
            if (!is_resource($process)) {
                throw new RuntimeException('Could not start idempotency worker ' . $operation . '.');
            }
            fclose($pipes[0]);
            $workers[$operation] = ['process' => $process, 'pipes' => $pipes];
        }

        $deadline = microtime(true) + 15.0;
        while (!is_file($raceDirectory . DIRECTORY_SEPARATOR . 'apply-a.ready')
            || !is_file($raceDirectory . DIRECTORY_SEPARATOR . 'apply-b.ready')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Payment idempotency workers did not both reach the barrier.');
            }
            usleep(10000);
        }
        idempotencyRaceAssertSame('ready', file_get_contents($raceDirectory . DIRECTORY_SEPARATOR . 'apply-a.ready'), 'Worker A readiness.');
        idempotencyRaceAssertSame('ready', file_get_contents($raceDirectory . DIRECTORY_SEPARATOR . 'apply-b.ready'), 'Worker B readiness.');
        file_put_contents($raceDirectory . DIRECTORY_SEPARATOR . 'go', 'go');

        $results = [];
        foreach ($workers as $operation => $worker) {
            $stdout = stream_get_contents($worker['pipes'][1]);
            $stderr = stream_get_contents($worker['pipes'][2]);
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exitCode = proc_close($worker['process']);
            $resultPath = $raceDirectory . DIRECTORY_SEPARATOR . $operation . '.result';
            if (!is_file($resultPath)) {
                throw new RuntimeException(sprintf('Worker %s produced no result (exit %d). %s %s', $operation, $exitCode, $stdout, $stderr));
            }
            $results[$operation] = json_decode((string) file_get_contents($resultPath), true, 512, JSON_THROW_ON_ERROR);
        }

        $successful = array_filter($results, static fn (array $result): bool => ($result['outcome'] ?? '') === 'success');
        $rejected = array_filter($results, static fn (array $result): bool => ($result['outcome'] ?? '') === 'rejected');
        idempotencyRaceAssertSame(2, count($results), 'Both payment workers must report an outcome.');
        if (count($successful) < 1 || count($successful) > 2 || count($successful) + count($rejected) !== 2) {
            throw new RuntimeException('Expected at least one successful payment request and no worker-level errors. Results: ' . json_encode($results, JSON_PRETTY_PRINT));
        }
        foreach ($rejected as $result) {
            $message = strtolower((string) ($result['error'] ?? ''));
            if (!str_contains($message, 'idempotency')
                && !str_contains($message, 'request token')
                && !str_contains($message, 'already used')
                && !str_contains($message, 'duplicate payment request')) {
                throw new RuntimeException('The competing request failed with an uncontrolled error instead of a documented duplicate-request outcome: ' . (string) ($result['error'] ?? '(no error message)'));
            }
        }

        $paymentRows = $pdo->prepare('SELECT id, amount_paid, idempotency_key FROM loan_payments WHERE loan_id = :loan_id AND idempotency_key = :key');
        $paymentRows->execute(['loan_id' => $loanId, 'key' => $idempotencyKey]);
        $payments = $paymentRows->fetchAll(PDO::FETCH_ASSOC);
        idempotencyRaceAssertSame(1, count($payments), 'A shared idempotency key must create exactly one payment row.');
        $paymentId = (int) $payments[0]['id'];
        idempotencyRaceAssertSame('100.00', number_format((float) $payments[0]['amount_paid'], 2, '.', ''), 'Persisted payment amount.');

        foreach ($successful as $result) {
            idempotencyRaceAssertSame($paymentId, (int) ($result['payment_id'] ?? 0), 'Every successful/replayed request must return the same payment ID.');
        }

        $allocationCount = $pdo->prepare('SELECT COUNT(*) FROM loan_payment_allocations WHERE payment_id = :payment_id');
        $allocationCount->execute(['payment_id' => $paymentId]);
        $allocations = (int) $allocationCount->fetchColumn();
        if ($allocations < 1) {
            throw new RuntimeException('The single persisted payment has no allocations.');
        }
        $allAllocationCount = $pdo->prepare(
            'SELECT COUNT(*) FROM loan_payment_allocations a
             INNER JOIN loan_payments p ON p.id = a.payment_id
             WHERE p.loan_id = :loan_id AND p.idempotency_key = :key'
        );
        $allAllocationCount->execute(['loan_id' => $loanId, 'key' => $idempotencyKey]);
        idempotencyRaceAssertSame($allocations, (int) $allAllocationCount->fetchColumn(), 'Only one payment allocation set should exist.');

        $voucherCount = $pdo->prepare("SELECT COUNT(*) FROM journal_vouchers WHERE source_type = 'LoanPayment' AND source_id = :payment_id");
        $voucherCount->execute(['payment_id' => $paymentId]);
        idempotencyRaceAssertSame(1, (int) $voucherCount->fetchColumn(), 'Exactly one payment accounting voucher should exist.');

        $allocated = $pdo->prepare(
            'SELECT amortization_id, allocation_type, SUM(amount) AS amount
             FROM loan_payment_allocations WHERE payment_id = :payment_id
             GROUP BY amortization_id, allocation_type'
        );
        $allocated->execute(['payment_id' => $paymentId]);
        $allocationByRow = [];
        foreach ($allocated->fetchAll(PDO::FETCH_ASSOC) as $allocation) {
            $rowId = (int) $allocation['amortization_id'];
            $type = strtolower((string) $allocation['allocation_type']);
            $field = match ($type) {
                'principal' => 'rem_principal',
                'interest' => 'rem_interest',
                'penalty' => 'rem_penalty',
                default => throw new RuntimeException('Unknown allocation type in persisted payment: ' . $type),
            };
            $allocationByRow[$rowId][$field] = (float) ($allocationByRow[$rowId][$field] ?? 0.0) + (float) $allocation['amount'];
        }
        $afterStatement = $pdo->prepare(
            'SELECT id, rem_principal, rem_interest, rem_penalty, status
             FROM loan_amortizations WHERE loan_id = :loan_id ORDER BY period ASC'
        );
        $afterStatement->execute(['loan_id' => $loanId]);
        $afterRows = $afterStatement->fetchAll(PDO::FETCH_ASSOC);
        idempotencyRaceAssertSame(count($beforeRows), count($afterRows), 'Amortization row count must remain unchanged.');
        foreach ($beforeRows as $index => $before) {
            $after = $afterRows[$index];
            idempotencyRaceAssertSame((int) $before['id'], (int) $after['id'], 'Amortization row identity.');
            foreach (['rem_principal', 'rem_interest', 'rem_penalty'] as $field) {
                $expected = max(0.0, (float) $before[$field] - (float) ($allocationByRow[(int) $before['id']][$field] ?? 0.0));
                idempotencyRaceAssertSame(number_format($expected, 2, '.', ''), number_format((float) $after[$field], 2, '.', ''), 'Amortization balance must reflect exactly one payment for row ' . $before['id'] . ' field ' . $field . '.');
            }
        }

        echo 'Concurrent same-key submissions    → ' . count($successful) . ' success, ' . count($rejected) . " controlled duplicate response(s) ✓\n";
        echo "Payment, allocations, voucher       → one set only ✓\n";
        echo "Amortization reflects one payment   → verified ✓\n";
    } finally {
        foreach ($workers as $worker) {
            if (is_resource($worker['process'])) {
                foreach ([1, 2] as $i) {
                    if (isset($worker['pipes'][$i]) && is_resource($worker['pipes'][$i])) {
                        fclose($worker['pipes'][$i]);
                    }
                }
                @proc_terminate($worker['process']);
                @proc_close($worker['process']);
            }
        }
        if ($raceDirectory !== null && is_dir($raceDirectory)) {
            foreach (glob($raceDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($raceDirectory);
        }
    }

    echo "ACES PAYMENT IDEMPOTENCY RACE INTEGRATION TEST: PASS\n";
} finally {
    if ($paymentId !== null) {
        $voucherRows = $pdo->prepare("SELECT id FROM journal_vouchers WHERE source_type = 'LoanPayment' AND source_id = :payment_id");
        $voucherRows->execute(['payment_id' => $paymentId]);
        foreach ($voucherRows->fetchAll(PDO::FETCH_COLUMN) as $voucherIdToDelete) {
            $deleteVoucher = $pdo->prepare('DELETE FROM journal_vouchers WHERE id = :id');
            $deleteVoucher->execute(['id' => (int) $voucherIdToDelete]);
        }
        $deleteAllocations = $pdo->prepare('DELETE FROM loan_payment_allocations WHERE payment_id = :payment_id');
        $deleteAllocations->execute(['payment_id' => $paymentId]);
        $deletePayment = $pdo->prepare('DELETE FROM loan_payments WHERE id = :payment_id');
        $deletePayment->execute(['payment_id' => $paymentId]);
    }
    if ($loanId !== null) {
        $deleteLogs = $pdo->prepare("DELETE FROM activity_logs WHERE subject_type = 'Loan' AND subject_id = :loan_id");
        $deleteLogs->execute(['loan_id' => $loanId]);
        $deleteAmortizations = $pdo->prepare('DELETE FROM loan_amortizations WHERE loan_id = :loan_id');
        $deleteAmortizations->execute(['loan_id' => $loanId]);
        $deleteLoan = $pdo->prepare('DELETE FROM loans WHERE id = :loan_id');
        $deleteLoan->execute(['loan_id' => $loanId]);
    }
}
