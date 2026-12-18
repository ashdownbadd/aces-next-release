<?php

declare(strict_types=1);

namespace App\Console\Migrations;

use PDO;
use RuntimeException;

final class AddManualLoanResidualPrincipal extends Migration
{
    public function up(PDO $pdo): void
    {
        // Preflight every affected loan before executing any DDL. MySQL DDL
        // auto-commits, so invalid financial data must fail before schema changes.
        $rows = $pdo->query("SELECT l.id, l.principal_amount, COALESCE(SUM(a.principal), 0) AS scheduled_principal
            FROM loans l
            LEFT JOIN loan_amortizations a ON a.loan_id = l.id
            WHERE l.amortization_type = 'Manual'
              AND l.loan_status IN ('Active', 'Fully Paid')
            GROUP BY l.id, l.principal_amount")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $difference = round((float) $row['principal_amount'] - (float) $row['scheduled_principal'], 2);
            if ($difference < -0.01) {
                throw new RuntimeException(sprintf(
                    'Cannot backfill Manual loan #%d: scheduled principal exceeds original principal by ₱%s.',
                    (int) $row['id'], number_format(abs($difference), 2),
                ));
            }
        }

        if (!$this->columnExists($pdo, 'loans', 'residual_principal')) {
            $pdo->exec("ALTER TABLE loans ADD COLUMN residual_principal DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER principal_amount");
        }

        $pdo->exec("ALTER TABLE loan_payment_allocations MODIFY amortization_id INT UNSIGNED NULL");
        $pdo->exec("ALTER TABLE loan_payment_allocations MODIFY allocation_type ENUM('Penalty','Interest','Principal','Residual Principal') NOT NULL");

        // Per-loan progress markers make a retry safe if the process stops
        // after DDL or partway through the backfill. Never recompute a balance
        // already processed: it may since have been reduced by real payments.
        $pdo->exec("CREATE TABLE IF NOT EXISTS manual_loan_residual_migration_state (
            migration_key VARCHAR(64) NOT NULL,
            loan_id INT UNSIGNED NOT NULL DEFAULT 0,
            processed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (migration_key, loan_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $markerExists = $pdo->prepare("SELECT COUNT(*) FROM manual_loan_residual_migration_state WHERE migration_key = 'backfill' AND loan_id = :loan_id");
        $markProcessed = $pdo->prepare("INSERT IGNORE INTO manual_loan_residual_migration_state (migration_key, loan_id) VALUES ('backfill', :loan_id)");
        $update = $pdo->prepare("UPDATE loans SET residual_principal = :residual,
            fully_paid_at = CASE WHEN loan_status = 'Fully Paid' AND :residual_time > 0.005 THEN NULL ELSE fully_paid_at END,
            loan_status = CASE WHEN loan_status = 'Fully Paid' AND :residual_status > 0.005 THEN 'Active' ELSE loan_status END
            WHERE id = :id");

        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                $loanId = (int) $row['id'];
                $markerExists->execute(['loan_id' => $loanId]);
                if ((int) $markerExists->fetchColumn() === 1) {
                    continue;
                }

                $difference = round((float) $row['principal_amount'] - (float) $row['scheduled_principal'], 2);
                $residual = abs($difference) <= 0.01 ? 0.00 : max(0.00, $difference);
                $update->execute([
                    'id' => $loanId,
                    'residual' => $residual,
                    'residual_status' => $residual,
                    'residual_time' => $residual,
                ]);
                $markProcessed->execute(['loan_id' => $loanId]);
            }

            // loan_id=0 is the completion sentinel; real loan IDs are positive.
            $markProcessed->execute(['loan_id' => 0]);
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function down(PDO $pdo): void
    {
        // Deliberately non-destructive: dropping this column would destroy
        // residual balances and allocation history.
        throw new RuntimeException('This financial migration is intentionally irreversible.');
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column');
        $statement->execute(['table' => $table, 'column' => $column]);
        return (int) $statement->fetchColumn() > 0;
    }
}
