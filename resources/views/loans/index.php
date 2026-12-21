<?php

declare(strict_types=1);

$title = 'Loan Applications';
$loans = $loans ?? [];
$search = (string) ($search ?? '');
$status = (string) ($status ?? '');
$page = (int) ($page ?? 1);
$lastPage = (int) ($lastPage ?? 1);
$total = (int) ($total ?? 0);
$metrics = $metrics ?? ['all' => $total, 'active' => 0, 'under_review' => 0, 'completed' => 0];

$e = static fn (mixed $value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES,
    'UTF-8'
);

$money = static fn (float $value): string => '₱' . number_format(
    $value,
    2,
    '.',
    ','
);

$statuses = [
    '' => 'All loans',
    'Pending' => 'Pending',
    'Under Review' => 'Under Review',
    'Approved' => 'Approved',
    'Rejected' => 'Rejected',
    'Active' => 'Active',
    'Fully Paid' => 'Completed',
    'Overdue' => 'Overdue',
];

$statusDescriptions = [
    '' => 'All loan applications and active loan accounts.',
    'Pending' => 'Applications not yet submitted for review.',
    'Under Review' => 'Applications waiting for an approval decision.',
    'Approved' => 'Applications approved and ready for release.',
    'Rejected' => 'Applications that were rejected.',
    'Active' => 'Loans currently being repaid.',
    'Fully Paid' => 'Loans that have been fully repaid.',
    'Overdue' => 'Active loans with overdue payment periods.',
];

$activeStatusDescription =
    $statusDescriptions[$status]
    ?? 'Review and manage cooperative loans.';


$isAdmin = $authUser?->hasRole('admin');
$isLoanOfficer = $authUser?->hasRole('loan_officer');
$isAccounting = $authUser?->hasRole('accounting');

?>

