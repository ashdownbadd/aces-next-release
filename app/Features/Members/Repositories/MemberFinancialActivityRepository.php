<?php

declare(strict_types=1);

namespace App\Features\Members\Repositories;

use App\Foundation\Repository;
use PDO;

/**
 * Reads posted accounting entries explicitly associated with a member.
 * This is an audit view of journal lines, not a balance calculator.
 */
final class MemberFinancialActivityRepository extends Repository
{
    /** @return array<int, array<string, mixed>> */
    public function forMember(int $memberId, int $limit = 10, int $offset = 0): array
    {
        $statement = $this->connection()->prepare(
            "SELECT
                jl.id AS line_id,
                jv.id AS voucher_id,
                jv.reference_number,
                jv.transaction_date,
                jv.particulars,
                jv.source_type,
                jv.source_id,
                a.account_code,
                a.account_name,
                jl.line_description,
                jl.debit,
                jl.credit,
                jl.loan_id
            FROM journal_lines AS jl
            INNER JOIN journal_vouchers AS jv
                ON jv.id = jl.journal_voucher_id
            INNER JOIN accounts AS a
                ON a.id = jl.account_id
            WHERE jl.member_id = :member_id
              AND jv.status = 'Posted'
            ORDER BY jv.transaction_date DESC, jv.id DESC, jl.id DESC
            LIMIT :limit OFFSET :offset"
        );

        $statement->bindValue(':member_id', $memberId, PDO::PARAM_INT);
        $statement->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countForMember(int $memberId): int
    {
        $statement = $this->connection()->prepare(
            "SELECT COUNT(*)
            FROM journal_lines AS jl
            INNER JOIN journal_vouchers AS jv
                ON jv.id = jl.journal_voucher_id
            WHERE jl.member_id = :member_id
              AND jv.status = 'Posted'"
        );

        $statement->execute(['member_id' => $memberId]);

        return (int) $statement->fetchColumn();
    }
}
