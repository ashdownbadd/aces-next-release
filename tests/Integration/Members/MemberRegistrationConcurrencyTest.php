<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use App\Foundation\Config;
use App\Foundation\Database;

function assertConcurrency(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function waitForWorkersReady(array $readyFiles, int $timeoutSeconds): void
{
    $deadline = microtime(true) + $timeoutSeconds;

    while (true) {
        $allReady = true;

        foreach ($readyFiles as $readyFile) {
            if (!is_file($readyFile)) {
                $allReady = false;
                break;
            }
        }

        if ($allReady) {
            return;
        }

        if (microtime(true) >= $deadline) {
            throw new RuntimeException(
                'Timed out waiting for both registration workers to become ready.'
            );
        }

        usleep(10000);
    }
}

function stopWorkers(array $workers): void
{
    foreach ($workers as $worker) {
        if (isset($worker['process']) && is_resource($worker['process'])) {
            @proc_terminate($worker['process']);
        }
    }
}

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');

$database = new Database($config);
$pdo = $database->connection();

$uniqueSuffix = strtolower(bin2hex(random_bytes(8)));
$email = 'qa.concurrent.' . $uniqueSuffix . '@example.test';
$submissionToken = bin2hex(random_bytes(32));

$marker = 'Qatester';

$registration = [
    'membership' => [
        'membership_date' => date('Y-m-d'),
        'membership_type' => 'regular',
    ],
    'personal' => [
        'first_name' => $marker,
        'middle_name' => '',
        'last_name' => 'Concurrency',
        'suffix' => '',
        'birth_date' => '1995-01-01',
        'birth_place' => 'QA',
        'sex' => 'male',
        'civil_status' => 'single',
    ],
    'contact' => [
        'mobile_number' => '09170000000',
        'telephone_number' => '',
        'email_address' => $email,
    ],
    'address' => [
        'house_number' => '1',
        'street' => 'QA Street',
        'barangay' => 'QA Barangay',
        'city' => 'QA City',
        'province' => 'QA Province',
        'zip_code' => '6000',
    ],
    'livelihood' => [
        'employment_status' => 'employed',
        'occupation' => 'QA Tester',
        'employer' => 'ACES QA',
        'monthly_income' => '10000',
    ],
    'education' => [
        'highest_educational_attainment' => 'college',
        'school_name' => 'QA University',
        'graduation_year' => '2018',
    ],
    'beneficiaries' => [[
        'first_name' => 'QA',
        'middle_name' => '',
        'last_name' => 'Beneficiary',
        'suffix' => '',
        'relationship' => 'Sibling',
        'birth_date' => '2000-01-01',
    ]],
];

$workerPath = __DIR__ . '/RegistrationConcurrencyWorker.php';
$projectRoot = dirname(__DIR__, 3);

$tempDirectory = sys_get_temp_dir()
    . DIRECTORY_SEPARATOR
    . 'aces-registration-concurrency-'
    . $uniqueSuffix;

$startFile = $tempDirectory . DIRECTORY_SEPARATOR . 'START';

$workers = [];
$memberId = null;

try {
    assertConcurrency(
        function_exists('proc_open'),
        'PHP proc_open is required for the concurrency test.'
    );

    assertConcurrency(
        is_file($workerPath),
        'RegistrationConcurrencyWorker.php was not found.'
    );

    assertConcurrency(
        mkdir($tempDirectory, 0700, true),
        'Could not create the temporary worker directory.'
    );

    $payloadFiles = [];
    $readyFiles = [];

    for ($i = 1; $i <= 2; $i++) {
        $payloadPath = $tempDirectory
            . DIRECTORY_SEPARATOR
            . 'worker-' . $i . '.json';

        $readyFile = $tempDirectory
            . DIRECTORY_SEPARATOR
            . 'worker-' . $i . '.ready';

        $payload = [
            'registration' => $registration,
            'token' => $submissionToken,
            'start_file' => $startFile,
            'ready_file' => $readyFile,
        ];

        file_put_contents(
            $payloadPath,
            json_encode($payload, JSON_THROW_ON_ERROR),
            LOCK_EX
        );

        $payloadFiles[] = $payloadPath;
        $readyFiles[] = $readyFile;
    }

    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION CONCURRENCY TEST\n";
    echo "================================================\n";

    // Start two independent PHP processes.
    foreach ($payloadFiles as $index => $payloadPath) {
        $command = [
            PHP_BINARY,
            $workerPath,
            $payloadPath,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            $command,
            $descriptors,
            $pipes,
            $projectRoot,
            null,
            ['bypass_shell' => true]
        );

        assertConcurrency(
            is_resource($process),
            'Could not start registration worker ' . ($index + 1) . '.'
        );

        fclose($pipes[0]);

        $workers[] = [
            'process' => $process,
            'stdout' => $pipes[1],
            'stderr' => $pipes[2],
        ];
    }

    // Do not release either worker until both have initialized.
    waitForWorkersReady($readyFiles, 30);

    echo "Both workers initialized          -> ready\n";

    // Release both workers using the same start signal.
    assertConcurrency(
        file_put_contents($startFile, 'start') !== false,
        'Could not release the registration workers.'
    );

    echo "Shared start signal                -> released\n";

    $results = [];

    foreach ($workers as $index => $worker) {
        $stdout = stream_get_contents($worker['stdout']);
        $stderr = stream_get_contents($worker['stderr']);

        fclose($worker['stdout']);
        fclose($worker['stderr']);

        $exitCode = proc_close($worker['process']);
        $workers[$index]['process'] = null;

        assertConcurrency(
            $exitCode === 0,
            'Worker ' . ($index + 1) . ' failed. Exit code: '
                . $exitCode . '. Error: ' . trim($stderr)
                . '. Output: ' . trim($stdout)
        );

        $result = json_decode(
            trim($stdout),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        assertConcurrency(
            is_array($result) && ($result['success'] ?? false) === true,
            'Worker ' . ($index + 1) . ' did not return a successful result.'
        );

        $results[] = $result;
    }

    $first = $results[0];
    $second = $results[1];

    assertConcurrency(
        $first['id'] === $second['id'],
        'Both workers must return the same member ID.'
    );

    assertConcurrency(
        $first['member_number'] === $second['member_number'],
        'Both workers must return the same member number.'
    );

    assertConcurrency(
        (int) $first['id'] > 0,
        'A valid member ID must be returned.'
    );

    assertConcurrency(
        $first['member_number'] !== '',
        'A valid member number must be returned.'
    );

    assertConcurrency(
        count(array_filter(
            $results,
            static fn(array $result): bool => $result['replayed'] === false
        )) === 1,
        'Exactly one worker must perform the original registration.'
    );

    assertConcurrency(
        count(array_filter(
            $results,
            static fn(array $result): bool => $result['replayed'] === true
        )) === 1,
        'Exactly one worker must receive the replayed registration result.'
    );

    $memberId = (int) $first['id'];

    // Verify exactly one member exists for this unique test email.
    $memberCount = $pdo->prepare(
        'SELECT COUNT(*)
         FROM members m
         INNER JOIN member_contacts mc
             ON mc.member_id = m.id
         WHERE mc.email_address = :email'
    );

    $memberCount->execute(['email' => $email]);

    assertConcurrency(
        (int) $memberCount->fetchColumn() === 1,
        'Concurrent submissions must create exactly one member.'
    );

    // Verify exactly one request record exists for the shared token.
    $requestCount = $pdo->prepare(
        'SELECT COUNT(*)
         FROM member_registration_requests
         WHERE idempotency_key = :token
           AND member_id = :member_id'
    );

    $requestCount->execute([
        'token' => $submissionToken,
        'member_id' => $memberId,
    ]);

    assertConcurrency(
        (int) $requestCount->fetchColumn() === 1,
        'The shared token must have exactly one request record.'
    );

    // One member-created log and one beneficiary-added log are expected.
    $activityCount = $pdo->prepare(
        'SELECT COUNT(*)
         FROM activity_logs
         WHERE subject_type = :subject_type
           AND subject_id = :subject_id'
    );

    $activityCount->execute([
        'subject_type' => 'Member',
        'subject_id' => $memberId,
    ]);

    assertConcurrency(
        (int) $activityCount->fetchColumn() === 2,
        'Concurrent replay must not create duplicate activity logs.'
    );

    echo "Two worker results                -> same member\n";
    echo "Original registration             -> exactly one\n";
    echo "Replayed registration             -> exactly one\n";
    echo "Member records                    -> exactly one\n";
    echo "Registration request records      -> exactly one\n";
    echo "Activity logs                     -> exactly two\n";
    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION CONCURRENCY TEST: PASS\n";
    echo "================================================\n";
} finally {
    // Stop any workers that are still running after a failure.
    stopWorkers($workers);

    // Close any remaining process pipes and handles.
    foreach ($workers as $worker) {
        foreach (['stdout', 'stderr'] as $pipeName) {
            if (
                isset($worker[$pipeName])
                && is_resource($worker[$pipeName])
            ) {
                fclose($worker[$pipeName]);
            }
        }

        if (
            isset($worker['process'])
            && is_resource($worker['process'])
        ) {
            @proc_close($worker['process']);
        }
    }

    // Find this run's member if a worker committed before an error occurred.
    if ($memberId === null) {
        $lookup = $pdo->prepare(
            'SELECT member_id
             FROM member_contacts
             WHERE email_address = :email
             LIMIT 1'
        );

        $lookup->execute(['email' => $email]);
        $foundId = $lookup->fetchColumn();

        if ($foundId !== false) {
            $memberId = (int) $foundId;
        }
    }

    if ($memberId !== null) {
        // Activity logs do not have a member foreign key.
        $cleanupLogs = $pdo->prepare(
            'DELETE FROM activity_logs
             WHERE subject_type = :subject_type
               AND subject_id = :subject_id'
        );

        $cleanupLogs->execute([
            'subject_type' => 'Member',
            'subject_id' => $memberId,
        ]);

        // Registration-related records cascade from the member.
        $cleanupMember = $pdo->prepare(
            'DELETE FROM members WHERE id = :id'
        );

        $cleanupMember->execute(['id' => $memberId]);
    }

    // Remove any incomplete request record belonging to this unique token.
    $cleanupRequest = $pdo->prepare(
        'DELETE FROM member_registration_requests
         WHERE idempotency_key = :token'
    );

    $cleanupRequest->execute(['token' => $submissionToken]);

    // Remove temporary payload and synchronization files.
    if (is_dir($tempDirectory)) {
        foreach (glob($tempDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        @rmdir($tempDirectory);
    }
}
