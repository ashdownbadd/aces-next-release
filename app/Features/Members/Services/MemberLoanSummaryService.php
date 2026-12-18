<?php

declare(strict_types=1);

namespace App\Features\Members\Services;

use App\Features\Loans\Repositories\LoanPaymentRepository;
use App\Features\Loans\Services\LoanService;

final class MemberLoanSummaryService
{
    public function __construct(
        private readonly LoanService $loanService,
        private readonly LoanPaymentRepository $payments,
    ) {}

    /**
     * Build a member-scoped summary from the loan schedules and payment records.
     * Reversed payments are excluded from all payment totals.
     *
     * @return array{loans: array<int, array<string, mixed>>, active_loan_count: int, total_outstanding: float, total_paid: float, payment_count: int}
     */
    public function forMember(int $memberId): array
    {
        $loans = $this->loanService->forMember($memberId);

        $activeLoanCount = 0;
        $totalOutstanding = 0.0;
        $totalPaid = 0.0;
        $paymentCount = 0;

        foreach ($loans as &$loan) {
            $loanId = (int) ($loan['id'] ?? 0);
            $outstanding = 0.0;
            $paidForLoan = 0.0;
            $paymentsForLoan = 0;

            if ($loanId > 0) {
                foreach ($this->payments->amortizations($loanId) as $row) {
                    $outstanding += (float) ($row['rem_principal'] ?? 0)
                        + (float) ($row['rem_interest'] ?? 0)
                        + (float) ($row['rem_penalty'] ?? 0);
                }

                foreach ($this->payments->paymentsForLoan($loanId) as $payment) {
                    if (($payment['reversed_at'] ?? null) !== null) {
                        continue;
                    }

                    $paidForLoan += (float) ($payment['amount_paid'] ?? 0);
                    $paymentsForLoan++;
                }
            }

            $outstanding = round(max(0.0, $outstanding), 2);
            $paidForLoan = round($paidForLoan, 2);

            $loan['outstanding_balance'] = $outstanding;
            $loan['total_paid'] = $paidForLoan;
            $loan['payment_count'] = $paymentsForLoan;

            if (($loan['loan_status'] ?? null) === 'Active') {
                $activeLoanCount++;
                $totalOutstanding += $outstanding;
            }

            $totalPaid += $paidForLoan;
            $paymentCount += $paymentsForLoan;
        }
        unset($loan);

        return [
            'loans' => $loans,
            'active_loan_count' => $activeLoanCount,
            'total_outstanding' => round($totalOutstanding, 2),
            'total_paid' => round($totalPaid, 2),
            'payment_count' => $paymentCount,
        ];
    }
}
