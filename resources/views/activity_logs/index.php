<?php

$actionLabels = [
    'MEMBER_CREATED' => 'Member Created',
    'MEMBER_UPDATED' => 'Member Updated',
    'MEMBER_STATUS_CHANGED' => 'Member Status Changed',
    'MEMBER_BENEFICIARY_ADDED' => 'Beneficiary Added',
    'MEMBER_BENEFICIARY_UPDATED' => 'Beneficiary Updated',
    'MEMBER_BENEFICIARY_REMOVED' => 'Beneficiary Removed',
    'LOAN_PAYMENT_APPLIED' => 'Loan Payment Applied',
    'LOAN_PAYMENT_REVERSED' => 'Loan Payment Reversed',
    'LOAN_REACTIVATED' => 'Loan Reactivated',
    'LOAN_FULLY_PAID' => 'Loan Fully Paid',
    'LOAN_RELEASED' => 'Loan Released',
    'LOAN_AMORTIZATION_GENERATED' => 'Loan Amortization Generated',
];

$actionBadgeTypes = [
    'MEMBER_CREATED' => 'created',
    'MEMBER_UPDATED' => 'updated',
    'MEMBER_STATUS_CHANGED' => 'status-changed',
    'MEMBER_BENEFICIARY_ADDED' => 'beneficiary-added',
    'MEMBER_BENEFICIARY_UPDATED' => 'beneficiary-updated',
    'MEMBER_BENEFICIARY_REMOVED' => 'beneficiary-removed',
    'LOAN_PAYMENT_APPLIED' => 'created',
    'LOAN_PAYMENT_REVERSED' => 'status-changed',
    'LOAN_REACTIVATED' => 'status-changed',
    'LOAN_FULLY_PAID' => 'status-changed',
    'LOAN_RELEASED' => 'created',
    'LOAN_AMORTIZATION_GENERATED' => 'created',
];

$formatActionLabel = static function (string $action) use ($actionLabels): string {
    if (isset($actionLabels[$action])) {
        return $actionLabels[$action];
    }

    return ucwords(
        strtolower(
            str_replace('_', ' ', $action)
        )
    );
};

$actorDisplay = static function (array $log): string {
    $fullName = trim((string) ($log['user_name'] ?? ''));
    $username = trim((string) ($log['username'] ?? ''));
    $userId = (int) ($log['user_id'] ?? 0);

    if ($fullName === '') {
        $fullName = $username !== ''
            ? $username
            : ($userId > 0 ? 'Unknown user' : 'System');
        $username = '';
    }

    $display = '<span class="activity-logs__actor">';
    $display .= '<span class="activity-logs__actor-name">'
        . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8')
        . '</span>';

    if ($username !== '') {
        $display .= '<span class="activity-logs__actor-username">@'
            . htmlspecialchars($username, ENT_QUOTES, 'UTF-8')
            . '</span>';
    }

    return $display . '</span>';
};

$getActionBadgeType = static function (string $action) use ($actionBadgeTypes): string {
    if (isset($actionBadgeTypes[$action])) {
        return $actionBadgeTypes[$action];
    }

    if (str_contains($action, '_CREATED')) {
        return 'created';
    }

    if (str_contains($action, '_ADDED')) {
        return 'beneficiary-added';
    }

    if (str_contains($action, '_REMOVED')) {
        return 'beneficiary-removed';
    }

    if (str_contains($action, '_STATUS_')) {
        return 'status-changed';
    }

    if (str_contains($action, '_UPDATED')) {
        return 'updated';
    }

    return 'default';
};

?>

