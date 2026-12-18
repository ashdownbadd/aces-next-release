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
use App\Features\Loans\Services\PaymentService;
use App\Features\Authentication\Repositories\UserRepository;
use App\Foundation\Config;
use App\Foundation\Database;
use App\Foundation\Session;

function paymentRaceAssertSame(mixed $expected, mixed $actual, string $message): void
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
$paymentService = new PaymentService(
    repository: new LoanPaymentRepository($database),
    ledger: $ledger,
    journalVoucherRepository: $voucherRepository,
    loanRepository: $loanRepository,
    amortization: $amortization,
    activityLog: $activityLog,
    session: $session,
    database: $database,
);

$loanId = null;
$paymentId = null;
$raceDirectory = null;
$workers = [];

try {
    echo "================================================\n";
    echo "ACES PAYMENT CONCURRENCY INTEGRATION TEST\n";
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

    $scheduleStatement = $pdo->prepare(
        'SELECT id, rem_principal, rem_interest, rem_penalty, status
         FROM loan_amortizations WHERE loan_id = :loan_id ORDER BY period ASC'
    );
    $scheduleStatement->execute(['loan_id' => $loanId]);
    $beforePaymentRows = $scheduleStatement->fetchAll(PDO::FETCH_ASSOC);
    if ($beforePaymentRows === []) {
        throw new RuntimeException('Released test loan has no amortization schedule.');
    }

    $paymentResult = $paymentService->apply(
        $loanId,
        100.00,
        'Payment reversal race fixture',
        bin2hex(random_bytes(20)),
    );
    $paymentId = (int) $paymentResult['payment_id'];

    // Payment creation starts its journal voucher in Pending. The reversal
    // workflow correctly permits reversal only after the original voucher is
    // Posted, so prepare the fixture before releasing concurrent workers.
    $paymentVoucher = $voucherRepository->findBySource('LoanPayment', $paymentId);
    if ($paymentVoucher === null) {
        throw new RuntimeException('Payment journal voucher was not created.');
    }

    $paymentVoucherId = (int) $paymentVoucher['id'];
    $ledger->approve(
        $paymentVoucherId,
        $userId,
        date('Y-m-d H:i:s'),
    );
    $ledger->post(
        $paymentVoucherId,
        $userId,
        date('Y-m-d H:i:s'),
    );

    $raceDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aces-payment-reversal-' . bin2hex(random_bytes(8));
    if (!mkdir($raceDirectory, 0700) && !is_dir($raceDirectory)) {
        throw new RuntimeException('Could not create temporary payment race directory.');
    }

    // Release the parent session lock so both independent CLI workers can start.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $workerPath = __DIR__ . DIRECTORY_SEPARATOR . 'PaymentReversalRaceWorker.php';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    try {
        foreach (['reverse-a', 'reverse-b'] as $operation) {
            $command = [PHP_BINARY, $workerPath, (string) $paymentId, (string) $userId, $raceDirectory, $operation];
            $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 3));
            if (!is_resource($process)) {
                throw new RuntimeException('Could not start payment reversal worker ' . $operation . '.');
            }
            fclose($pipes[0]);
            $workers[$operation] = ['process' => $process, 'pipes' => $pipes];
        }

        $deadline = microtime(true) + 15.0;
        while (!is_file($raceDirectory . DIRECTORY_SEPARATOR . 'reverse-a.ready')
            || !is_file($raceDirectory . DIRECTORY_SEPARATOR . 'reverse-b.ready')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Payment reversal workers did not both reach the barrier.');
            }
            usleep(10000);
        }
        paymentRaceAssertSame('ready', file_get_contents($raceDirectory . DIRECTORY_SEPARATOR . 'reverse-a.ready'), 'Worker A readiness.');
        paymentRaceAssertSame('ready', file_get_contents($raceDirectory . DIRECTORY_SEPARATOR . 'reverse-b.ready'), 'Worker B readiness.');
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

        $successes = array_filter($results, static fn (array $r): bool => ($r['outcome'] ?? '') === 'success');
        $rejected = array_filter($results, static fn (array $r): bool => ($r['outcome'] ?? '') === 'rejected');
        paymentRaceAssertSame(1, count($successes), 'Exactly one concurrent reversal should succeed.');
        paymentRaceAssertSame(1, count($rejected), 'Exactly one competing reversal should be rejected.');

        $paymentStatement = $pdo->prepare('SELECT reversed_at, reversed_by, reversal_reason FROM loan_payments WHERE id = :id');
        $paymentStatement->execute(['id' => $paymentId]);
        $payment = $paymentStatement->fetch(PDO::FETCH_ASSOC);
        if ($payment === false) {
            throw new RuntimeException('Reversed test payment disappeared.');
        }
        if ($payment['reversed_at'] === null || (int) $payment['reversed_by'] <= 0 || trim((string) $payment['reversal_reason']) === '') {
            throw new RuntimeException('Winning reversal metadata was not persisted.');
        }

        $scheduleStatement->execute(['loan_id' => $loanId]);
        $afterRows = $scheduleStatement->fetchAll(PDO::FETCH_ASSOC);
        $normalize = static function (array $rows): array {
            $normalized = [];
            foreach ($rows as $row) {
                $normalized[(int) $row['id']] = [
                    'rem_principal' => number_format((float) $row['rem_principal'], 2, '.', ''),
                    'rem_interest' => number_format((float) $row['rem_interest'], 2, '.', ''),
                    'rem_penalty' => number_format((float) $row['rem_penalty'], 2, '.', ''),
                    'status' => (string) $row['status'],
                ];
            }
            return $normalized;
        };
        paymentRaceAssertSame($normalize($beforePaymentRows), $normalize($afterRows), 'Reversal must restore amortization exactly once.');

        $voucherCount = $pdo->prepare("SELECT COUNT(*) FROM journal_vouchers WHERE source_type = 'LoanPaymentReversal' AND source_id = :payment_id");
        $voucherCount->execute(['payment_id' => $paymentId]);
        paymentRaceAssertSame(1, (int) $voucherCount->fetchColumn(), 'Exactly one reversal voucher should be created.');

        $logCount = $pdo->prepare("SELECT COUNT(*) FROM activity_logs WHERE subject_type = 'Loan' AND subject_id = :loan_id AND action = 'LOAN_PAYMENT_REVERSED'");
        $logCount->execute(['loan_id' => $loanId]);
        paymentRaceAssertSame(1, (int) $logCount->fetchColumn(), 'Exactly one payment-reversed activity log should be created.');

        echo "Concurrent payment reversal         → one winner, one rejected ✓\n";
        echo "Amortization restored exactly once  → verified ✓\n";
        echo "Reversal voucher and activity log   → one each ✓\n";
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

    echo "ACES PAYMENT CONCURRENCY INTEGRATION TEST: PASS\n";
} finally {
    if ($paymentId !== null) {
        $voucherRows = $pdo->prepare("SELECT id, source_type FROM journal_vouchers WHERE source_type IN ('LoanPayment', 'LoanPaymentReversal') AND source_id = :payment_id ORDER BY CASE WHEN source_type = 'LoanPaymentReversal' THEN 0 ELSE 1 END");
        $voucherRows->execute(['payment_id' => $paymentId]);
        foreach ($voucherRows->fetchAll(PDO::FETCH_ASSOC) as $voucherRow) {
            $deleteVoucher = $pdo->prepare('DELETE FROM journal_vouchers WHERE id = :id');
            $deleteVoucher->execute(['id' => (int) $voucherRow['id']]);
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
    // The session was already closed before workers were started to release
    // PHP's session lock. Do not reopen it during cleanup after output began.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}
