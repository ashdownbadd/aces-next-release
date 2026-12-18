<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use App\Features\ActivityLogs\Repositories\ActivityLogRepository;
use App\Features\ActivityLogs\Services\ActivityLogService;
use App\Features\Members\Repositories\MemberRepository;
use App\Features\Members\Services\MemberInputValidator;
use App\Features\Members\Services\RegistrationService;
use App\Features\Members\Support\RegistrationSession;
use App\Foundation\Config;
use App\Foundation\Database;
use App\Foundation\Session;

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php RegistrationConcurrencyWorker.php <worker-payload.json>\n");
    exit(2);
}

$payloadPath = $argv[1];

if (!is_file($payloadPath)) {
    fwrite(STDERR, "Worker payload file was not found.\n");
    exit(2);
}

$payload = json_decode(
    (string) file_get_contents($payloadPath),
    true,
);

if (
    !is_array($payload)
    || !isset(
        $payload['registration'],
        $payload['token'],
        $payload['start_file'],
        $payload['ready_file'],
    )
    || !is_array($payload['registration'])
) {
    fwrite(STDERR, "Worker payload is invalid.\n");
    exit(2);
}

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');

$database = new Database($config);
$userSession = new Session();
$userSession->flush();

$registrationSession = new RegistrationSession($userSession);

foreach ($payload['registration'] as $step => $data) {
    if (!is_string($step) || !is_array($data)) {
        fwrite(STDERR, "Invalid registration step in worker payload.\n");
        exit(2);
    }

    $registrationSession->putStep($step, $data);
}

if (!$registrationSession->has()) {
    fwrite(STDERR, "Worker registration session was not populated.\n");
    exit(2);
}

$repository = new MemberRepository($database);
$activityLog = new ActivityLogService(
    new ActivityLogRepository($database),
);

$service = new RegistrationService(
    $registrationSession,
    $repository,
    $activityLog,
    $userSession,
    new MemberInputValidator(),
);

// Close the session before waiting so no PHP session lock is held.
$userSession->save();

// Tell the parent process that this worker is initialized and ready.
if (file_put_contents($payload['ready_file'], 'ready') === false) {
    fwrite(STDERR, "Could not create the worker readiness signal.\n");
    exit(4);
}

// Wait for the parent process to release both workers.
$deadline = microtime(true) + 30;

while (!is_file($payload['start_file'])) {
    if (microtime(true) >= $deadline) {
        fwrite(STDERR, "Timed out waiting for the concurrency start signal.\n");
        exit(3);
    }

    usleep(1000);
}

try {
    $result = $service->register(
        'Pending',
        (string) $payload['token'],
    );

    echo json_encode([
        'success' => true,
        'id' => (int) $result['id'],
        'member_number' => (string) $result['member_number'],
        'replayed' => (bool) ($result['replayed'] ?? false),
    ], JSON_THROW_ON_ERROR);

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
