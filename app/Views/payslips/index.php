<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$hasFilters = $filters['q'] !== '' || $filters['run_id'] !== null || $filters['department'] !== null;

$query = static function (array $overrides = []) use ($filters): string {
    $params = array_filter([
        'q'          => $filters['q'] !== '' ? $filters['q'] : null,
        'run_id'     => $filters['run_id'],
        'department' => $filters['department'],
    ], static fn (mixed $value): bool => $value !== null && $value !== '');

    return http_build_query(array_merge($params, $overrides));
};

$total = (int) $total;
$rangeStart = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$rangeEnd   = $total === 0 ? 0 : min($total, $page * $perPage);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Payroll</span>
        <h2>Payslips</h2>
        <p class="text-muted mb-0">
            <?= $isScoped
                ? 'Your payslips from finalized payroll snapshots.'
                : 'Payslips generated from finalized payroll snapshots. Draft and reversed runs are never shown.' ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (auth_can('reports.view')): ?>
            <a class="btn btn-outline-secondary" href="<?= site_url('reports') ?>">
                <i class="bi bi-bar-chart me-2"></i>Reports
            </a>
        <?php endif; ?>
    </div>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('payslips') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code or name">
            </div>

            <div class="col-12 col-lg-4">
                <label class="form-label" for="run_id">Payroll run</label>
                <select class="form-select" id="run_id" name="run_id">
                    <option value="">All finalized runs</option>
                    <?php foreach ($runs as $run): ?>
                        <option value="<?= esc((string) $run['id'], 'attr') ?>"
                            <?= $filters['run_id'] === (int) $run['id'] ? 'selected' : '' ?>>
                            <?= esc($run['period_code']) ?>
                            <?= (int) $run['run_number'] > 1 ? ' · run #' . esc((string) $run['run_number']) : '' ?>
                            · <?= esc(ucfirst((string) $run['status'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if (! $isScoped): ?>
                <div class="col-8 col-lg-2">
                    <label class="form-label" for="department">Department</label>
                    <select class="form-select" id="department" name="department">
                        <option value="">All</option>
                        <?php foreach ($departments as $department): ?>
                            <option value="<?= esc($department, 'attr') ?>"
                                <?= $filters['department'] === $department ? 'selected' : '' ?>>
                                <?= esc($department) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('payslips') ?>" title="Clear filters">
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
            <i class="bi bi-file-earmark-text me-2"></i>
            <?php if ($total === 0): ?>
                No payslips
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>-<?= esc((string) $rangeEnd) ?> of <?= esc((string) $total) ?>
            <?php endif; ?>
        </span>
        <span class="text-muted small">Finalized snapshots only</span>
    </div>

    <?php if ($items === []): ?>
        <div class="empty-state">
            <i class="bi bi-file-earmark-x"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No payslips match these filters' : 'No finalized payslips yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters
                    ? 'Try a different run, employee or department.'
                    : 'Finalize a payroll run to make payslips available.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Period</th>
                        <th scope="col">Department</th>
                        <th scope="col" class="text-end">Gross</th>
                        <th scope="col" class="text-end">Deductions</th>
                        <th scope="col" class="text-end">Tax</th>
                        <th scope="col" class="text-end">Net pay</th>
                        <th scope="col">Payment</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php $payslipUrl = site_url('payroll/items/' . $item['id'] . '/payslip'); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($item['employee_name_snapshot']) ?></div>
                                <div class="text-muted small"><span class="employee-code"><?= esc($item['employee_code_snapshot']) ?></span></div>
                            </td>
                            <td>
                                <div><?= esc($item['period_code']) ?></div>
                                <div class="text-muted small">
                                    Run #<?= esc((string) $item['run_number']) ?>
                                    · <?= esc(app_date($item['period_start'])) ?>
                                </div>
                            </td>
                            <td>
                                <?= $item['department_snapshot'] !== null ? esc($item['department_snapshot']) : '<span class="text-muted">Not assigned</span>' ?>
                                <?php if ($item['designation_snapshot'] !== null): ?>
                                    <div class="text-muted small"><?= esc($item['designation_snapshot']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= esc(bdt($item['gross_earnings'])) ?></td>
                            <td class="text-end text-danger-emphasis"><?= esc(bdt($item['total_deductions'])) ?></td>
                            <td class="text-end"><?= esc(bdt($item['income_tax'])) ?></td>
                            <td class="text-end fw-semibold"><?= esc(bdt($item['net_salary'])) ?></td>
                            <td>
                                <span class="badge <?= esc(\App\Models\PayrollItemModel::paymentBadgeClass((string) $item['payment_status']), 'attr') ?>">
                                    <?= esc(\App\Models\PayrollItemModel::paymentLabel((string) $item['payment_status'])) ?>
                                </span>
                                <?php if ($item['payment_date'] !== null): ?>
                                    <div class="text-muted small"><?= esc(app_date($item['payment_date'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="<?= $payslipUrl ?>">
                                        <i class="bi bi-eye me-1"></i>View
                                    </a>
                                    <?php if ($canDownload): ?>
                                        <a class="btn btn-sm btn-outline-dark"
                                           href="<?= site_url('payroll/items/' . $item['id'] . '/payslip/download') ?>">
                                            <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                                        </a>
                                    <?php endif; ?>
                                </div>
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
                        <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('payslips') . '?' . esc($query(['page' => $page - 1]), 'attr') ?>">
                            <i class="bi bi-chevron-left me-1"></i>Previous
                        </a>
                    <?php endif; ?>
                    <?php if ($page < $pageCount): ?>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('payslips') . '?' . esc($query(['page' => $page + 1]), 'attr') ?>">
                            Next<i class="bi bi-chevron-right ms-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
