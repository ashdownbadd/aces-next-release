<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use App\Features\Members\Controllers\MembersController;

function assertRegistrationStep(string $expected, string $message, ReflectionMethod $mapper): void
{
    $controller = (new ReflectionClass(MembersController::class))->newInstanceWithoutConstructor();
    $actual = $mapper->invoke($controller, $message);

    if ($actual !== $expected) {
        throw new RuntimeException(sprintf(
            'Expected message "%s" to map to "%s", got "%s".',
            $message,
            $expected,
            (string) $actual,
        ));
    }
}

$mapper = new ReflectionMethod(MembersController::class, 'registrationStepForValidationMessage');
$mapper->setAccessible(true);

$cases = [
    ['membership', 'Membership date is required.'],
    ['personal', 'First name is required.'],
    ['beneficiaries', 'Beneficiary birth date is required.'],
    ['contact', 'Email address is invalid.'],
    ['address', 'City / municipality is required.'],
    ['livelihood', 'Monthly income must be numeric.'],
    ['education', 'Educational attainment is required.'],
    ['beneficiaries', 'Beneficiary relationship is required.'],
    ['review', 'Unclassified registration validation error.'],
];

foreach ($cases as [$expected, $message]) {
    assertRegistrationStep($expected, $message, $mapper);
    echo sprintf("%-15s → %s ✓\n", $expected, $message);
}

echo "ACES MEMBER REGISTRATION STEP RECOVERY UNIT TEST: PASS\n";