<div class="activity-logs pg">

    <section class="card c-table-card activity-logs__workspace">

    <form method="GET" action="/activity-logs" class="activity-logs__filters u0" data-live-search-form data-live-search-server="true" data-live-search-target=".activity-logs__results">

        <div>
            <label for="activity-action">Action</label>
            <select id="activity-action" name="action">
                <option value="">All actions</option>
                <?php foreach ($actions as $availableAction): ?>
                    <option
                        value="<?= htmlspecialchars($availableAction) ?>"
                        <?= $action === $availableAction ? 'selected' : '' ?>>
                        <?= htmlspecialchars(
                            $formatActionLabel(
                                (string) $availableAction
                            )
                        ) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="activity-user">User</label>
            <select id="activity-user" name="user">
                <option value="0">All users</option>
                <?php foreach ($users as $user): ?>
                    <option
                        value="<?= (int) $user['id'] ?>"
                        <?= $userId === (int) $user['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars(
                            $user['name'] ?: $user['username']
                        ) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="activity-date-from">From</label>
            <input
                id="activity-date-from"
                type="date"
                name="date_from"
                value="<?= htmlspecialchars($dateFrom) ?>">
        </div>

        <div>
            <label for="activity-date-to">To</label>
            <input
                id="activity-date-to"
                type="date"
                name="date_to"
                value="<?= htmlspecialchars($dateTo) ?>">
        </div>

        <div class="activity-logs__filter-actions">
            <a href="/activity-logs" class="btn btn--outline activity-logs__filter-clear">Clear</a>
        </div>

        <p class="live-search__status" data-live-search-status role="status" aria-live="polite" aria-atomic="true" hidden></p>
    </form>

    <div class="activity-logs__results activity-logs__table-wrap">

        <?php if ($logs === []): ?>

            <div class="activity-logs__empty">
                <h3>No activity logs found.</h3>
                <p>Try changing your filters or perform an action in ACES.</p>
            </div>

        <?php else: ?>

            <table class="c-table table activity-logs__table">

                <thead>
                    <tr>
                        <th scope="col">Date / Time</th>
                        <th scope="col">User</th>
                        <th scope="col">Action</th>
                        <th scope="col">Description</th>
                        <th scope="col">Subject</th>
                        <th scope="col">IP Address</th>
                    </tr>
                </thead>

                <tbody id="activity-logs-table-body">
                    <?php foreach ($logs as $log): ?>
                        <tr data-live-search-item="true">
                            <td>
                                <?= htmlspecialchars(
                                    date(
                                        'M d, Y h:i A',
                                        strtotime((string) $log['created_at'])
                                    )
                                ) ?>
                            </td>

                            <td>
                                <?= $actorDisplay($log) ?>
                            </td>

                            <td class="activity-logs__action">
                                <?php
                                $logAction = (string) $log['action'];
                                $badgeType = $getActionBadgeType($logAction);
                                ?>
                                <a
                                    href="/activity-logs/<?= (int) $log['id'] ?>"
                                    class="activity-logs__action-link">
                                    <span
                                        class="activity-logs__badge activity-logs__badge--<?= htmlspecialchars($badgeType) ?>">
                                        <?= htmlspecialchars(
                                            $formatActionLabel($logAction)
                                        ) ?>
                                    </span>
                                </a>
                            </td>

                            <td class="activity-logs__description table__truncate" title="<?= htmlspecialchars((string) ($log['description'] ?? '-'), ENT_QUOTES) ?>">
                                <?= htmlspecialchars(
                                    (string) ($log['description'] ?? '-')
                                ) ?>
                            </td>

                            <td>
                                <?php if ($log['subject_type'] !== null): ?>

                                    <?php
                                    $subjectType = (string) $log['subject_type'];
                                    $subjectId = (int) ($log['subject_id'] ?? 0);
                                    $isMemberSubject =
                                        strcasecmp($subjectType, 'Member') === 0
                                        && $subjectId > 0;
                                    ?>

                                    <?php if ($isMemberSubject): ?>

                                        <a href="/members/<?= $subjectId ?>">
                                            Member #<?= $subjectId ?>
                                        </a>

                                    <?php else: ?>

                                        <?= htmlspecialchars($subjectType) ?>

                                        <?php if ($subjectId > 0): ?>
                                            #<?= $subjectId ?>
                                        <?php endif; ?>

                                    <?php endif; ?>

                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    (string) ($log['ip_address'] ?? '-' )
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>

            </table>

        <?php endif; ?>

    </div>

    <?php if ($totalLogs > 0 || $totalPages > 1): ?>
        <?php
        $paginationQuery = [
            'search' => $search,
            'action' => $action,
            'user' => $userId > 0 ? $userId : '',
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
        $paginationUrl = static function (int $page) use ($paginationQuery): string {
            return '/activity-logs?' . http_build_query($paginationQuery + ['page' => $page]);
        };
        ?>
        <div class="members__footer">
            <span class="members__result-count">
                Showing <?= (int) $from ?> – <?= (int) $to ?> of <?= (int) $totalLogs ?> <?= ($search !== '' || $action !== '' || $userId > 0 || $dateFrom !== '' || $dateTo !== '') ? 'matching records' : 'records' ?>
            </span>
            <?php if ($totalPages > 1): ?>
                <nav class="members__pagination" aria-label="Activity logs pagination">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= htmlspecialchars($paginationUrl($currentPage - 1), ENT_QUOTES, 'UTF-8') ?>" class="members__pagination-button">Previous</a>
                    <?php else: ?>
                        <span class="members__pagination-button is-disabled">Previous</span>
                    <?php endif; ?>
                    <div class="members__pagination-pages">
                        <?php $startPage = max(1, $currentPage - 2); $endPage = min($totalPages, $currentPage + 2); ?>
                        <?php if ($startPage > 1): ?>
                            <a href="<?= htmlspecialchars($paginationUrl(1), ENT_QUOTES, 'UTF-8') ?>" class="members__page-number">1</a>
                            <?php if ($startPage > 2): ?><span class="members__pagination-ellipsis">…</span><?php endif; ?>
                        <?php endif; ?>
                        <?php for ($pageNumber = $startPage; $pageNumber <= $endPage; $pageNumber++): ?>
                            <?php if ($pageNumber === $currentPage): ?>
                                <span class="members__page-number is-current" aria-current="page"><?= $pageNumber ?></span>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars($paginationUrl($pageNumber), ENT_QUOTES, 'UTF-8') ?>" class="members__page-number"><?= $pageNumber ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($endPage < $totalPages): ?>
                            <?php if ($endPage < $totalPages - 1): ?><span class="members__pagination-ellipsis">…</span><?php endif; ?>
                            <a href="<?= htmlspecialchars($paginationUrl($totalPages), ENT_QUOTES, 'UTF-8') ?>" class="members__page-number"><?= $totalPages ?></a>
                        <?php endif; ?>
                    </div>
                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= htmlspecialchars($paginationUrl($currentPage + 1), ENT_QUOTES, 'UTF-8') ?>" class="members__pagination-button">Next</a>
                    <?php else: ?>
                        <span class="members__pagination-button is-disabled">Next</span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    </section>

</div>