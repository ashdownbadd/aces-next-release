<?php

declare(strict_types=1);

$member = $member ?? [];

$beneficiaries = $member['beneficiaries'] ?? [];
$loans = $loans ?? [];
$loanSummary = $loanSummary ?? [];
$financialActivity = $financialActivity ?? [];
$activityCount = (int) ($activityCount ?? count($financialActivity));
$activityCurrentPage = max(1, (int) ($activityCurrentPage ?? 1));
$activityTotalPages = max(1, (int) ($activityTotalPages ?? 1));

$successMessage = $successMessage ?? null;
$errorMessage = $errorMessage ?? null;

$fullName = trim(
    implode(
        ' ',
        array_filter([
            $member['first_name'] ?? '',
            $member['middle_name'] ?? '',
            $member['last_name'] ?? '',
            $member['suffix'] ?? '',
        ]),
    ),
);

$display = static function (
    mixed $value,
): string {
    if ($value === null || $value === '') {
        return '—';
    }

    return htmlspecialchars((string) $value);
};

$formatDate = static function (
    mixed $value,
): string {
    if ($value === null || $value === '') {
        return '—';
    }

    $timestamp = strtotime((string) $value);

    if ($timestamp === false) {
        return '—';
    }

    return htmlspecialchars(
        date('F j, Y', $timestamp),
    );
};

$formatMoney = static function (
    mixed $value,
): string {
    if ($value === null || $value === '') {
        return '—';
    }

    return '₱' . number_format(
        (float) $value,
        2,
    );
};

$formatLabel = static function (
    mixed $value,
): string {
    if ($value === null || $value === '') {
        return '—';
    }

    $value = str_replace(
        '_',
        ' ',
        (string) $value,
    );

    return htmlspecialchars(
        ucwords($value),
    );
};

$status = strtolower(
    (string) ($member['status'] ?? ''),
);

$statusLabel = $formatLabel(
    $member['status'] ?? null,
);

$memberId = (int) ($member['id'] ?? 0);
?>

<div class="member-profile">

    <header class="member-profile__header">

        <div class="member-profile__header-main">

            <a
                href="/members"
                class="member-profile__back">
                <svg
                    viewBox="0 0 24 24"
                    aria-hidden="true">
                    <path d="M15 6 9 12l6 6" />
                </svg>
                <span>Back to Members</span>
            </a>

            <div class="member-profile__identity">

                <div class="member-profile__avatar" aria-hidden="true">
                    <?= htmlspecialchars(
                        strtoupper(
                            substr(
                                $fullName !== ''
                                    ? $fullName
                                    : 'Member',
                                0,
                                1,
                            ),
                        ),
                    ) ?>
                </div>

                <div>
                    <h1 class="member-profile__title">
                        <?= $display(
                            $fullName !== ''
                                ? $fullName
                                : 'Member Profile',
                        ) ?>
                    </h1>

                    <div class="member-profile__meta">
                        <span>
                            Member No.
                            <strong>
                                <?= $display(
                                    $member['member_number'] ?? null,
                                ) ?>
                            </strong>
                        </span>

                        <span
                            class="member-profile__status member-profile__status--<?= htmlspecialchars(
                                $status !== '' ? $status : 'unknown',
                            ) ?>">
                            <span
                                class="member-profile__status-dot"
                                aria-hidden="true"></span>
                            <?= $statusLabel ?>
                        </span>
                    </div>
                </div>

            </div>

        </div>

        <a
            href="/members/<?= $memberId ?>/edit"
            class="btn btn--primary">
            Edit Member
        </a>

    </header>

    <?php if ($successMessage !== null): ?>
        <div class="alert alert--success member-profile__alert" role="status" aria-live="polite">
            <div class="alert__title">Member Update Successful</div>
            <div class="alert__body">
                <?= htmlspecialchars($successMessage) ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== null): ?>
        <div class="alert alert--danger member-profile__alert" role="alert">
            <div class="alert__title">Action Required</div>
            <div class="alert__body">
                <?= htmlspecialchars($errorMessage) ?>
            </div>
        </div>
    <?php endif; ?>

    <section class="member-profile__summary">

        <article class="member-profile__card member-profile__card--membership">

            <div class="member-profile__card-head">
                <div>
