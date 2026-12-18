<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 3) . '/bootstrap/app.php';

use App\Features\Ledger\Repositories\JournalVoucherRepository;
use App\Foundation\Database;

$repository = $app->container()->get(JournalVoucherRepository::class);

$database = $app->container()->get(Database::class);
$pdo = $database->connection();

$voucherId = (int) $pdo->query(
    'SELECT id FROM journal_vouchers ORDER BY id DESC LIMIT 1'
)->fetchColumn();

if ($voucherId <= 0) {
    throw new RuntimeException(
        'No Journal Voucher exists for detail metadata testing.'
    );
}

$voucher = $repository->find($voucherId);

if ($voucher === null) {
    throw new RuntimeException('Voucher detail could not be loaded.');
}

foreach (
    [
        'created_by_username',
        'approved_by_username',
        'posted_by_username',
        'created_by_full_name',
        'approved_by_full_name',
        'posted_by_full_name',
        'created_at',
        'approved_at',
        'posted_at',
        'reversal_of_voucher_id',
    ] as $field
) {
    if (!array_key_exists($field, $voucher)) {
        throw new RuntimeException(
            "Voucher detail missing field: {$field}"
        );
    }
}

$actorFields = [
    'created_by' => [
        'Created By',
        'created_by_username',
        'created_by_full_name',
    ],
    'approved_by' => [
        'Approved By',
        'approved_by_username',
        'approved_by_full_name',
    ],
    'posted_by' => [
        'Posted By',
        'posted_by_username',
        'posted_by_full_name',
    ],
];

foreach ($actorFields as $idField => [$label, $usernameField, $fullNameField]) {
    if ((int) ($voucher[$idField] ?? 0) <= 0) {
        continue;
    }

    if (trim((string) ($voucher[$usernameField] ?? '')) === '') {
        throw new RuntimeException(
            "{$label} should resolve to the user username."
        );
    }

    if (trim((string) ($voucher[$fullNameField] ?? '')) === '') {
        throw new RuntimeException(
            "{$label} should resolve to the user full name."
        );
    }
}

echo PHP_EOL;
echo "================================================" . PHP_EOL;
echo "ACES LEDGER VOUCHER DETAIL TEST: PASS" . PHP_EOL;
echo "================================================" . PHP_EOL;
echo "Created By metadata resolved           ✓" . PHP_EOL;
echo "Created By full name resolved          ✓" . PHP_EOL;
echo "Approval metadata fields present       ✓" . PHP_EOL;
echo "Posting metadata fields present        ✓" . PHP_EOL;
echo "Reversal link field present             ✓" . PHP_EOL;
echo "================================================" . PHP_EOL;
