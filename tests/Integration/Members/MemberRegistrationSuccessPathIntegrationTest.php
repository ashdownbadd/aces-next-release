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

function assertRegistrationSuccess(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = new Config();
$config->load(dirname(__DIR__, 3) . '/config');
$database = new Database($config);
$pdo = $database->connection();
$userSession = new Session();
$userSession->flush();

$registrationSession = new RegistrationSession($userSession);
$repository = new MemberRepository($database);
$activityLog = new ActivityLogService(new ActivityLogRepository($database));
$service = new RegistrationService(
    $registrationSession,
    $repository,
    $activityLog,
    $userSession,
    new MemberInputValidator(),
);

$uniqueSuffix = strtolower(bin2hex(random_bytes(4)));
/* Names allow letters/marks, spaces, periods, apostrophes, and hyphens—not digits. */
$marker = 'Qatester';
$email = 'qa.test.' . $uniqueSuffix . '@example.test';
$memberId = null;

try {
    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION SUCCESS PATH TEST\n";
    echo "================================================\n";

    $registrationSession->putStep('membership', [
        'membership_date' => date('Y-m-d'),
        'membership_type' => 'regular',
    ]);
    $registrationSession->putStep('personal', [
        'first_name' => $marker,
        'middle_name' => '',
        'last_name' => 'Regression',
        'suffix' => '',
        'birth_date' => '1995-01-01',
        'birth_place' => 'QA',
        'sex' => 'male',
        'civil_status' => 'single',
    ]);
    $registrationSession->putStep('contact', [
        'mobile_number' => '09170000000',
        'telephone_number' => '',
        'email_address' => $email,
    ]);
    $registrationSession->putStep('address', [
        'house_number' => '1',
        'street' => 'QA Street',
        'barangay' => 'QA Barangay',
        'city' => 'QA City',
        'province' => 'QA Province',
        'zip_code' => '6000',
    ]);
    $registrationSession->putStep('livelihood', [
        'employment_status' => 'employed',
        'occupation' => 'QA Tester',
        'employer' => 'ACES QA',
        'monthly_income' => '10000',
    ]);
    $registrationSession->putStep('education', [
        'highest_educational_attainment' => 'college',
        'school_name' => 'QA University',
        'graduation_year' => '2018',
    ]);
    $registrationSession->putStep('beneficiaries', [[
        'first_name' => 'QA',
        'middle_name' => '',
        'last_name' => 'Beneficiary',
        'suffix' => '',
        'relationship' => 'Sibling',
        'birth_date' => '2000-01-01',
    ]]);

    assertRegistrationSuccess(
        $registrationSession->has(),
        'Registration draft should exist before submission.',
    );

    $submissionToken = bin2hex(random_bytes(32));
    $result = $service->register('Pending', $submissionToken);
    $memberId = (int) $result['id'];
    $memberNumber = (string) $result['member_number'];

    // Simulate a stale/re-submitted wizard draft before replay. A successful
    // replay must clear it just like a newly committed registration.
    $registrationSession->putStep('personal', [
        'first_name' => $marker,
        'last_name' => 'Stale Draft',
    ]);
    $userSession->put('member_registration_max_visited_step_index', 6);

    $logsBeforeReplay = (int) $pdo->query(
        "SELECT COUNT(*) FROM activity_logs
         WHERE subject_type = 'Member' AND subject_id = " . $memberId
    )->fetchColumn();

    $replayResult = $service->register('Pending', $submissionToken);
    assertRegistrationSuccess(
        (int) $replayResult['id'] === $memberId
            && (string) $replayResult['member_number'] === $memberNumber
            && ($replayResult['replayed'] ?? false) === true,
        'A replay must return the original member result.',
    );

    assertRegistrationSuccess(
        !$registrationSession->has(),
        'A successful replay must clear the registration draft.',
    );
    assertRegistrationSuccess(
        !$userSession->has('member_registration_max_visited_step_index'),
        'A successful replay must clear the registration progress marker.',
    );

    $logsAfterReplay = (int) $pdo->query(
        "SELECT COUNT(*) FROM activity_logs
         WHERE subject_type = 'Member' AND subject_id = " . $memberId
    )->fetchColumn();
    assertRegistrationSuccess(
        $logsAfterReplay === $logsBeforeReplay,
        'A replay must not create duplicate activity logs.',
    );

    $memberCount = $pdo->prepare(
        'SELECT COUNT(*) FROM members WHERE id = :id'
    );
    $memberCount->execute(['id' => $memberId]);
    assertRegistrationSuccess(
        (int) $memberCount->fetchColumn() === 1,
        'A replay must not create another member for the successful submission.',
    );

    assertRegistrationSuccess($memberId > 0, 'A persisted member ID must be returned.');
    assertRegistrationSuccess($memberNumber !== '', 'A member number must be returned.');

    $member = $pdo->prepare(
        'SELECT id, member_number, status FROM members WHERE id = :id'
    );
    $member->execute(['id' => $memberId]);
    $memberRow = $member->fetch(PDO::FETCH_ASSOC);
    assertRegistrationSuccess(is_array($memberRow), 'Member row must be persisted.');
    assertRegistrationSuccess($memberRow['member_number'] === $memberNumber, 'Returned member number must match persisted record.');
    assertRegistrationSuccess($memberRow['status'] === 'Pending', 'New registration should use Pending status.');

    $profile = $pdo->prepare(
        'SELECT first_name, last_name FROM member_profiles WHERE member_id = :id'
    );
    $profile->execute(['id' => $memberId]);
    $profileRow = $profile->fetch(PDO::FETCH_ASSOC);
    assertRegistrationSuccess(is_array($profileRow), 'Personal profile must be persisted.');
    assertRegistrationSuccess($profileRow['first_name'] === $marker, 'Persisted profile must match submitted name.');

    foreach ([
        'member_contacts',
        'member_addresses',
        'member_livelihoods',
        'member_educations',
        'member_beneficiaries',
    ] as $table) {
        $statement = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE member_id = :id");
        $statement->execute(['id' => $memberId]);
        assertRegistrationSuccess(
            (int) $statement->fetchColumn() >= 1,
            "At least one related record should exist in {$table}.",
        );
    }

    assertRegistrationSuccess(
        !$registrationSession->has(),
        'Registration draft must be cleared after successful registration.',
    );
    assertRegistrationSuccess(
        !$userSession->has('member_registration_max_visited_step_index'),
        'Registration progress marker must be cleared after success.',
    );

    echo "Valid eight-step registration     → accepted ✓\n";
    echo "Member and member number           → persisted ✓\n";
    echo "Profile and all related records    → persisted ✓\n";
    echo "Registration draft and progress    → cleared ✓\n";
    echo "Sequential replay after success     → original result returned ✓\n";
    echo "Replay draft and progress           → cleared ✓\n";
    echo "Replay activity logs                → unchanged ✓\n";
    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION SUCCESS PATH TEST: PASS\n";
    echo "================================================\n";

} finally {
    // Resolve only the member created by this unique registration attempt.
    $cleanupMemberId = $memberId;

    if ($cleanupMemberId === null) {
        // Registration may have inserted the member before failing to return.
        $lookup = $pdo->prepare(
            'SELECT member_id
             FROM member_contacts
             WHERE email_address = :email
             LIMIT 1'
        );
        $lookup->execute(['email' => $email]);

        $orphanId = $lookup->fetchColumn();

        if ($orphanId !== false) {
            $cleanupMemberId = (int) $orphanId;
        }
    }

    if ($cleanupMemberId !== null && $cleanupMemberId > 0) {
        // Activity logs have no member foreign key cascade.
        $deleteLogs = $pdo->prepare(
            "DELETE FROM activity_logs
             WHERE subject_type = 'Member'
               AND subject_id = :member_id"
        );
        $deleteLogs->execute(['member_id' => $cleanupMemberId]);

        // Related member records are removed through their FK cascades.
        $cleanup = $pdo->prepare(
            'DELETE FROM members WHERE id = :id'
        );
        $cleanup->execute(['id' => $cleanupMemberId]);
    }

    $userSession->flush();
    $userSession->save();
}