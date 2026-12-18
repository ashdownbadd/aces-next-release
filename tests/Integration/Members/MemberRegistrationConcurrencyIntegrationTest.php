<?php

declare(strict_types=1);

use App\Features\Members\DTOs\AddressData;
use App\Features\Members\DTOs\BeneficiaryData;
use App\Features\Members\DTOs\ContactData;
use App\Features\Members\DTOs\EducationData;
use App\Features\Members\DTOs\LivelihoodData;
use App\Features\Members\DTOs\MemberRegistrationData;
use App\Features\Members\DTOs\MembershipData;
use App\Features\Members\DTOs\PersonalData;
use App\Features\Members\Repositories\MemberRepository;
use App\Foundation\Config;
use App\Foundation\Database;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

/** @return PDO */
function concurrencyTestConnection(): PDO
{
    $config = new Config();
    $config->load(dirname(__DIR__, 3) . '/config');
    $database = new Database($config);
    $pdo = $database->connection();

    $effectiveDatabase = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($effectiveDatabase !== 'aces_next_test') {
        throw new RuntimeException(
            'Safety stop: expected effective database aces_next_test; got '
            . var_export($effectiveDatabase, true) . '.'
        );
    }

    return $pdo;
}

function concurrencyTestRegistration(string $workerLabel, string $email): MemberRegistrationData
{
    return new MemberRegistrationData(
        membership: new MembershipData(
            membershipDate: date('Y-m-d'),
            membershipType: 'regular',
        ),
        personal: new PersonalData(
            firstName: 'QAConcurrent' . $workerLabel,
            middleName: '',
            lastName: 'Registration',
            suffix: '',
            birthDate: '1995-01-01',
            birthPlace: 'QA',
            sex: 'Male',
            civilStatus: 'Single',
        ),
        contact: new ContactData(
            mobileNumber: '09170000000',
            telephoneNumber: '',
            emailAddress: $email,
        ),
        address: new AddressData(
            houseNumber: '1',
            street: 'QA Concurrency Street',
            barangay: 'QA Barangay',
            city: 'QA City',
            province: 'QA Province',
            zipCode: '6000',
        ),
        livelihood: new LivelihoodData(
            livelihoodType: 'Employed',
            occupation: 'QA Tester',
            employer: 'ACES QA',
            monthlyIncome: '10000',
        ),
        education: new EducationData(
            highestEducationalAttainment: 'College',
            schoolName: 'QA University',
            graduationYear: 2018,
        ),
        beneficiaries: [
            new BeneficiaryData(
                firstName: 'QA',
                middleName: '',
                lastName: 'Beneficiary',
                suffix: '',
                relationship: 'Sibling',
                birthDate: '2000-01-01',
            ),
        ],
    );
}

