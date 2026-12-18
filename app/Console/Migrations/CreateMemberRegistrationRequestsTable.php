<?php

declare(strict_types=1);

namespace App\Console\Migrations;

use PDO;

final class CreateMemberRegistrationRequestsTable extends Migration
{
    public function up(PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS member_registration_requests (
                idempotency_key CHAR(64) NOT NULL,
                member_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (idempotency_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $indexes = $pdo->query(
            "SHOW INDEX FROM member_registration_requests
             WHERE Key_name = 'uq_member_registration_request_member'"
        )->fetchAll();

        if ($indexes === []) {
            $pdo->exec(
                'ALTER TABLE member_registration_requests
                 ADD UNIQUE KEY uq_member_registration_request_member (member_id)'
            );
        }

        $foreignKey = $pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.referential_constraints
             WHERE constraint_schema = DATABASE()
               AND table_name = :table
               AND constraint_name = :constraint'
        );
        $foreignKey->execute([
            'table' => 'member_registration_requests',
            'constraint' => 'fk_member_registration_request_member',
        ]);

        if ((int) $foreignKey->fetchColumn() === 0) {
            $pdo->exec(
                'ALTER TABLE member_registration_requests
                 ADD CONSTRAINT fk_member_registration_request_member
                 FOREIGN KEY (member_id) REFERENCES members(id)
                 ON DELETE CASCADE'
            );
        }
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS member_registration_requests');
    }
}
