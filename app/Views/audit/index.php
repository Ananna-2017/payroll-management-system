<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$hasFilters = $filters['q'] !== ''
    || $filters['event_code'] !== ''
    || $filters['target_type'] !== ''
    || $filters['user_id'] !== null
    || $filters['date_from'] !== ''
    || $filters['date_to'] !== '';

$query = static function (array $overrides = []) use ($filters): string {
    $params = array_filter([
        'q'           => $filters['q'] !== '' ? $filters['q'] : null,
        'event_code'  => $filters['event_code'] !== '' ? $filters['event_code'] : null,
        'target_type' => $filters['target_type'] !== '' ? $filters['target_type'] : null,
        'user_id'     => $filters['user_id'],
        'date_from'   => $filters['date_from'] !== '' ? $filters['date_from'] : null,
        'date_to'     => $filters['date_to'] !== '' ? $filters['date_to'] : null,
    ], static fn (mixed $value): bool => $value !== null && $value !== '');

    return http_build_query(array_merge($params, $overrides));
};

$total      = (int) $total;
$rangeStart = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$rangeEnd   = $total === 0 ? 0 : min($total, $page * $perPage);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Administration</span>
        <h2>Audit logs</h2>
        <p class="text-muted mb-0">
            Append-only record of sign-ins and sensitive payroll actions.
            Entries cannot be edited or deleted from the application.
        </p>
    </div>
    <?php if (auth_can('settings.manage')): ?>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="<?= site_url('company-settings') ?>">
                <i class="bi bi-building me-2"></i>Company settings
            </a>
        </div>
    <?php endif; ?>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('audit-logs') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-3">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Description, event, user">
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label" for="event_code">Event</label>
                <select class="form-select" id="event_code" name="event_code">
                    <option value="">All events</option>
                    <?php foreach ($events as $event): ?>
                        <option value="<?= esc($event, 'attr') ?>"
                            <?= $filters['event_code'] === $event ? 'selected' : '' ?>>
                            <?= esc($event) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label" for="target_type">Target</label>
                <select class="form-select" id="target_type" name="target_type">
                    <option value="">All targets</option>
                    <?php foreach ($targets as $target): ?>
                        <option value="<?= esc($target, 'attr') ?>"
                            <?= $filters['target_type'] === $target ? 'selected' : '' ?>>
                            <?= esc($target) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label" for="user_id">User</label>
                <select class="form-select" id="user_id" name="user_id">
                    <option value="">All users</option>
                    <?php foreach ($users as $account): ?>
                        <option value="<?= esc((string) $account['id'], 'attr') ?>"
                            <?= $filters['user_id'] === (int) $account['id'] ? 'selected' : '' ?>>
                            <?= esc($account['username']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-1">
                <label class="form-label" for="date_from">From</label>
                <input type="date" class="form-control" id="date_from" name="date_from"
                       value="<?= esc($filters['date_from'], 'attr') ?>">
            </div>

            <div class="col-6 col-lg-1">
                <label class="form-label" for="date_to">To</label>
                <input type="date" class="form-control" id="date_to" name="date_to"
                       value="<?= esc($filters['date_to'], 'attr') ?>">
            </div>

            <div class="col-12 col-lg-1 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit" title="Apply filters">
                    <i class="bi bi-funnel"></i><span class="d-lg-none ms-1">Filter</span>
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('audit-logs') ?>" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<div class="card app-card">
    <div class="card-header">
        <span>
            <i class="bi bi-shield-check me-2"></i>
            <?php if ($total === 0): ?>
                No audit entries
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>-<?= esc((string) $rangeEnd) ?> of <?= esc((string) $total) ?>
            <?php endif; ?>
        </span>
        <span class="text-muted small">Read-only</span>
    </div>

    <?php if ($items === []): ?>
        <div class="empty-state">
            <i class="bi bi-shield-x"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No audit entries match these filters' : 'No audit entries yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters
                    ? 'Try a different event, target, user or date range.'
                    : 'Sensitive actions will appear here as they happen.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <caption class="visually-hidden">Audit log entries, newest first</caption>
                <thead>
                    <tr>
                        <th scope="col">When</th>
                        <th scope="col">Event</th>
                        <th scope="col">Actor</th>
                        <th scope="col">Target</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="text-nowrap">
                                <div><?= esc(app_datetime($item['created_at'] ?? null)) ?></div>
                                <?php if (($item['ip_address'] ?? null) !== null): ?>
                                    <div class="text-muted small"><?= esc($item['ip_address']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= esc($item['event_code']) ?></code></td>
                            <td>
                                <?php if (($item['username'] ?? null) !== null): ?>
                                    <div class="fw-semibold"><?= esc($item['username']) ?></div>
                                    <div class="text-muted small"><?= esc($item['full_name'] ?? '') ?></div>
                                <?php else: ?>
                                    <span class="text-muted">System</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= esc($item['target_type']) ?></div>
                                <?php if (($item['target_id'] ?? null) !== null): ?>
                                    <div class="text-muted small">#<?= esc((string) $item['target_id']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= esc($item['description']) ?></div>
                                <?php if (($item['reason'] ?? null) !== null): ?>
                                    <div class="text-muted small">Reason: <?= esc($item['reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($item['before_pretty'] === null && $item['after_pretty'] === null): ?>
                                    <span class="text-muted small">No snapshot</span>
                                <?php else: ?>
                                    <details class="audit-details text-start">
                                        <summary class="btn btn-sm btn-outline-secondary">View</summary>
                                        <div class="audit-detail-body">
                                            <?php if ($item['before_pretty'] !== null): ?>
                                                <div class="text-muted small text-uppercase fw-semibold mb-1">Before</div>
                                                <pre class="audit-json"><?= esc($item['before_pretty']) ?></pre>
                                            <?php endif; ?>
                                            <?php if ($item['after_pretty'] !== null): ?>
                                                <div class="text-muted small text-uppercase fw-semibold mb-1">After</div>
                                                <pre class="audit-json"><?= esc($item['after_pretty']) ?></pre>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pageCount > 1): ?>
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="text-muted small">Page <?= esc((string) $page) ?> of <?= esc((string) $pageCount) ?></span>
                <div class="d-flex gap-2">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= site_url('audit-logs') . '?' . esc($query(['page' => $page - 1]), 'attr') ?>">
                            <i class="bi bi-chevron-left me-1"></i>Previous
                        </a>
                    <?php endif; ?>
                    <?php if ($page < $pageCount): ?>
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= site_url('audit-logs') . '?' . esc($query(['page' => $page + 1]), 'attr') ?>">
                            Next<i class="bi bi-chevron-right ms-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
