<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

// This test suite can run in minimal CLI images without ext-mbstring.
// Production deployments should still enable mbstring for Unicode-aware lengths.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $value, ?string $encoding = null): int
    {
        return preg_match_all('/./us', $value, $matches) ?: 0;
    }
}

use App\Features\ActivityLogs\Services\ActivityLogService;
use App\Features\Members\Services\BeneficiaryService;
use App\Features\Members\Services\MemberInputValidator;
use App\Features\Members\Support\EditSession;
use App\Features\Members\Support\RegistrationSession;
use App\Foundation\Session;

function assertRegistrationSame(mixed $expected, mixed $actual, string $message): void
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

function assertRegistrationThrows(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException($message . ' Expected InvalidArgumentException.');
}

$session = new Session();
$session->flush();
$registrationSession = new RegistrationSession($session);
$editSession = new EditSession($session);
$validator = new MemberInputValidator();

// The registration-mode tests do not write activity logs. Avoid opening a DB
// connection while keeping the production service's declared dependency type.
$activityLogReflection = new ReflectionClass(ActivityLogService::class);
$activityLog = $activityLogReflection->newInstanceWithoutConstructor();
$beneficiaries = new BeneficiaryService(
    $registrationSession,
    $editSession,
    $activityLog,
    $validator,
);

try {
    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION VALIDATION RECOVERY TEST\n";
    echo "================================================\n";

    // Telephone values formatted by the contact wizard must pass server validation.
    foreach (['(02) 8123-4567', '0281234567', '123-4567', ''] as $telephone) {
        assertRegistrationSame(
            null,
            $validator->validationErrorForStep('contact', [
                'mobile_number' => '',
                'telephone_number' => $telephone,
                'email_address' => '',
            ]),
            'A valid optional telephone number must be accepted: ' . var_export($telephone, true),
        );
    }
    echo "Formatted and optional telephone values → accepted ✓\n";

    foreach (['(02) ABC-4567', '12345678901'] as $telephone) {
        if ($validator->validationErrorForStep('contact', [
            'mobile_number' => '',
            'telephone_number' => $telephone,
            'email_address' => '',
        ]) === null) {
            throw new RuntimeException(
                'Invalid telephone number must be rejected: ' . var_export($telephone, true)
            );
        }
    }
    echo "Malformed and overlength telephone values → rejected ✓\n";

    assertRegistrationThrows(
        fn() => $validator->validateStep('beneficiaries', [[
            'first_name' => '',
            'last_name' => 'Example',
            'relationship' => 'Sibling',
            'birth_date' => '2000-01-01',
        ]]),
        'Missing beneficiary first name must be rejected.',
    );
    echo "Missing beneficiary first name     → rejected ✓\n";

    assertRegistrationThrows(
        fn() => $validator->validateStep('beneficiaries', [[
            'first_name' => 'Test',
            'last_name' => 'Example',
            'relationship' => '',
            'birth_date' => '2000-01-01',
        ]]),
        'Missing beneficiary relationship must be rejected.',
    );
    echo "Missing beneficiary relationship   → rejected ✓\n";

    $validBeneficiary = [
        'first_name' => 'Jamie',
        'middle_name' => '',
        'last_name' => 'Example',
        'suffix' => '',
        'relationship' => 'Sibling',
        'birth_date' => '2000-01-01',
    ];

    $beneficiaries->add($validBeneficiary);
    assertRegistrationSame(
        [$validBeneficiary],
        $beneficiaries->all(),
        'A valid beneficiary must be stored.',
    );
    echo "Valid beneficiary creation         → stored ✓\n";

    assertRegistrationThrows(
        fn() => $beneficiaries->add([
            'first_name' => '',
            'last_name' => 'Invalid',
            'relationship' => 'Sibling',
            'birth_date' => '2000-01-01',
        ]),
        'Invalid beneficiary creation must be rejected.',
    );
    assertRegistrationSame(
        [$validBeneficiary],
        $beneficiaries->all(),
        'Rejected beneficiary must not mutate the stored list.',
    );
    echo "Invalid beneficiary creation       → rejected without mutation ✓\n";

    assertRegistrationThrows(
        fn() => $beneficiaries->update(0, [
            'first_name' => 'Jamie',
            'last_name' => '',
            'relationship' => 'Sibling',
            'birth_date' => '2000-01-01',
        ]),
        'Invalid beneficiary update must be rejected.',
    );
    assertRegistrationSame(
        [$validBeneficiary],
        $beneficiaries->all(),
        'Rejected beneficiary update must preserve existing data.',
    );
    echo "Invalid beneficiary update         → rejected without mutation ✓\n";

    echo "================================================\n";
    echo "ACES MEMBER REGISTRATION VALIDATION RECOVERY TEST: PASS\n";
    echo "================================================\n";
} finally {
    $session->flush();
    $session->save();
}
