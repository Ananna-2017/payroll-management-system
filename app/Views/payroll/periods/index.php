<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors     = session('errors') ?? [];
$invalid    = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$hasFilters = $filters['q'] !== '' || $filters['status'] !== null;

$total       = $pager->getTotal();
$perPage     = $pager->getPerPage();
$currentPage = $pager->getCurrentPage();
$rangeStart  = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
$rangeEnd    = $total === 0 ? 0 : min($total, $currentPage * $perPage);

$defaultStart = date('Y-m-01');
$defaultEnd   = date('Y-m-t');
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Payroll</span>
        <h2>Payroll periods</h2>
        <p class="text-muted mb-0">
            Each period defines the salary window and attendance cutoff. A period closes when its payroll run is finalized.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('payroll/runs') ?>">
            <i class="bi bi-list-check me-2"></i>All runs
        </a>
    </div>
</div>

<?php if ($canCreate): ?>
    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-calendar-plus me-2"></i>Create payroll period</span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= site_url('payroll/periods') ?>" data-loading novalidate>
                <?= csrf_field() ?>

                <div class="row g-3">
                    <div class="col-12 col-lg-2">
                        <label class="form-label" for="period_code">Period code</label>
                        <input type="text" class="form-control<?= $invalid('period_code') ?>" id="period_code"
                               name="period_code" maxlength="20" value="<?= esc(old('period_code')) ?>"
                               placeholder="Auto (YYYY-MM)">
                        <?php if (isset($errors['period_code'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['period_code']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="period_start">Period start <span class="text-danger">*</span></label>
                        <input type="date" class="form-control<?= $invalid('period_start') ?>" id="period_start"
                               name="period_start" value="<?= esc(old('period_start', $defaultStart)) ?>" required>
                        <?php if (isset($errors['period_start'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['period_start']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="period_end">Period end <span class="text-danger">*</span></label>
                        <input type="date" class="form-control<?= $invalid('period_end') ?>" id="period_end"
                               name="period_end" value="<?= esc(old('period_end', $defaultEnd)) ?>" required>
                        <?php if (isset($errors['period_end'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['period_end']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-lg-3">
                        <label class="form-label" for="attendance_cutoff_date">Attendance cutoff</label>
                        <input type="date" class="form-control<?= $invalid('attendance_cutoff_date') ?>"
                               id="attendance_cutoff_date" name="attendance_cutoff_date"
                               value="<?= esc(old('attendance_cutoff_date', $defaultEnd)) ?>">
                        <?php if (isset($errors['attendance_cutoff_date'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['attendance_cutoff_date']) ?></div>
                        <?php endif; ?>
                        <div class="form-text">Defaults to the period end. Attendance after this date is not deducted in this run.</div>
                    </div>

                    <div class="col-12">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-plus-lg me-2"></i>Create period
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('payroll/periods') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-6">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100" placeholder="Period code">
            </div>

            <div class="col-8 col-lg-4">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= esc($status, 'attr') ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                            <?= esc(ucfirst($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('payroll/periods') ?>" title="Clear filters">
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
            <i class="bi bi-calendar3 me-2"></i>
            <?php if ($total === 0): ?>
                No payroll periods
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>-<?= esc((string) $rangeEnd) ?> of <?= esc((string) $total) ?>
            <?php endif; ?>
        </span>
        <span class="text-muted small"><?= esc((string) count($periods)) ?> on this page</span>
    </div>

    <?php if ($periods === []): ?>
        <div class="empty-state">
            <i class="bi bi-calendar3"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No periods match these filters' : 'No payroll periods yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters ? 'Try a different code or status.' : 'Create a period to start a monthly payroll run.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Period</th>
                        <th scope="col">Window</th>
                        <th scope="col">Attendance cutoff</th>
                        <th scope="col">Status</th>
                        <th scope="col">Runs</th>
                        <th scope="col">Created</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($periods as $period): ?>
                        <?php
                        $runCount = (int) ($period['run_count'] ?? 0);
                        $finalizedCount = (int) ($period['finalized_run_count'] ?? 0);
                        $latestRunId = $period['latest_run_id'] ?? null;
                        $statusBadge = (string) $period['status'] === 'open' ? 'text-bg-success' : 'text-bg-secondary';
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($period['period_code']) ?></div>
                                <div class="text-muted small">
                                    <?= $period['creator_name'] !== null ? 'By ' . esc($period['creator_name']) : 'System' ?>
                                </div>
                            </td>
                            <td>
                                <?= esc(app_date($period['period_start'])) ?>
                                <span class="text-muted">&ndash;</span>
                                <?= esc(app_date($period['period_end'])) ?>
                            </td>
                            <td><?= esc(app_date($period['attendance_cutoff_date'])) ?></td>
                            <td><span class="badge <?= esc($statusBadge, 'attr') ?>"><?= esc(ucfirst((string) $period['status'])) ?></span></td>
                            <td>
                                <?php if ($runCount === 0): ?>
                                    <span class="text-muted">None</span>
                                <?php else: ?>
                                    <span class="badge text-bg-light"><?= esc((string) $runCount) ?> run<?= $runCount === 1 ? '' : 's' ?></span>
                                    <?php if ($finalizedCount > 0): ?>
                                        <span class="badge text-bg-success">locked</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= esc(app_date(substr((string) $period['created_at'], 0, 10))) ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-2">
                                    <?php if ($latestRunId !== null): ?>
                                        <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('payroll/runs/' . $latestRunId) ?>">
                                            <i class="bi bi-eye me-1"></i>Open run
                                        </a>
                                    <?php elseif ($canCreate && (string) $period['status'] === 'open'): ?>
                                        <form method="post" action="<?= site_url('payroll/runs/create') ?>" class="d-inline" data-loading>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="payroll_period_id" value="<?= esc((string) $period['id'], 'attr') ?>">
                                            <button class="btn btn-sm btn-primary" type="submit">
                                                <i class="bi bi-play-fill me-1"></i>Create run
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total > $perPage): ?>
            <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="text-muted small">Page <?= esc((string) $currentPage) ?> of <?= esc((string) $pager->getPageCount()) ?></span>
                <?= $pager->links('default', 'bootstrap5') ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
