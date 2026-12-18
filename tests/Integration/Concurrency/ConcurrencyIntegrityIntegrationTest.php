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
use App\Features\Loans\Domain\LoanApplicationStatus;
use App\Features\Loans\DTOs\LoanData;
use App\Features\Loans\Repositories\LoanRepository;
use App\Features\Loans\Services\AmortizationService;
use App\Features\Loans\Services\LoanService;
use App\Foundation\Config;
use App\Foundation\Database;
use App\Foundation\Session;
use App\Features\Authentication\Repositories\UserRepository;

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new \RuntimeException(sprintf(
            '%s Expected %s, got %s.',
            $message,
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

function assertThrows(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (\Throwable) {
        return;
    }

    throw new \RuntimeException($message);
}

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');
$database = new Database($config);
$pdo = $database->connection();

// Initialize the session before any output so Session can safely configure it.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = (int) $pdo->query(
    'SELECT id FROM users WHERE is_active = 1 ORDER BY id ASC LIMIT 1'
)->fetchColumn();
$memberId = (int) $pdo->query(
    "SELECT id FROM members WHERE status = 'Active' ORDER BY id ASC LIMIT 1"
)->fetchColumn();

if ($userId <= 0 || $memberId <= 0) {
    throw new \RuntimeException('An active user and member are required.');
}

$_SESSION['user_id'] = $userId;

$loanRepository = new LoanRepository($database);
$ledgerRepository = new JournalVoucherRepository($database);
$ledgerService = new LedgerService($ledgerRepository);

$loanService = new LoanService(
    repository: $loanRepository,
    ledger: $ledgerService,
    amortization: new AmortizationService(),
    activityLog: new ActivityLogService(new ActivityLogRepository($database)),
    session: new Session(),
    users: new UserRepository($database),
);

$loanId = null;
$raceLoanId = null;
$lockPdo = null;

try {
    echo "================================================\n";
    echo "ACES CONCURRENCY INTEGRITY INTEGRATION TEST\n";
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

    $before = $loanService->find($loanId);
    if ($before === null) {
        throw new \RuntimeException('Temporary loan could not be loaded.');
    }

    // Simulate a stale competing rejection request after approval has already
    // won. The expected-status guard must reject the update and preserve the
    // winning approval metadata; a rejected request must not emit a rejection log.
    assertThrows(
        static function () use ($loanRepository, $loanId, $userId): void {
            $loanRepository->updateApplicationStatus(
                $loanId,
                LoanApplicationStatus::REJECTED,
                LoanApplicationStatus::UNDER_REVIEW,
                $userId,
                date('Y-m-d H:i:s'),
                'Stale competing rejection attempt',
            );
        },
        'A stale rejection expecting Under Review must not overwrite an approved loan.',
    );

    $afterStaleRejection = $loanService->find($loanId);
    if ($afterStaleRejection === null) {
        throw new \RuntimeException('Temporary loan disappeared after stale transition test.');
    }

    assertSameValue(
        LoanApplicationStatus::APPROVED,
        $afterStaleRejection['application_status'],
        'Application status after stale rejection.',
    );
    assertSameValue($before['approved_at'], $afterStaleRejection['approved_at'], 'Approval timestamp after stale rejection.');
    assertSameValue($before['approved_by'], $afterStaleRejection['approved_by'], 'Approver after stale rejection.');
    assertSameValue($before['rejection_reason'], $afterStaleRejection['rejection_reason'], 'Rejection reason after stale rejection.');

    $rejectionLog = $pdo->prepare(
        "SELECT COUNT(*) FROM activity_logs
         WHERE subject_type = 'Loan'
           AND subject_id = :loan_id
           AND action = 'LOAN_REJECTED'"
    );
    $rejectionLog->execute(['loan_id' => $loanId]);
    assertSameValue(0, (int) $rejectionLog->fetchColumn(), 'A rejected stale transition must not create a rejection activity log.');

    echo "Stale competing rejection blocked   → approval preserved ✓\n";

    // Start two independent PHP workers. Both must observe Under Review before
    // the parent releases the barrier, then they race to approve/reject the
    // same loan through the actual LoanService methods.
    $raceLoanId = $loanService->create(new LoanData(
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
    $loanService->submit($raceLoanId);

    $raceDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aces-loan-race-' . bin2hex(random_bytes(8));
    if (! mkdir($raceDirectory, 0700) && ! is_dir($raceDirectory)) {
        throw new RuntimeException('Could not create temporary race-test directory.');
    }

    $workerPath = __DIR__ . DIRECTORY_SEPARATOR . 'LoanDecisionRaceWorker.php';
    $workers = [];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

    try {
        foreach (['approve', 'reject'] as $operation) {
            $command = [PHP_BINARY, $workerPath, $operation, (string) $raceLoanId, (string) $userId, $raceDirectory];
            $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 3));
            if (! is_resource($process)) {
                throw new RuntimeException('Could not start ' . $operation . ' race worker.');
            }
            fclose($pipes[0]);
            $workers[$operation] = ['process' => $process, 'pipes' => $pipes];
        }

        $readyDeadline = microtime(true) + 15.0;
        while (! is_file($raceDirectory . DIRECTORY_SEPARATOR . 'approve.ready')
            || ! is_file($raceDirectory . DIRECTORY_SEPARATOR . 'reject.ready')) {
            if (microtime(true) >= $readyDeadline) {
                throw new RuntimeException('Decision workers did not both reach the race barrier.');
            }
            usleep(10000);
        }

        assertSameValue('ready', file_get_contents($raceDirectory . DIRECTORY_SEPARATOR . 'approve.ready'), 'Approval worker initial state.');
        assertSameValue('ready', file_get_contents($raceDirectory . DIRECTORY_SEPARATOR . 'reject.ready'), 'Rejection worker initial state.');
        file_put_contents($raceDirectory . DIRECTORY_SEPARATOR . 'go', 'go');

        $workerResults = [];
        foreach ($workers as $operation => $worker) {
            $stdout = stream_get_contents($worker['pipes'][1]);
            $stderr = stream_get_contents($worker['pipes'][2]);
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exitCode = proc_close($worker['process']);
            $resultPath = $raceDirectory . DIRECTORY_SEPARATOR . $operation . '.result';
            if (! is_file($resultPath)) {
                throw new RuntimeException(sprintf('%s worker produced no result (exit %d). %s %s', $operation, $exitCode, $stdout, $stderr));
            }
            $workerResults[$operation] = json_decode((string) file_get_contents($resultPath), true, 512, JSON_THROW_ON_ERROR);
            if ($exitCode !== 0 && ($workerResults[$operation]['outcome'] ?? null) === 'success') {
                throw new RuntimeException($operation . ' worker exited unexpectedly after success.');
            }
        }

        $successes = array_filter($workerResults, static fn (array $result): bool => ($result['outcome'] ?? null) === 'success');
        $failures = array_filter($workerResults, static fn (array $result): bool => ($result['outcome'] ?? null) === 'rejected');
        assertSameValue(1, count($successes), 'Exactly one concurrent decision must succeed.');
        assertSameValue(1, count($failures), 'Exactly one concurrent decision must be rejected.');

        $raceAfter = $loanService->find($raceLoanId);
        if ($raceAfter === null) {
            throw new RuntimeException('Race-test loan could not be loaded after decisions.');
        }
        $winningOperation = (string) array_key_first($successes);
        $expectedStatus = $winningOperation === 'approve'
            ? LoanApplicationStatus::APPROVED
            : LoanApplicationStatus::REJECTED;
        assertSameValue($expectedStatus, $raceAfter['application_status'], 'Final status must match the winning decision.');

        $decisionLogs = $pdo->prepare(
            "SELECT action, COUNT(*) AS total FROM activity_logs
             WHERE subject_type = 'Loan' AND subject_id = :loan_id
               AND action IN ('LOAN_APPROVED', 'LOAN_REJECTED')
             GROUP BY action"
        );
        $decisionLogs->execute(['loan_id' => $raceLoanId]);
        $logCounts = [];
        foreach ($decisionLogs->fetchAll(PDO::FETCH_ASSOC) as $logRow) {
            $logCounts[(string) $logRow['action']] = (int) $logRow['total'];
        }
        assertSameValue(1, array_sum($logCounts), 'Only the winning decision may produce a decision activity log.');
        assertSameValue(1, (int) ($logCounts[$winningOperation === 'approve' ? 'LOAN_APPROVED' : 'LOAN_REJECTED'] ?? 0), 'Winning decision activity log.');
        assertSameValue(0, (int) ($logCounts[$winningOperation === 'approve' ? 'LOAN_REJECTED' : 'LOAN_APPROVED'] ?? 0), 'Losing decision must not produce an activity log.');

        echo "Concurrent approval/rejection race   → one winner, one rejected ✓\n";
        echo "Decision activity logs              → winner only ✓\n";
    } finally {
        foreach ($workers as $worker) {
            if (is_resource($worker['process'])) {
                foreach ([1, 2] as $pipeIndex) {
                    if (isset($worker['pipes'][$pipeIndex]) && is_resource($worker['pipes'][$pipeIndex])) {
                        fclose($worker['pipes'][$pipeIndex]);
                    }
                }
                @proc_terminate($worker['process']);
                @proc_close($worker['process']);
            }
        }
        foreach (glob($raceDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $raceFile) {
            @unlink($raceFile);
        }
        @rmdir($raceDirectory);
    }

    // Represent a competing request that has acquired the same loan row lock.
    // Use a separate Database instance so the competing transaction has a
    // genuinely independent MySQL connection.
    $lockDatabase = new Database($config);
    $lockPdo = $lockDatabase->connection();
    $lockPdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $lockPdo->beginTransaction();

    $lock = $lockPdo->prepare(
        'SELECT id, application_status, loan_status
             FROM loans
             WHERE id = :id
             FOR UPDATE'
    );
    $lock->execute(['id' => $loanId]);
    $locked = $lock->fetch(\PDO::FETCH_ASSOC);

    if ($locked === false) {
        throw new \RuntimeException('The temporary loan could not be locked.');
    }

    assertSameValue('Approved', $locked['application_status'], 'Locked loan application status.');
    assertSameValue(null, $locked['loan_status'], 'Locked loan financial status.');

    // The production release path performs an UPDATE on this row. The
    // competing transaction must therefore force the real operation to wait
    // and fail rather than allowing two releases to succeed.
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

    assertThrows(
        static function () use ($loanService, $loanId): void {
            $loanService->release($loanId, '2026-09-20');
        },
        'A competing transaction must prevent a second release from succeeding.',
    );

    echo "Competing loan release blocked      → serialized ✓\n";

    // Release the competing lock and verify the failed operation left no
    // partial lifecycle or amortization state behind.
    $lockPdo->rollBack();
    $lockPdo = null;

    $after = $loanService->find($loanId);
    if ($after === null) {
        throw new \RuntimeException('Temporary loan disappeared after concurrency test.');
    }

    assertSameValue($before['application_status'], $after['application_status'], 'Application status after contention.');
    assertSameValue($before['loan_status'], $after['loan_status'], 'Loan status after contention.');
    assertSameValue($before['released_at'], $after['released_at'], 'Release timestamp after contention.');
    assertSameValue($before['released_by'], $after['released_by'], 'Release actor after contention.');
    assertSameValue($before['release_date'], $after['release_date'], 'Release date after contention.');

    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM loan_amortizations WHERE loan_id = :loan_id'
    );
    $statement->execute(['loan_id' => $loanId]);
    assertSameValue(0, (int) $statement->fetchColumn(), 'Failed concurrent release must not create amortization rows.');

    echo "Loan state after contention        → unchanged ✓\n";
    echo "Amortization state after contention → unchanged ✓\n";

    // Payment idempotency is additionally protected by a database-level
    // unique constraint, preventing two requests from persisting the same
    // idempotency token as separate payments.
    $indexes = $pdo->query('SHOW INDEX FROM loan_payments')->fetchAll(\PDO::FETCH_ASSOC);
    $hasIdempotencyUniqueIndex = false;

    foreach ($indexes as $index) {
        if (
            (string) ($index['Key_name'] ?? '') === 'uq_loan_payments_idempotency'
            && (int) ($index['Non_unique'] ?? 1) === 0
            && (string) ($index['Column_name'] ?? '') === 'idempotency_key'
        ) {
            $hasIdempotencyUniqueIndex = true;
            break;
        }
    }

    if (! $hasIdempotencyUniqueIndex) {
        throw new \RuntimeException(
            'The loan_payments idempotency_key unique index is missing.'
        );
    }

    echo "Payment idempotency uniqueness      → enforced ✓\n";
    echo "================================================\n";
    echo "ACES CONCURRENCY INTEGRITY INTEGRATION TEST: PASS\n";
    echo "================================================\n";
} finally {
    if ($lockPdo !== null && $lockPdo->inTransaction()) {
        $lockPdo->rollBack();
    }

    if ($raceLoanId !== null) {
        $statement = $pdo->prepare("DELETE FROM activity_logs WHERE subject_type = 'Loan' AND subject_id = :loan_id");
        $statement->execute(['loan_id' => $raceLoanId]);
        $statement = $pdo->prepare('DELETE FROM loan_amortizations WHERE loan_id = :loan_id');
        $statement->execute(['loan_id' => $raceLoanId]);
        $statement = $pdo->prepare('DELETE FROM loans WHERE id = :loan_id');
        $statement->execute(['loan_id' => $raceLoanId]);
    }

    if ($loanId !== null) {
        $statement = $pdo->prepare(
            'DELETE FROM activity_logs WHERE subject_type = \'Loan\' AND subject_id = :loan_id'
        );
        $statement->execute(['loan_id' => $loanId]);

        $statement = $pdo->prepare(
            'DELETE FROM loan_amortizations WHERE loan_id = :loan_id'
        );
        $statement->execute(['loan_id' => $loanId]);

        $statement = $pdo->prepare(
            'DELETE FROM loans WHERE id = :loan_id'
        );
        $statement->execute(['loan_id' => $loanId]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}