<div class="loan-list pg">

    <header class="loan-list__header loan-list__header--actions u0">
        <?php if ($isAdmin || $isLoanOfficer): ?>
            <a class="btn btn--primary" href="/loans/create">
                + Create Loan
            </a>
        <?php endif; ?>
    </header>

    <section class="loan-list__metrics" aria-label="Loan portfolio overview">
        <?php
        $metricCards = [
            ['label' => 'All Loans', 'value' => (int) ($metrics['all'] ?? 0), 'status' => '', 'key' => 'all'],
            ['label' => 'Active', 'value' => (int) ($metrics['active'] ?? 0), 'status' => 'Active', 'key' => 'active'],
            ['label' => 'Under Review', 'value' => (int) ($metrics['under_review'] ?? 0), 'status' => 'Under Review', 'key' => 'under_review'],
            ['label' => 'Completed', 'value' => (int) ($metrics['completed'] ?? 0), 'status' => 'Fully Paid', 'key' => 'completed'],
        ];
        ?>
        <?php foreach ($metricCards as $metric): ?>
            <a
                class="card loan-list__metric<?= $status === $metric['status'] ? ' is-selected' : '' ?>"
                href="/loans<?= $metric['status'] !== '' ? '?status=' . urlencode($metric['status']) : '' ?>"
                <?= $status === $metric['status'] ? 'aria-current="page"' : '' ?>>
                <span class="loan-list__metric-label"><?= $e($metric['label']) ?></span>
                <strong class="loan-list__metric-value"><?= number_format($metric['value']) ?></strong>
                <span class="loan-list__metric-link">View loans <span aria-hidden="true">→</span></span>
            </a>
        <?php endforeach; ?>
    </section>

    <section class="card c-table-card loan-list__workspace">

        <section class="loan-list__filters u1">

        <form method="GET" action="/loans" class="loan-list__filter-form" data-live-search-form data-live-search-server="true">

            <div class="form-group">
                <label class="form-label" for="loan-search">Search</label>
                <input
                    id="loan-search"
                    name="search"
                    class="input"
                    type="search"
                    value="<?= $e($search) ?>"
                    data-live-search
                    data-live-search-target=".loan-list__results"
                    placeholder="Loan ID, member, or loan type">
            </div>

            <div class="form-group">
                <label class="form-label" for="loan-status">Status</label>
                <select id="loan-status" name="status" class="input">
                    <?php foreach ($statuses as $value => $label): ?>
                        <option
                            value="<?= $e($value) ?>"
                            <?= $status === $value ? 'selected' : '' ?>>
                            <?= $e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="loan-list__filter-actions">

                <noscript><button type="submit" class="btn btn--secondary">Apply Filters</button></noscript>

                <?php if ($search !== '' || $status !== ''): ?>

                    <a
                        href="/loans"
                        class="loan-list__clear-filter">
                        Clear
                    </a>

                <?php endif; ?>

            </div>
            <p class="live-search__status" data-live-search-status role="status" aria-live="polite" aria-atomic="true" hidden></p>

        </form>

        <div class="loan-list__summary">

            <strong>
                <?= number_format($total) ?>
                <?= $status === 'Overdue'
                    ? 'overdue loans'
                    : ($status === 'Active'
                        ? 'active loans'
                        : ($status === 'Fully Paid'
                            ? 'completed loans'
                            : ($status === ''
                                ? 'loans in total'
                                : 'applications'))) ?>
            </strong>

            <span class="loan-list__summary-hint">
                <?= $e($activeStatusDescription) ?>
            </span>

        </div>

        </section>

    <div class="loan-list__results">

        <?php if ($loans === []): ?>

            <div class="loan-list__empty">
                <h2><?= $search !== '' || $status !== '' ? 'No matching loans found' : 'No loans yet' ?></h2>
                <p>
                    <?= $search !== '' || $status !== '' ? 'Try clearing your search or choosing another status.' : 'Create a loan application to get started.' ?>
                </p>
            </div>

        <?php else: ?>

            <div class="loan-list__table-wrap">
                <table class="c-table table loan-list__table">
                    <thead>
                        <tr>
                            <th scope="col">Loan</th>
                            <th scope="col">Member</th>
                            <th scope="col">Loan Type</th>
                            <th scope="col">Principal</th>
                            <th scope="col">Created</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="loan-list__action-column">
                                Action
                            </th>
                        </tr>
                    </thead>

                    <tbody id="loans-table-body">
                        <?php foreach ($loans as $loan): ?>

                            <tr data-live-search-item="true">
                                <td>
                                    <strong>
                                        #<?= (int) ($loan['id'] ?? 0) ?>
                                    </strong>
                                </td>

                                <td>
                                    <div class="loan-list__member">
                                        <strong>
                                            <?= $e($loan['member_name'] ?? '-' ) ?>
                                        </strong>
                                        <span>
                                            Member #<?= $e($loan['member_number'] ?? '-' ) ?>
                                        </span>
                                    </div>
                                </td>

                                <td><?= $e($loan['loan_type'] ?? '-' ) ?></td>

                                <td class="table__numeric">
                                    <?= $money((float) ($loan['principal_amount'] ?? 0)) ?>
                                </td>

                                <td><?= $e($loan['created_at'] ?? '-' ) ?></td>

                                <td>

                                    <span class="badge">
                                        <?= $status === 'Overdue'
                                            ? 'Overdue'
                                            : $e(($loan['loan_status'] ?? '') === 'Active'
                                                ? 'Active'
                                                : ((($loan['loan_status'] ?? '') === 'Fully Paid')
                                                    ? 'Completed'
                                                    : ($loan['application_status'] ?? '-'))) ?>
                                    </span>

                                    <?php if ($status === 'Overdue'): ?>

                                        <div class="loan-list__status-detail">
                                            Active loan with overdue payment period
                                        </div>

                                    <?php endif; ?>

                                </td>

                                <td class="loan-list__action-column table__row-action">

                                    <?php
                                    $loanId = (int) ($loan['id'] ?? 0);
                                    $applicationStatus =
                                        (string) ($loan['application_status'] ?? '');
                                    $loanLifecycleStatus =
                                        (string) ($loan['loan_status'] ?? '');

                                    $actionLabel = match (true) {
                                        $status === 'Overdue' => 'View Loan',
                                        $applicationStatus === 'Under Review'
                                            && ($isAdmin || $isLoanOfficer) => 'Review',
                                        $applicationStatus === 'Pending'
                                            && ($isAdmin || $isLoanOfficer) => 'Review',
                                        $applicationStatus === 'Approved'
                                            && $loanLifecycleStatus === ''
                                            && ($isAdmin || $isAccounting) => 'Release',
                                        $loanLifecycleStatus === 'Active' => 'Manage',
                                        default => 'View Loan',
                                    };
                                    ?>

                                    <a
                                        class="btn btn--secondary btn--sm"
                                        href="/loans/<?= $loanId ?>/show"
                                        aria-label="<?= $e($actionLabel . ' loan #' . $loanId) ?>">
                                        <?= $e($actionLabel) ?>
                                    </a>

                                </td>
                            </tr>

                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

    </div>

    <?php if ($total > 0 || $lastPage > 1): ?>

    <div class="members__footer">

        <?php
        $from = $total > 0
            ? (($page - 1) * 25) + 1
            : 0;

        $to = $total > 0
            ? min($page * 25, $total)
            : 0;
        ?>

        <?php if ($total > 0): ?>
            <span class="members__result-count loan-list__result-range">
                Showing
                <?= number_format($from) ?>
                –
                <?= number_format($to) ?>
                of
                <?= number_format($total) ?>
                <?= $status === 'Overdue'
                    ? 'overdue loans'
                    : 'loan applications' ?>
            </span>
        <?php endif; ?>

        <?php if ($lastPage > 1): ?>

            <nav
                class="members__pagination"
                aria-label="Loan pagination">

                <?php if ($page > 1): ?>

                    <a
                        class="members__pagination-button"
                        href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>">
                        Previous
                    </a>

                <?php else: ?>

                    <span class="members__pagination-button is-disabled">
                        Previous
                    </span>

                <?php endif; ?>

                <div class="members__pagination-pages">

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($lastPage, $page + 2);
                    ?>

                    <?php if ($startPage > 1): ?>

                        <a
                            class="members__page-number"
                            href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>&page=1">
                            1
                        </a>

                        <?php if ($startPage > 2): ?>
                            <span class="members__pagination-ellipsis">…</span>
                        <?php endif; ?>

                    <?php endif; ?>

                    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>

                        <?php if ($p === $page): ?>

                            <span
                                class="members__page-number is-current"
                                aria-current="page">
                                <?= $p ?>
                            </span>

                        <?php else: ?>

                            <a
                                class="members__page-number"
                                href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>&page=<?= $p ?>">
                                <?= $p ?>
                            </a>

                        <?php endif; ?>

                    <?php endfor; ?>

                    <?php if ($endPage < $lastPage): ?>

                        <?php if ($endPage < $lastPage - 1): ?>
                            <span class="members__pagination-ellipsis">…</span>
                        <?php endif; ?>

                        <a
                            class="members__page-number"
                            href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>&page=<?= $lastPage ?>">
                            <?= $lastPage ?>
                        </a>

                    <?php endif; ?>

                </div>

                <?php if ($page < $lastPage): ?>

                    <a
                        class="members__pagination-button"
                        href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>&page=<?= $page + 1 ?>">
                        Next
                    </a>

                <?php else: ?>

                    <span class="members__pagination-button is-disabled">
                        Next
                    </span>

                <?php endif; ?>

            </nav>

        <?php endif; ?>

    </div>

    <?php endif; ?>

    </section>

</div>
