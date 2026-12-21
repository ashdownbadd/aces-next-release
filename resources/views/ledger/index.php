<?php
$e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$search = (string) ($search ?? '');
$status = (string) ($status ?? '');
$currentPage = (int) ($currentPage ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$total = (int) ($total ?? 0);

$statusClass = static fn(string $value): string => match ($value) {
    'Pending' => 'pending',
    'Approved' => 'approved',
    'Rejected' => 'rejected',
    'Posted' => 'posted',
    default => 'default',
};

$actorDisplay = static function (
    array $record,
    string $nameKey,
    string $usernameKey,
    string $idKey,
) use ($e): string {
    $fullName = trim((string) ($record[$nameKey] ?? ''));
    $username = trim((string) ($record[$usernameKey] ?? ''));
    $userId = (int) ($record[$idKey] ?? 0);

    if ($fullName === '') {
        $fullName = $username !== ''
            ? $username
            : ($userId > 0 ? 'Unknown user' : '—');
        $username = '';
    }

    $display = '<span class="ledger-actor">';
    $display .= '<span class="ledger-actor__name">' . $e($fullName) . '</span>';

    if ($username !== '') {
        $display .= '<span class="ledger-actor__username">@' . $e($username) . '</span>';
    }

    return $display . '</span>';
};
?>

<div class="ledger-page pg">

    <header class="page-header page-header--actions u0">
        <div class="ledger-page__header-actions">
            <a href="/ledger" class="btn btn--secondary" aria-current="page">
                Journal Vouchers
            </a>
            <a href="/ledger/general" class="btn btn--secondary">
                General Ledger
            </a>
            <a href="/ledger/trial-balance" class="btn btn--secondary">
                Trial Balance
            </a>
            <a href="/ledger/balance-sheet" class="btn btn--secondary">
                Financial Position
            </a>
            <a href="/ledger/income-statement" class="btn btn--secondary">
                Statement of Operations
            </a>
            <a href="/ledger/accounts" class="btn btn--secondary">
                Chart of Accounts
            </a>
        </div>
    </header>

    <section class="ledger-page__summary-grid u1">
        <div class="card ledger-stat">
            <span class="ledger-stat__label">Matching Vouchers</span>
            <strong class="ledger-stat__value"><?= $e($total) ?></strong>
        </div>
        <div class="card ledger-stat">
            <span class="ledger-stat__label">Current Page</span>
            <strong class="ledger-stat__value"><?= $e($currentPage) ?></strong>
            <span class="ledger-stat__hint">of <?= $e($totalPages) ?></span>
        </div>
    </section>

    <section class="card c-table-card ledger-page__workspace">

    <form method="GET" action="/ledger" class="ledger-page__filters u1" data-live-search-form data-live-search-server="true">
        <div class="ledger-page__filter-field">
            <label for="ledger-search">Search</label>
            <input
                id="ledger-search"
                class="input"
                type="search"
                name="search"
                value="<?= $e($search) ?>"
                data-live-search
                data-live-search-target=".ledger-page__results"
                placeholder="Reference, particulars, or source">
        </div>

        <div class="ledger-page__filter-field">
            <label for="ledger-status">Status</label>
            <select id="ledger-status" class="input" name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $option): ?>
                    <option
                        value="<?= $e($option) ?>"
                        <?= $status === $option ? 'selected' : '' ?>>
                        <?= $e($option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="ledger-page__filter-actions">
            <noscript><button type="submit" class="btn btn--secondary">Filter</button></noscript>
            <a href="/ledger" class="btn btn--outline">Clear</a>
        </div>
        <p class="live-search__status" data-live-search-status role="status" aria-live="polite" aria-atomic="true" hidden></p>
    </form>

    <div class="ledger-page__results">
        <?php if ($vouchers === []): ?>
            <div class="ledger-page__empty">
                <h2>No journal vouchers found</h2>
                <p>There are no vouchers matching the current filters.</p>
            </div>
        <?php else: ?>
            <div class="ledger-page__table-scroll">
                <table class="c-table table ledger-page__table">
                    <thead>
                        <tr>
                            <th scope="col">Reference</th>
                            <th scope="col">Date</th>
                            <th scope="col">Particulars</th>
                            <th scope="col">Source</th>
                            <th scope="col">Status</th>
                            <th scope="col">Created By</th>
                            <th scope="col" aria-label="Actions"></th>
                        </tr>
                    </thead>
                    <tbody id="ledger-table-body">
                        <?php foreach ($vouchers as $voucher): ?>
                            <tr data-live-search-item="true">
                                <td><strong><?= $e($voucher['reference_number'] ?? '-' ) ?></strong></td>
                                <td><?= $e($voucher['transaction_date'] ?? '-' ) ?></td>
                                <td class="ledger-page__particulars">
                                    <?= $e($voucher['particulars'] ?? '-' ) ?>
                                </td>
                                <td>
                                    <?php if (!empty($voucher['source_type'])): ?>
                                        <?= $e($voucher['source_type']) ?>
                                        <?php if ((int) ($voucher['source_id'] ?? 0) > 0): ?>
                                            #<?= (int) $voucher['source_id'] ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="ledger-status ledger-status--<?= $e($statusClass((string) ($voucher['status'] ?? ''))) ?>">
                                        <?= $e($voucher['status'] ?? '-' ) ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $actorDisplay(
                                        $voucher,
                                        'created_by_full_name',
                                        'created_by_username',
                                        'created_by',
                                    ) ?>
                                </td>
                                <td class="table__row-action">
                                    <a
                                        class="btn btn--secondary btn--sm"
                                        href="/ledger/<?= (int) $voucher['id'] ?>">
                                        View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php
    $paginationUrl = static function (int $page) use ($search, $status): string {
        return '/ledger?' . http_build_query([
            'search' => $search,
            'status' => $status,
            'page' => $page,
        ]);
    };
    $from = $total > 0 ? (($currentPage - 1) * 25) + 1 : 0;
    $to = $total > 0 ? min($currentPage * 25, $total) : 0;
    ?>
    <div class="members__footer">
        <span class="members__result-count">
            Showing <?= $e($from) ?> – <?= $e($to) ?> of <?= $e($total) ?> <?= ($search !== '' || $status !== '') ? 'matching vouchers' : 'vouchers' ?>
        </span>
        <?php if ($totalPages > 1): ?>
            <nav class="members__pagination" aria-label="Journal voucher pagination">
                <?php if ($currentPage > 1): ?>
                    <a href="<?= $e($paginationUrl($currentPage - 1)) ?>" class="members__pagination-button">Previous</a>
                <?php else: ?>
                    <span class="members__pagination-button is-disabled">Previous</span>
                <?php endif; ?>
                <div class="members__pagination-pages">
                    <?php $startPage = max(1, $currentPage - 2); $endPage = min($totalPages, $currentPage + 2); ?>
                    <?php if ($startPage > 1): ?>
                        <a href="<?= $e($paginationUrl(1)) ?>" class="members__page-number">1</a>
                        <?php if ($startPage > 2): ?><span class="members__pagination-ellipsis">…</span><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($page = $startPage; $page <= $endPage; $page++): ?>
                        <?php if ($page === $currentPage): ?>
                            <span class="members__page-number is-current" aria-current="page"><?= $page ?></span>
                        <?php else: ?>
                            <a href="<?= $e($paginationUrl($page)) ?>" class="members__page-number"><?= $page ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?><span class="members__pagination-ellipsis">…</span><?php endif; ?>
                        <a href="<?= $e($paginationUrl($totalPages)) ?>" class="members__page-number"><?= $totalPages ?></a>
                    <?php endif; ?>
                </div>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?= $e($paginationUrl($currentPage + 1)) ?>" class="members__pagination-button">Next</a>
                <?php else: ?>
                    <span class="members__pagination-button is-disabled">Next</span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>

    </section>

</div>