function concurrencyTestWorker(array $args): never
{
    $label = (string) ($args[2] ?? '');
    $email = (string) ($args[3] ?? '');
    $barrierPath = (string) ($args[4] ?? '');
    $readyPath = (string) ($args[5] ?? '');
    $resultPath = (string) ($args[6] ?? '');

    try {
        if (!preg_match('/^Worker(?:0[1-9]|10)$/', $label)
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $barrierPath === ''
            || $readyPath === ''
            || $resultPath === '') {
            throw new InvalidArgumentException('Invalid worker arguments.');
        }

        // Verify the exact connection used by this worker's repository before writing.
        $config = new Config();
        $config->load(dirname(__DIR__, 3) . '/config');
        $database = new Database($config);
        $pdo = $database->connection();
        $effectiveDatabase = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($effectiveDatabase !== 'aces_next_test') {
            throw new RuntimeException(
                'Safety stop: worker effective database must be aces_next_test; got '
                . var_export($effectiveDatabase, true) . '.'
            );
        }
        $repository = new MemberRepository($database);

        if (file_put_contents($readyPath, 'ready') === false) {
            throw new RuntimeException('Could not create worker-ready marker.');
        }

        $deadline = microtime(true) + 45.0;
        while (!is_file($barrierPath)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Timed out waiting for the shared start barrier.');
            }
            usleep(10000);
        }

        $result = $repository->create(concurrencyTestRegistration($label, $email), 'Pending');
        $payload = [
            'ok' => true,
            'label' => $label,
            'id' => (int) $result['id'],
            'member_number' => (string) $result['member_number'],
            'email' => $email,
        ];
        if (file_put_contents($resultPath, json_encode($payload, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Registration committed, but worker result could not be written.');
        }
        exit(0);
    } catch (Throwable $exception) {
        $payload = [
            'ok' => false,
            'label' => $label,
            'email' => $email,
            'error' => $exception::class . ': ' . $exception->getMessage(),
        ];
        if ($resultPath !== '') {
            @file_put_contents($resultPath, json_encode($payload, JSON_PARTIAL_OUTPUT_ON_ERROR));
        }
        fwrite(STDERR, $payload['error'] . PHP_EOL);
        exit(1);
    }
}

function concurrencyTestCleanup(PDO $pdo, array $emails): void
{
    $childTables = [
        'member_beneficiaries',
        'member_educations',
        'member_livelihoods',
        'member_addresses',
        'member_contacts',
        'member_profiles',
    ];

    foreach ($emails as $email) {
        $lookup = $pdo->prepare(
            'SELECT member_id FROM member_contacts WHERE email_address = :email LIMIT 1'
        );
        $lookup->execute(['email' => $email]);
        $memberId = $lookup->fetchColumn();
        if ($memberId === false) {
            continue;
        }

        $memberId = (int) $memberId;
        foreach ($childTables as $table) {
            // Table names are a fixed allowlist defined above; member IDs are bound parameters.
            $delete = $pdo->prepare("DELETE FROM `{$table}` WHERE member_id = :member_id");
            $delete->execute(['member_id' => $memberId]);
        }

        $deleteMember = $pdo->prepare('DELETE FROM members WHERE id = :id');
        $deleteMember->execute(['id' => $memberId]);
    }
}

if (($argv[1] ?? '') === '--worker') {
    concurrencyTestWorker($argv);
}

$pdo = concurrencyTestConnection();
$sequenceBefore = (int) $pdo->query(
    'SELECT next_number FROM member_number_sequences WHERE id = 1'
)->fetchColumn();
$maxMemberNumber = (int) $pdo->query(
    'SELECT COALESCE(MAX(CAST(member_number AS UNSIGNED)), 0) FROM members'
)->fetchColumn();

if ($sequenceBefore <= $maxMemberNumber) {
    throw new RuntimeException(
        "Safety stop: member number sequence ({$sequenceBefore}) is not ahead of the highest "
        . "existing member number ({$maxMemberNumber}). Repair the test database sequence first; "
        . 'this test will not change it automatically.'
    );
}

$token = bin2hex(random_bytes(8));
$labels = array_map(
    static fn (int $number): string => sprintf('Worker%02d', $number),
    range(1, 10),
);
$emails = [];
foreach ($labels as $label) {
    $emails[$label] = 'qa.concurrent.' . strtolower($label) . '.' . $token . '@example.test';
}
$tempDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aces_member_concurrency_' . $token;
if (!mkdir($tempDirectory, 0700) && !is_dir($tempDirectory)) {
    throw new RuntimeException('Could not create temporary concurrency-test directory.');
}

$barrierPath = $tempDirectory . DIRECTORY_SEPARATOR . 'start.barrier';
$workers = [];
$results = [];
$failure = null;

try {
    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION 10-WORKER CONCURRENCY TEST\n";
    echo "Effective database: aces_next_test\n";
    echo "================================================\n";

    foreach ($labels as $label) {
        $readyPath = $tempDirectory . DIRECTORY_SEPARATOR . strtolower($label) . '.ready';
        $resultPath = $tempDirectory . DIRECTORY_SEPARATOR . strtolower($label) . '.json';
        $stdoutPath = $tempDirectory . DIRECTORY_SEPARATOR . strtolower($label) . '.stdout.log';
        $stderrPath = $tempDirectory . DIRECTORY_SEPARATOR . strtolower($label) . '.stderr.log';

        $command = [
            PHP_BINARY,
            __FILE__,
            '--worker',
            $label,
            $emails[$label],
            $barrierPath,
            $readyPath,
            $resultPath,
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $stdoutPath, 'w'],
            2 => ['file', $stderrPath, 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 3));
        if (!is_resource($process)) {
            throw new RuntimeException('Could not launch PHP worker ' . $label . '.');
        }
        fclose($pipes[0]);
        $workers[$label] = [
            'process' => $process,
            'ready' => $readyPath,
            'result' => $resultPath,
            'stdout' => $stdoutPath,
            'stderr' => $stderrPath,
        ];
    }

    // Wait until all ten workers have independent DB connections and are ready.
    $readyDeadline = microtime(true) + 40.0;
    while (true) {
        $allReady = true;
        foreach ($workers as $label => $worker) {
            if (is_file($worker['result']) && !is_file($worker['ready'])) {
                $early = json_decode((string) file_get_contents($worker['result']), true);
                throw new RuntimeException(
                    'Worker ' . $label . ' failed before reaching the barrier: '
                    . ($early['error'] ?? 'unknown worker error')
                );
            }
            if (!is_file($worker['ready'])) {
                $allReady = false;
            }
        }
        if ($allReady) {
            break;
        }
        if (microtime(true) >= $readyDeadline) {
            throw new RuntimeException('Timed out waiting for all ten workers to become ready.');
        }
        usleep(20000);
    }

    if (file_put_contents($barrierPath, 'go') === false) {
        throw new RuntimeException('Could not release the worker start barrier.');
    }

    $resultDeadline = microtime(true) + 120.0;
    while (true) {
        $allResults = true;
        foreach ($workers as $worker) {
            if (!is_file($worker['result'])) {
                $allResults = false;
                break;
            }
        }
        if ($allResults) {
            break;
        }
        if (microtime(true) >= $resultDeadline) {
            throw new RuntimeException('Timed out waiting for registration worker results.');
        }
        usleep(20000);
    }

    foreach ($workers as $label => $worker) {
        $payload = json_decode((string) file_get_contents($worker['result']), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload) || ($payload['ok'] ?? false) !== true) {
            throw new RuntimeException(
                'Worker ' . $label . ' failed: ' . ($payload['error'] ?? 'invalid worker result')
            );
        }
        $results[$label] = $payload;
    }

    foreach ($workers as $label => $worker) {
        $exitCode = proc_close($worker['process']);
        $workers[$label]['process'] = null;
        if ($exitCode !== 0) {
            $stderr = trim((string) @file_get_contents($worker['stderr']));
            throw new RuntimeException(
                'Worker ' . $label . ' exited with code ' . $exitCode . '. ' . $stderr
            );
        }
    }

    $numbers = array_map(
        static fn (array $result): string => $result['member_number'],
        array_values($results),
    );
    if (count($numbers) !== 10 || count(array_unique($numbers)) !== 10) {
        throw new RuntimeException('Concurrent registrations returned duplicate member numbers.');
    }

    foreach ($results as $label => $result) {
        $check = $pdo->prepare(
            'SELECT m.member_number, m.status, mp.first_name, mc.email_address '
            . 'FROM members m '
            . 'INNER JOIN member_profiles mp ON mp.member_id = m.id '
            . 'INNER JOIN member_contacts mc ON mc.member_id = m.id '
            . 'WHERE m.id = :id'
        );
        $check->execute(['id' => $result['id']]);
        $row = $check->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)
            || $row['member_number'] !== $result['member_number']
            || $row['status'] !== 'Pending'
            || $row['first_name'] !== 'QAConcurrent' . $label
            || $row['email_address'] !== $result['email']) {
            throw new RuntimeException('Persisted registration verification failed for worker ' . $label . '.');
        }
    }

    $sequenceAfter = (int) $pdo->query(
        'SELECT next_number FROM member_number_sequences WHERE id = 1'
    )->fetchColumn();
    if ($sequenceAfter < $sequenceBefore + 10) {
        throw new RuntimeException(
            'Sequence did not advance by at least ten numbers after ten successful registrations.'
        );
    }

    foreach ($labels as $label) {
        printf("%-10s member number: %s\n", $label, $results[$label]['member_number']);
    }
    echo "Independent workers       → all ten succeeded ✓\n";
    echo "Member numbers            → all unique ✓\n";
    echo "Persisted records         → all verified ✓\n";
    echo "Sequence increments       → verified for ten registrations ✓\n";
    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION 10-WORKER CONCURRENCY TEST: PASS\n";
    echo "================================================\n";
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    // Stop any still-running workers before cleanup. Never rewind the sequence:
    // another legitimate registration may have allocated a later number meanwhile.
    foreach ($workers as $label => $worker) {
        if (isset($worker['process']) && is_resource($worker['process'])) {
            $status = proc_get_status($worker['process']);
            if ($status['running']) {
                proc_terminate($worker['process']);
            }
            @proc_close($worker['process']);
            $workers[$label]['process'] = null;
        }
    }

    try {
        $cleanupPdo = concurrencyTestConnection();
        concurrencyTestCleanup($cleanupPdo, array_values($emails));
    } catch (Throwable $cleanupException) {
        $failure = new RuntimeException(
            ($failure ? $failure->getMessage() . ' | ' : '')
            . 'Cleanup safety check or cleanup failed: ' . $cleanupException->getMessage(),
            0,
            $failure ?? $cleanupException,
        );
    }

    foreach (glob($tempDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    @rmdir($tempDirectory);
}

if ($failure !== null) {
    fwrite(STDERR, "ACES MEMBER REGISTRATION CONCURRENCY TEST: FAIL\n");
    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
    exit(1);
}
