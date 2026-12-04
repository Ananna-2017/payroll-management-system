<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$hasFilters = $filters['q'] !== '' || $filters['status'] !== null || $filters['period_id'] !== null;

$total       = $pager->getTotal();
$perPage     = $pager->getPerPage();
$currentPage = $pager->getCurrentPage();
$rangeStart  = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
$rangeEnd    = $total === 0 ? 0 : min($total, $currentPage * $perPage);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Payroll</span>
        <h2>Payroll runs</h2>
        <p class="text-muted mb-0">
            Calculation, review and finalization history. Finalized runs are locked snapshots.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('payroll/periods') ?>">
            <i class="bi bi-calendar3 me-2"></i>Payroll periods
        </a>
    </div>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('payroll/runs') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100" placeholder="Period code">
            </div>

            <div class="col-6 col-lg-3">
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

            <div class="col-6 col-lg-3">
                <label class="form-label" for="period_id">Period</label>
                <select class="form-select" id="period_id" name="period_id">
                    <option value="">All periods</option>
                    <?php foreach ($periods as $period): ?>
                        <option value="<?= esc((string) $period['id'], 'attr') ?>"
                            <?= $filters['period_id'] === (int) $period['id'] ? 'selected' : '' ?>>
                            <?= esc($period['period_code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('payroll/runs') ?>" title="Clear filters">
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
            <i class="bi bi-list-check me-2"></i>
            <?php if ($total === 0): ?>
                No payroll runs
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>-<?= esc((string) $rangeEnd) ?> of <?= esc((string) $total) ?>
            <?php endif; ?>
        </span>
        <span class="text-muted small"><?= esc((string) count($runs)) ?> on this page</span>
    </div>

    <?php if ($runs === []): ?>
        <div class="empty-state">
            <i class="bi bi-list-check"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No runs match these filters' : 'No payroll runs yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters
                    ? 'Try a different period or status.'
                    : 'Create a payroll period, then create and calculate a run.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Period / run</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Employees</th>
                        <th scope="col" class="text-end">Gross</th>
                        <th scope="col" class="text-end">Deductions</th>
                        <th scope="col" class="text-end">Net</th>
                        <th scope="col">Finalized</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($runs as $run): ?>
                        <?php
                        $label = ucfirst((string) $run['status']);
                        $statusBadge = match ((string) $run['status']) {
                            'draft'      => 'text-bg-secondary',
                            'calculated' => 'text-bg-info',
                            'reviewed'   => 'text-bg-primary',
                            'finalized'  => 'text-bg-success',
                            'published'  => 'text-bg-dark',
                            'reversed'   => 'text-bg-danger',
                            default      => 'text-bg-light',
                        };
                        ?>
                        <tr>
                            <td>
                                <a class="fw-semibold" href="<?= site_url('payroll/runs/' . $run['id']) ?>">
                                    <?= esc($run['period_code']) ?>
                                </a>
                                <div class="text-muted small">
                                    Run #<?= esc((string) $run['run_number']) ?>
                                    &middot; <?= esc(ucfirst((string) $run['run_type'])) ?>
                                    &middot; <?= esc(app_date($run['period_start'])) ?>-<?= esc(app_date($run['period_end'])) ?>
                                </div>
                            </td>
                            <td><span class="badge <?= esc($statusBadge, 'attr') ?>"><?= esc($label) ?></span></td>
                            <td class="text-end"><?= esc((string) (int) $run['item_count']) ?></td>
                            <td class="text-end"><?= esc(bdt($run['gross_total'])) ?></td>
                            <td class="text-end text-danger-emphasis"><?= esc(bdt($run['deduction_total'])) ?></td>
                            <td class="text-end fw-semibold"><?= esc(bdt($run['net_total'])) ?></td>
                            <td>
                                <?php if ($run['finalized_at'] !== null): ?>
                                    <div><?= esc(app_datetime($run['finalized_at'])) ?></div>
                                    <div class="text-muted small"><?= esc((string) ($run['finalizer_name'] ?? 'System')) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">Not finalized</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('payroll/runs/' . $run['id']) ?>">
                                    <i class="bi bi-eye me-1"></i>Open
                                </a>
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