<h2>Membership Details</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M7 4h10v16H7zM9.5 8h5M9.5 12h5M9.5 16h3" />
                    </svg>
                </span>
            </div>

            <div class="member-profile__data-grid member-profile__data-grid--3">

                <div class="member-profile__data">
                    <span class="member-profile__label">Member Number</span>
                    <strong>
                        <?= $display($member['member_number'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Membership Type</span>
                    <strong>
                        <?= $formatLabel($member['membership_type'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Membership Date</span>
                    <strong>
                        <?= $formatDate($member['membership_date'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Current Status</span>
                    <strong>
                        <?= $statusLabel ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Lifecycle</span>
                    <strong>
                        <?= $status === 'active'
                            ? 'Active member'
                            : ($status === 'inactive'
                                ? 'Inactive member'
                                : ($status === 'pending'
                                    ? 'Awaiting approval'
                                    : 'Status managed')) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Member ID</span>
                    <strong>
                        #<?= $memberId ?>
                    </strong>
                </div>

            </div>

        </article>

        <aside class="member-profile__card member-profile__card--status">

            <div class="member-profile__card-head">
                <div>
<h2>Member Status</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 3v4M5.6 5.6l2.8 2.8M3 12h4M5.6 18.4l2.8-2.8M12 17v4M18.4 18.4l-2.8-2.8M17 12h4M18.4 5.6l-2.8 2.8" />
                        <circle cx="12" cy="12" r="3" />
                    </svg>
                </span>
            </div>

            <p class="member-profile__status-copy">
                Manage this member's lifecycle status without leaving
                the profile.
            </p>

            <div class="member-profile__status-actions">

                <?php if (($member['status'] ?? '') === 'Pending'): ?>

                    <form
                        method="POST"
                        action="/members/<?= $memberId ?>/status"
                        data-critical-confirmation
                        data-confirm-title="Approve member?"
                        data-confirm-message="Approve <?= htmlspecialchars($fullName !== '' ? $fullName : 'this member', ENT_QUOTES) ?>? The member will become Active."
                        data-confirm-label="Approve">

    <?= $view->csrfField() ?>

                        <input
                            type="hidden"
                            name="status"
                            value="Active">

                        <button
                            type="submit"
                            class="btn btn--primary">
                            Approve
                        </button>

                    </form>



                <?php elseif (($member['status'] ?? '') === 'Active'): ?>

                    <form
                        method="POST"
                        action="/members/<?= $memberId ?>/status"
                        data-critical-confirmation
                        data-confirm-title="Deactivate member?"
                        data-confirm-message="Deactivate <?= htmlspecialchars($fullName !== '' ? $fullName : 'this member', ENT_QUOTES) ?>?"
                        data-confirm-label="Deactivate">

    <?= $view->csrfField() ?>

                        <input
                            type="hidden"
                            name="status"
                            value="Inactive">

                        <button
                            type="submit"
                            class="btn btn--outline">
                            Deactivate
                        </button>

                    </form>

                <?php elseif (($member['status'] ?? '') === 'Inactive'): ?>

                    <form
                        method="POST"
                        action="/members/<?= $memberId ?>/status"
                        data-critical-confirmation
                        data-confirm-title="Reactivate member?"
                        data-confirm-message="Reactivate <?= htmlspecialchars($fullName !== '' ? $fullName : 'this member', ENT_QUOTES) ?>? The member will become Active."
                        data-confirm-label="Reactivate">

    <?= $view->csrfField() ?>

                        <input
                            type="hidden"
                            name="status"
                            value="Active">

                        <button
                            type="submit"
                            class="btn btn--primary">
                            Reactivate
                        </button>

                    </form>

                <?php else: ?>

                    <span class="member-profile__status-note">
                        No status transition is currently available.
                    </span>

                <?php endif; ?>

            </div>

        </aside>

    </section>

    <div class="member-profile__grid">

        <section class="member-profile__card member-profile__card--personal">

            <div class="member-profile__card-head">
                <div>
<h2>Personal Information</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="8" r="3" />
                        <path d="M5 20a7 7 0 0 1 14 0" />
                    </svg>
                </span>
            </div>

            <div class="member-profile__data-grid member-profile__data-grid--3">

                <div class="member-profile__data">
                    <span class="member-profile__label">First Name</span>
                    <strong><?= $display($member['first_name'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Middle Name</span>
                    <strong><?= $display($member['middle_name'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Last Name</span>
                    <strong><?= $display($member['last_name'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Suffix</span>
                    <strong><?= $display($member['suffix'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Birth Date</span>
                    <strong><?= $formatDate($member['birth_date'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Birth Place</span>
                    <strong><?= $display($member['birth_place'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Sex</span>
                    <strong><?= $formatLabel($member['sex'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Civil Status</span>
                    <strong><?= $formatLabel($member['civil_status'] ?? null) ?></strong>
                </div>

            </div>

        </section>

        <section class="member-profile__card member-profile__card--contact">

            <div class="member-profile__card-head">
                <div>
<h2>Contact Information</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M6 4h3l2 5-2 1.5a14 14 0 0 0 4.5 4.5L15 13l5 2v3c0 1-1 2-2 2C10.3 20 4 13.7 4 6c0-1 1-2 2-2Z" />
                    </svg>
                </span>
            </div>

            <div class="member-profile__data-stack">

                <div class="member-profile__data">
                    <span class="member-profile__label">Mobile Number</span>
                    <strong><?= $display($member['mobile_number'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Telephone Number</span>
                    <strong><?= $display($member['telephone_number'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Email Address</span>
                    <strong><?= $display($member['email_address'] ?? null) ?></strong>
                </div>

            </div>

        </section>

        <section class="member-profile__card member-profile__card--address">

            <div class="member-profile__card-head">
                <div>
<h2>Address</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 21s7-6.3 7-11a7 7 0 1 0-14 0c0 4.7 7 11 7 11Z" />
                        <circle cx="12" cy="10" r="2.5" />
                    </svg>
                </span>
            </div>

            <div class="member-profile__data-grid member-profile__data-grid--3">

                <div class="member-profile__data">
                    <span class="member-profile__label">House Number</span>
                    <strong><?= $display($member['house_number'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Street</span>
                    <strong><?= $display($member['street'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Barangay</span>
                    <strong><?= $display($member['barangay'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">City</span>
                    <strong><?= $display($member['city'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Province</span>
                    <strong><?= $display($member['province'] ?? null) ?></strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">ZIP Code</span>
                    <strong><?= $display($member['zip_code'] ?? null) ?></strong>
                </div>

            </div>

        </section>

        <section class="member-profile__card member-profile__card--livelihood">

            <div class="member-profile__card-head">
                <div>
<h2>Livelihood</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M4 7h16v12H4zM8 7V5h8v2M8 12h8" />
                    </svg>
                </span>
            </div>

            <div class="member-profile__data-stack">

                <div class="member-profile__data">
                    <span class="member-profile__label">Employment Status</span>
                    <strong>
                        <?= $formatLabel($member['employment_status'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Occupation</span>
                    <strong>
                        <?= $display($member['occupation'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Employer / Business</span>
                    <strong>
                        <?= $display($member['employer'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">Monthly Income</span>
                    <strong>
                        <?= $formatMoney($member['monthly_income'] ?? null) ?>
                    </strong>
                </div>

            </div>

        </section>

        <section class="member-profile__card member-profile__card--education">

            <div class="member-profile__card-head">
                <div>
<h2>Education</h2>
                </div>

                <span class="member-profile__card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="m4 10 8-4 8 4-8 4-8-4Zm4 3v4c2.4 1.5 5.6 1.5 8 0v-4" />
                    </svg>
                </span>
            </div>

            <div class="member-profile__data-stack">

                <div class="member-profile__data">
                    <span class="member-profile__label">
                        Highest Educational Attainment
                    </span>

                    <strong>
                        <?= $formatLabel(
                            $member['highest_educational_attainment']
                                ?? null,
                        ) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">
                        School Attended
                    </span>

                    <strong>
                        <?= $display($member['school_name'] ?? null) ?>
                    </strong>
                </div>

                <div class="member-profile__data">
                    <span class="member-profile__label">
                        Graduation Year
                    </span>

                    <strong>
                        <?= $display($member['graduation_year'] ?? null) ?>
                    </strong>
                </div>

            </div>

        </section>

        <section class="member-profile__card member-profile__card--beneficiaries">

            <div class="member-profile__card-head">

                <div>
<h2>Beneficiaries</h2>
                </div>

                <?php if ($beneficiaries !== []): ?>

                    <span class="member-profile__count">
                        <?= count($beneficiaries) ?>
                        <?= count($beneficiaries) === 1
                            ? 'Beneficiary'
                            : 'Beneficiaries' ?>
                    </span>

                <?php endif; ?>

            </div>

            <?php if ($beneficiaries === []): ?>

                <p class="member-profile__empty">
                    No beneficiaries registered.
                </p>

            <?php else: ?>

                <div class="member-profile__beneficiary-table">

                    <table class="table">

                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Relationship</th>
                                <th>Birth Date</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach (
                                $beneficiaries
                                as $beneficiary
                            ): ?>

                                <?php

                                $beneficiaryName = trim(
                                    implode(
                                        ' ',
                                        array_filter([
                                            $beneficiary['first_name'] ?? '',
                                            $beneficiary['middle_name'] ?? '',
                                            $beneficiary['last_name'] ?? '',
                                            $beneficiary['suffix'] ?? '',
                                        ]),
                                    ),
                                );

                                ?>

                                <tr>

                                    <td>
                                        <?= $display(
                                            $beneficiaryName !== ''
                                                ? $beneficiaryName
                                                : null,
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= $formatLabel(
                                            $beneficiary['relationship']
                                                ?? null,
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= $formatDate(
                                            $beneficiary['birth_date']
                                                ?? null,
                                        ) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    </div>

    <section class="member-profile__card member-profile__card--loans">

        <div class="member-profile__card-head">

            <div>
<h2>Loans</h2>
            </div>

            <span class="member-profile__count">
                <?= count($loans) ?>
                <?= count($loans) === 1 ? 'Loan' : 'Loans' ?>
            </span>

        </div>

        <div class="member-profile__loan-metrics" aria-label="Member loan and repayment summary">
            <article class="member-profile__loan-metric">
                <span class="member-profile__label">Active Loans</span>
                <strong><?= (int) ($loanSummary['active_loan_count'] ?? 0) ?></strong>
            </article>
            <article class="member-profile__loan-metric">
                <span class="member-profile__label">Outstanding Balance</span>
                <strong><?= $formatMoney($loanSummary['total_outstanding'] ?? 0) ?></strong>
            </article>
            <article class="member-profile__loan-metric">
                <span class="member-profile__label">Payments Received</span>
                <strong><?= $formatMoney($loanSummary['total_paid'] ?? 0) ?></strong>
                <span class="member-profile__metric-note">
                    <?= (int) ($loanSummary['payment_count'] ?? 0) ?> posted payments
                </span>
            </article>
        </div>

        <?php if ($loans === []): ?>

            <p class="member-profile__empty">
                No loans recorded for this member.
            </p>

        <?php else: ?>

            <div class="member-profile__beneficiary-table">

                <table class="table">

                    <thead>
                        <tr>
                            <th>Loan</th>
                            <th>Type</th>
                            <th>Principal</th>
                            <th>Outstanding</th>
                            <th>Paid to Date</th>
                            <th>Application</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($loans as $loan): ?>

                            <tr>

                                <td>
                                    #<?= (int) ($loan['id'] ?? 0) ?>
                                </td>

                                <td>
                                    <?= $formatLabel(
                                        $loan['loan_type'] ?? null,
                                    ) ?>
                                </td>

                                <td>
                                    <?= $formatMoney(
                                        $loan['principal_amount'] ?? null,
                                    ) ?>
                                </td>

                                <td>
                                    <?= $formatMoney(
                                        $loan['outstanding_balance'] ?? 0,
                                    ) ?>
                                </td>

                                <td>
                                    <?= $formatMoney(
                                        $loan['total_paid'] ?? 0,
                                    ) ?>
                                </td>

                                <td>
                                    <?= $formatLabel(
                                        $loan['application_status']
                                            ?? null,
                                    ) ?>
                                </td>

                                <td>
                                    <?= $formatLabel(
                                        $loan['loan_status'] ?? null,
                                    ) ?>
                                </td>

                                <td>
                                    <a
                                        href="/loans/<?= (int) ($loan['id'] ?? 0) ?>/show"
                                        class="btn btn--outline btn--sm">
                                        View Loan
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

    <section class="member-profile__card member-profile__card--financial-activity">
        <div class="member-profile__card-head">
            <div>
                <h2>Financial Activity</h2>
                <p class="member-profile__section-note">
                    Posted journal entries explicitly associated with this member.
                    Pending and rejected vouchers are excluded.
                </p>
            </div>
            <span class="member-profile__count">
                <?= $activityCount ?> <?= $activityCount === 1 ? 'Entry' : 'Entries' ?>
            </span>
        </div>

        <?php if ($financialActivity === []): ?>
            <p class="member-profile__empty">
                No posted accounting entries are linked to this member yet.
            </p>
        <?php else: ?>
            <div class="member-profile__financial-table">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Reference</th>
                            <th scope="col">Account</th>
                            <th scope="col">Description</th>
                            <th scope="col" class="member-profile__amount">Debit</th>
                            <th scope="col" class="member-profile__amount">Credit</th>
                            <th scope="col">Loan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($financialActivity as $entry): ?>
                            <tr>
                                <td><?= $formatDate($entry['transaction_date'] ?? null) ?></td>
                                <td>
                                    <span class="member-profile__reference">
                                        <?= $display($entry['reference_number'] ?? null) ?>
                                    </span>
                                </td>
                                <td>
                                    <strong><?= $display($entry['account_code'] ?? null) ?></strong>
                                    <span class="member-profile__account-name">
                                        <?= $display($entry['account_name'] ?? null) ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $display(
                                        trim((string) ($entry['line_description'] ?? '')) !== ''
                                            ? $entry['line_description']
                                            : ($entry['particulars'] ?? null),
                                    ) ?>
                                </td>
                                <td class="member-profile__amount">
                                    <?= (float) ($entry['debit'] ?? 0) > 0
                                        ? $formatMoney($entry['debit'])
                                        : '—' ?>
                                </td>
                                <td class="member-profile__amount">
                                    <?= (float) ($entry['credit'] ?? 0) > 0
                                        ? $formatMoney($entry['credit'])
                                        : '—' ?>
                                </td>
                                <td>
                                    <?php if ((int) ($entry['loan_id'] ?? 0) > 0): ?>
                                        <a href="/loans/<?= (int) $entry['loan_id'] ?>/show">
                                            #<?= (int) $entry['loan_id'] ?>
                                        </a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($activityTotalPages > 1): ?>
                <nav class="member-profile__activity-pagination" aria-label="Financial activity pagination">
                    <?php if ($activityCurrentPage > 1): ?>
                        <a href="/members/<?= $memberId ?>?activity_page=<?= $activityCurrentPage - 1 ?>">Previous</a>
                    <?php else: ?>
                        <span aria-disabled="true">Previous</span>
                    <?php endif; ?>
                    <span>Page <?= $activityCurrentPage ?> of <?= $activityTotalPages ?></span>
                    <?php if ($activityCurrentPage < $activityTotalPages): ?>
                        <a href="/members/<?= $memberId ?>?activity_page=<?= $activityCurrentPage + 1 ?>">Next</a>
                    <?php else: ?>
                        <span aria-disabled="true">Next</span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

</div>
