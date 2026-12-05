<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors = session('errors') ?? [];
$statusLabel = ucfirst((string) $status);
$statusBadge = match ((string) $status) {
    'draft'      => 'text-bg-secondary',
    'calculated' => 'text-bg-info',
    'reviewed'   => 'text-bg-primary',
    'finalized'  => 'text-bg-success',
    'published'  => 'text-bg-dark',
    'reversed'   => 'text-bg-danger',
    default      => 'text-bg-light',
};

$total       = $pager->getTotal();
$perPage     = $pager->getPerPage();
$currentPage = $pager->getCurrentPage();
$rangeStart  = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
$rangeEnd    = $total === 0 ? 0 : min($total, $currentPage * $perPage);
$hasFilters  = $filters['q'] !== '' || $filters['department'] !== null;

$lineBadge = static function (string $type): string {
    return match ($type) {
        'earning'             => 'text-bg-success',
        'deduction'           => 'text-bg-danger',
        'tax'                 => 'text-bg-warning',
        'attendance_deduction' => 'text-bg-info',
        default               => 'text-bg-secondary',
    };
};
$detailLabel = static fn (string $key): string => ucwords(str_replace('_', ' ', $key));
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Payroll run</span>
        <h2>
            <?= esc($run['period_code']) ?>
            <span class="text-muted">#<?= esc((string) $run['run_number']) ?></span>
        </h2>
        <p class="text-muted mb-0">
            <?= esc(app_date($run['period_start'])) ?> &ndash; <?= esc(app_date($run['period_end'])) ?>
            &middot; attendance cutoff <?= esc(app_date($run['attendance_cutoff_date'])) ?>
            &middot; <?= esc(ucfirst((string) $run['run_type'])) ?> run
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge <?= esc($statusBadge, 'attr') ?>"><?= esc($statusLabel) ?></span>
        <a class="btn btn-outline-secondary" href="<?= site_url('payroll/runs') ?>">
            <i class="bi bi-arrow-left me-2"></i>All runs
        </a>
    </div>
</div>

<?php if ($isLocked): ?>
    <div class="alert alert-dark d-flex align-items-start gap-2">
        <i class="bi bi-lock-fill mt-1"></i>
        <div>
            <div class="fw-semibold">This payroll run is locked.</div>
            <div class="small">
                Finalized values are snapshots and cannot be recalculated. Reversal requires the payroll reversal
                permission and an audit reason.
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ((string) $run['status'] === 'calculated'): ?>
    <div class="alert alert-info d-flex align-items-start gap-2">
        <i class="bi bi-clipboard-check mt-1"></i>
        <div>
            <div class="fw-semibold">Calculation complete. Review the warnings and totals before finalizing.</div>
            <div class="small">Recalculating resets the review state. Mark reviewed only when the numbers are accepted.</div>
        </div>
    </div>
<?php elseif ((string) $run['status'] === 'reviewed'): ?>
    <div class="alert alert-primary d-flex align-items-start gap-2">
        <i class="bi bi-person-check mt-1"></i>
        <div>
            <div class="fw-semibold">Reviewed by <?= esc((string) ($run['reviewer_name'] ?? 'a payroll reviewer')) ?>.</div>
            <div class="small">Finalization locks the items and closes the period.</div>
        </div>
    </div>
<?php elseif ((string) $run['status'] === 'reversed'): ?>
    <div class="alert alert-danger d-flex align-items-start gap-2">
        <i class="bi bi-arrow-counterclockwise mt-1"></i>
        <div>
            <div class="fw-semibold">This run was reversed.</div>
            <div class="small">
                <?= esc((string) ($run['reversal_reason'] ?? 'No reason recorded.')) ?>
                <?php if ($run['reversed_at'] !== null): ?>
                    &middot; <?= esc(app_datetime($run['reversed_at'])) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl">
        <div class="stat-card">
            <div class="stat-icon text-bg-primary-subtle"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-label">Employees</div>
                <div class="stat-value"><?= esc((string) $totals['employee_count']) ?></div>
                <div class="stat-meta"><?= esc((string) $totals['item_count']) ?> items</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl">
        <div class="stat-card">
            <div class="stat-icon text-bg-success-subtle"><i class="bi bi-arrow-up-right"></i></div>
            <div>
                <div class="stat-label">Gross earnings</div>
                <div class="stat-value stat-value-sm"><?= esc(bdt($totals['gross_total'])) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl">
        <div class="stat-card">
            <div class="stat-icon text-bg-danger-subtle"><i class="bi bi-arrow-down-right"></i></div>
            <div>
                <div class="stat-label">Deductions</div>
                <div class="stat-value stat-value-sm"><?= esc(bdt($totals['deduction_total'])) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl">
        <div class="stat-card">
            <div class="stat-icon text-bg-warning-subtle"><i class="bi bi-percent"></i></div>
            <div>
                <div class="stat-label">Income tax</div>
                <div class="stat-value stat-value-sm"><?= esc(bdt($totals['tax_total'])) ?></div>
                <div class="stat-meta">
                    <?php if ($run['tax_rule_version'] !== null): ?>
                        <?= esc((string) $run['tax_rule_version']) ?>
                        <?php if ((int) $run['tax_rule_placeholder'] === 1): ?>
                            <span class="badge text-bg-warning ms-1">Placeholder</span>
                        <?php endif; ?>
                    <?php else: ?>
                        No active rule set
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl">
        <div class="stat-card">
            <div class="stat-icon text-bg-dark-subtle"><i class="bi bi-wallet2"></i></div>
            <div>
                <div class="stat-label">Net payable</div>
                <div class="stat-value stat-value-sm"><?= esc(bdt($totals['net_total'])) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-header">
        <span><i class="bi bi-exclamation-triangle me-2"></i>Review warnings</span>
        <span class="badge <?= $warnings === [] ? 'text-bg-success' : 'text-bg-warning' ?>">
            <?= esc((string) count($warnings)) ?>
        </span>
    </div>
    <div class="card-body">
        <?php if ($warnings === []): ?>
            <div class="d-flex align-items-center gap-2 text-success-emphasis">
                <i class="bi bi-check-circle-fill"></i>
                <span>No calculation warnings. Missing attendance is not present for this run.</span>
            </div>
        <?php else: ?>
            <ul class="mb-0 ps-3">
                <?php foreach ($warnings as $warning): ?>
                    <li class="mb-1">
                        <span class="badge text-bg-light me-1"><?= esc((string) ($warning['code'] ?? 'warning')) ?></span>
                        <?= esc((string) ($warning['message'] ?? 'Review this calculation.')) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-header">
        <span><i class="bi bi-gear me-2"></i>Workflow</span>
        <span class="text-muted small">Actions are permission-checked on the server.</span>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2">
            <?php if ($canCalculate): ?>
                <form method="post" action="<?= site_url('payroll/runs/' . $run['id'] . '/calculate') ?>" data-loading>
                    <?= csrf_field() ?>
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-calculator me-2"></i>
                        <?= (string) $run['status'] === 'draft' ? 'Calculate payroll' : 'Recalculate payroll' ?>
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($canReview): ?>
                <form method="post" action="<?= site_url('payroll/runs/' . $run['id'] . '/mark-reviewed') ?>" data-loading>
                    <?= csrf_field() ?>
                    <button class="btn btn-outline-primary" type="submit">
                        <i class="bi bi-clipboard-check me-2"></i>Mark reviewed
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($canFinalize): ?>
                <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#finalizeModal">
                    <i class="bi bi-lock me-2"></i>Finalize payroll
                </button>
            <?php endif; ?>

            <?php if ($canPublish): ?>
                <form method="post" action="<?= site_url('payroll/runs/' . $run['id'] . '/publish') ?>" data-loading>
                    <?= csrf_field() ?>
                    <button class="btn btn-dark" type="submit">
                        <i class="bi bi-send me-2"></i>Publish
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($canReverse): ?>
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#reverseModal">
                    <i class="bi bi-arrow-counterclockwise me-2"></i>Reverse
                </button>
            <?php endif; ?>

            <?php if (! $canCalculate && ! $canReview && ! $canFinalize && ! $canPublish && ! $canReverse): ?>
                <span class="text-muted">No workflow actions are available for your role or this run's state.</span>
            <?php endif; ?>
        </div>

        <hr>

        <div class="row g-3 small">
            <div class="col-12 col-md-6 col-xl-3">
                <div class="text-muted">Created</div>
                <div><?= esc(app_datetime($run['created_at'])) ?></div>
                <div class="text-muted"><?= esc((string) ($run['creator_name'] ?? 'System')) ?></div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <div class="text-muted">Calculated</div>
                <div><?= esc(app_datetime($run['calculated_at'])) ?></div>
                <div class="text-muted">Snapshot at calculation time</div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <div class="text-muted">Reviewed</div>
                <div><?= esc(app_datetime($run['reviewed_at'])) ?></div>
                <div class="text-muted"><?= esc((string) ($run['reviewer_name'] ?? 'Not reviewed')) ?></div>
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <div class="text-muted">Finalized</div>
                <div><?= esc(app_datetime($run['finalized_at'])) ?></div>
                <div class="text-muted"><?= esc((string) ($run['finalizer_name'] ?? 'Not finalized')) ?></div>
            </div>
        </div>

        <?php if ($run['notes'] !== null && $run['notes'] !== ''): ?>
            <div class="alert alert-light border mt-3 mb-0 small">
                <span class="fw-semibold">Notes:</span> <?= esc($run['notes']) ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('payroll/runs/' . $run['id']) ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-6">
                <label class="form-label" for="q">Search employees</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code or name">
            </div>

            <div class="col-8 col-lg-4">
                <label class="form-label" for="department">Department</label>
                <select class="form-select" id="department" name="department">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= esc($department, 'attr') ?>" <?= $filters['department'] === $department ? 'selected' : '' ?>>
                            <?= esc($department) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('payroll/runs/' . $run['id']) ?>" title="Clear filters">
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
            <i class="bi bi-people me-2"></i>
            <?php if ($total === 0): ?>
                No payroll items
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>-<?= esc((string) $rangeEnd) ?> of <?= esc((string) $total) ?>
            <?php endif; ?>
        </span>
        <span class="text-muted small">Amounts are stored on the item snapshot.</span>
    </div>

    <?php if ($items === []): ?>
        <div class="empty-state">
            <i class="bi bi-people"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No items match these filters' : 'No payroll items calculated yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters
                    ? 'Try a different employee or department.'
                    : 'Run calculation to create the employee snapshots.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 payroll-items-table">
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Department</th>
                        <th scope="col" class="text-end">Days</th>
                        <th scope="col" class="text-end">Basic</th>
                        <th scope="col" class="text-end">Gross</th>
                        <th scope="col" class="text-end">Deductions</th>
                        <th scope="col" class="text-end">Tax</th>
                        <th scope="col" class="text-end">Net</th>
                        <th scope="col" class="text-end">Breakdown</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php $collapseId = 'item-detail-' . (int) $item['id']; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($item['employee_name_snapshot']) ?></div>
                                <div class="text-muted small"><span class="employee-code"><?= esc($item['employee_code_snapshot']) ?></span></div>
                                <?php if ($item['warnings'] !== []): ?>
                                    <span class="badge text-bg-warning mt-1"><?= esc((string) count($item['warnings'])) ?> warning<?= count($item['warnings']) === 1 ? '' : 's' ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= $item['department_snapshot'] !== null ? esc($item['department_snapshot']) : '<span class="text-muted">Not assigned</span>' ?></td>
                            <td class="text-end">
                                <div><?= esc(number_format((float) $item['paid_days'], 2)) ?> paid</div>
                                <div class="text-muted small">
                                    <?= esc(number_format((float) $item['unpaid_days'], 2)) ?> unpaid
                                    &middot; <?= esc(number_format((float) $item['attendance_days'], 0)) ?> recorded
                                </div>
                            </td>
                            <td class="text-end"><?= esc(bdt($item['basic_salary_snapshot'])) ?></td>
                            <td class="text-end"><?= esc(bdt($item['gross_earnings'])) ?></td>
                            <td class="text-end text-danger-emphasis"><?= esc(bdt($item['total_deductions'])) ?></td>
                            <td class="text-end">
                                <div><?= esc(bdt($item['income_tax'])) ?></div>
                                <?php if ($item['tax_override_reason'] !== null && $item['tax_override_reason'] !== ''): ?>
                                    <span class="badge text-bg-warning">Override</span>
                                <?php endif; ?>
                                <?php if ($canOverrideTax): ?>
                                    <button class="btn btn-link btn-sm p-0" type="button"
                                            data-bs-toggle="modal" data-bs-target="#taxOverrideModal"
                                            data-override-action="<?= esc(site_url('payroll/runs/' . $run['id'] . '/items/' . $item['id'] . '/tax-override'), 'attr') ?>"
                                            data-override-employee="<?= esc($item['employee_name_snapshot'], 'attr') ?>"
                                            data-override-amount="<?= esc($item['income_tax'], 'attr') ?>"
                                            data-override-current="<?= esc(bdt($item['income_tax']), 'attr') ?>">
                                        Override tax
                                    </button>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-semibold"><?= esc(bdt($item['net_salary'])) ?></td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <?php if (in_array((string) $run['status'], ['finalized', 'published'], true) && auth_can('payslip.view')): ?>
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="<?= site_url('payroll/items/' . $item['id'] . '/payslip') ?>"
                                           title="View payslip">
                                            <i class="bi bi-file-earmark-text"></i>
                                        </a>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-outline-secondary" type="button"
                                            data-bs-toggle="collapse" data-bs-target="#<?= esc($collapseId, 'attr') ?>"
                                            aria-expanded="false" aria-controls="<?= esc($collapseId, 'attr') ?>">
                                        <i class="bi bi-list-ul me-1"></i>Lines
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr class="border-0">
                            <td colspan="9" class="p-0 border-0">
                                <div class="collapse" id="<?= esc($collapseId, 'attr') ?>">
                                    <div class="p-3 bg-light-subtle border-top">
                                        <?php if ($item['warnings'] !== []): ?>
                                            <div class="alert alert-warning py-2 small mb-2">
                                                <div class="fw-semibold mb-1">Item warnings</div>
                                                <ul class="mb-0 ps-3">
                                                    <?php foreach ($item['warnings'] as $warning): ?>
                                                        <li><?= esc((string) ($warning['message'] ?? '')) ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </div>
                                        <?php endif; ?>

                                        <?php
                                        $taxSnapshot   = $item['tax_snapshot'];
                                        $taxCalc       = is_array($taxSnapshot['calculation'] ?? null) ? $taxSnapshot['calculation'] : [];
                                        $taxSlabs      = is_array($taxCalc['slab_breakdown'] ?? null) ? $taxCalc['slab_breakdown'] : [];
                                        $taxRules      = is_array($taxCalc['rule_breakdown'] ?? null) ? $taxCalc['rule_breakdown'] : [];
                                        ?>
                                        <?php if ($taxSnapshot !== []): ?>
                                            <div class="border rounded bg-white p-2 mb-2 small">
                                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                                    <span class="fw-semibold">
                                                        <i class="bi bi-percent me-1"></i>Tax snapshot
                                                    </span>
                                                    <span class="badge text-bg-light">
                                                        <?= esc((string) ($taxSnapshot['version_label'] ?? '')) ?>
                                                        &middot; <?= esc((string) ($taxSnapshot['tax_year'] ?? '')) ?>
                                                    </span>
                                                </div>

                                                <?php if ($item['tax_override_reason'] !== null && $item['tax_override_reason'] !== ''): ?>
                                                    <div class="alert alert-warning py-2 px-2 mb-2">
                                                        <div class="fw-semibold">Tax override applied</div>
                                                        <div>
                                                            Current tax: <?= esc(bdt($item['income_tax'])) ?>.
                                                            Rule-calculated tax was <?= esc(bdt($taxCalc['tax'] ?? '0.00')) ?>.
                                                        </div>
                                                        <div>Reason: <?= esc((string) $item['tax_override_reason']) ?></div>
                                                        <?php if ($item['tax_override_at'] !== null): ?>
                                                            <div class="text-muted"><?= esc(app_datetime($item['tax_override_at'])) ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <div class="d-flex flex-wrap gap-3 mb-2">
                                                    <span>Taxable income: <strong><?= esc(bdt($taxCalc['taxable_income'] ?? '0.00')) ?></strong></span>
                                                    <span>After reductions: <strong><?= esc(bdt($taxCalc['taxable_after_reductions'] ?? '0.00')) ?></strong></span>
                                                    <span>Gross tax: <strong><?= esc(bdt($taxCalc['gross_tax'] ?? '0.00')) ?></strong></span>
                                                    <span>Exemptions: <strong><?= esc(bdt($taxCalc['exemption'] ?? '0.00')) ?></strong></span>
                                                    <span>Rebates: <strong><?= esc(bdt($taxCalc['rebate'] ?? '0.00')) ?></strong></span>
                                                    <span>Cap: <strong><?= $taxCalc['cap'] === null ? 'None' : esc(bdt($taxCalc['cap'])) ?></strong></span>
                                                    <span>Rule tax: <strong><?= esc(bdt($taxCalc['tax'] ?? '0.00')) ?></strong></span>
                                                </div>

                                                <?php if ($taxSlabs !== []): ?>
                                                    <div class="table-responsive mb-2">
                                                        <table class="table table-sm table-borderless align-middle mb-0">
                                                            <thead>
                                                                <tr>
                                                                    <th scope="col">Slab</th>
                                                                    <th scope="col" class="text-end">Rate</th>
                                                                    <th scope="col" class="text-end">Taxable</th>
                                                                    <th scope="col" class="text-end">Tax</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php foreach ($taxSlabs as $slab): ?>
                                                                    <tr>
                                                                        <td>
                                                                            <?= esc(bdt($slab['lower_limit'] ?? '0.00')) ?>
                                                                            <?= ($slab['upper_limit'] ?? null) === null ? 'and above' : 'to ' . esc(bdt($slab['upper_limit'])) ?>
                                                                        </td>
                                                                        <td class="text-end"><?= esc((string) ($slab['rate_percent'] ?? '0')) ?>%</td>
                                                                        <td class="text-end"><?= esc(bdt($slab['taxable_amount'] ?? '0.00')) ?></td>
                                                                        <td class="text-end"><?= esc(bdt($slab['tax_amount'] ?? '0.00')) ?></td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if ($taxRules !== []): ?>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <?php foreach ($taxRules as $rule): ?>
                                                            <span class="badge text-bg-light fw-normal">
                                                                <?= esc((string) ($rule['rule_code'] ?? '')) ?>
                                                                (<?= esc(ucfirst((string) ($rule['rule_type'] ?? ''))) ?>):
                                                                <?= esc(bdt($rule['applied_amount'] ?? '0.00')) ?>
                                                            </span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($canManagePayments ?? false): ?>
                                            <form class="border rounded bg-white p-2 mb-2"
                                                  method="post"
                                                  action="<?= site_url('payroll/runs/' . $run['id'] . '/items/' . $item['id'] . '/payment-status') ?>">
                                                <?= csrf_field() ?>
                                                <div class="row g-2 align-items-end">
                                                    <div class="col-12 col-md-4">
                                                        <div class="fw-semibold small">
                                                            <i class="bi bi-credit-card me-1"></i>Payment status
                                                        </div>
                                                        <div class="text-muted small">Manual MVP tracking; salary snapshots are unchanged.</div>
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label small mb-1" for="payment-status-<?= esc((string) $item['id'], 'attr') ?>">Status</label>
                                                        <select class="form-select form-select-sm"
                                                                id="payment-status-<?= esc((string) $item['id'], 'attr') ?>"
                                                                name="payment_status">
                                                            <?php foreach ($paymentStatuses as $value => $label): ?>
                                                                <option value="<?= esc((string) $value, 'attr') ?>"
                                                                    <?= (string) $item['payment_status'] === (string) $value ? 'selected' : '' ?>>
                                                                    <?= esc((string) $label) ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label small mb-1" for="payment-date-<?= esc((string) $item['id'], 'attr') ?>">Payment date</label>
                                                        <input type="date" class="form-control form-control-sm"
                                                               id="payment-date-<?= esc((string) $item['id'], 'attr') ?>"
                                                               name="payment_date"
                                                               value="<?= esc((string) ($item['payment_date'] ?? ''), 'attr') ?>">
                                                    </div>
                                                    <div class="col-12 col-md-2">
                                                        <button class="btn btn-sm btn-outline-dark w-100" type="submit">Save</button>
                                                    </div>
                                                </div>
                                            </form>
                                        <?php endif; ?>

                                        <div class="table-responsive">
                                            <table class="table table-sm align-middle mb-0">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Type</th>
                                                        <th scope="col">Component</th>
                                                        <th scope="col" class="text-end">Amount</th>
                                                        <th scope="col" class="text-end">Taxable</th>
                                                        <th scope="col">Calculation details</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($item['lines'] as $line): ?>
                                                        <tr>
                                                            <td>
                                                                <span class="badge <?= esc($lineBadge((string) $line['line_type']), 'attr') ?>">
                                                                    <?= esc(ucfirst(str_replace('_', ' ', (string) $line['line_type']))) ?>
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <div><?= esc($line['component_name_snapshot']) ?></div>
                                                                <div class="text-muted small"><?= esc($line['component_code_snapshot']) ?></div>
                                                            </td>
                                                            <td class="text-end"><?= esc(bdt($line['amount'])) ?></td>
                                                            <td class="text-end"><?= (int) $line['taxable_snapshot'] === 1 ? 'Yes' : 'No' ?></td>
                                                            <td>
                                                                <div class="d-flex flex-wrap gap-1">
                                                                    <?php foreach ($line['details'] as $key => $value): ?>
                                                                        <?php if (! is_scalar($value)) { continue; } ?>
                                                                        <span class="badge text-bg-light fw-normal">
                                                                            <?= esc($detailLabel((string) $key)) ?>:
                                                                            <?= esc((string) $value) ?>
                                                                        </span>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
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

<?php if ($canFinalize): ?>
    <div class="modal fade" id="finalizeModal" tabindex="-1" aria-labelledby="finalizeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?= site_url('payroll/runs/' . $run['id'] . '/finalize') ?>" data-loading>
                    <?= csrf_field() ?>
                    <div class="modal-header">
                        <h5 class="modal-title" id="finalizeModalLabel">Finalize payroll</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">You are about to lock this payroll run.</p>
                        <dl class="row mb-3 small">
                            <dt class="col-5">Period</dt>
                            <dd class="col-7"><?= esc($run['period_code']) ?></dd>
                            <dt class="col-5">Employees</dt>
                            <dd class="col-7"><?= esc((string) $totals['employee_count']) ?></dd>
                            <dt class="col-5">Total net pay</dt>
                            <dd class="col-7 fw-semibold"><?= esc(bdt($totals['net_total'])) ?></dd>
                        </dl>
                        <div class="alert alert-warning small mb-3">
                            <i class="bi bi-lock me-1"></i>
                            Finalized items and lines become read-only and the period is closed.
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="finalizeConfirm" name="confirm" required>
                            <label class="form-check-label" for="finalizeConfirm">
                                I have reviewed the totals and warnings and confirm finalization.
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-lock me-1"></i>Finalize and lock
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($canReverse): ?>
    <div class="modal fade" id="reverseModal" tabindex="-1" aria-labelledby="reverseModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?= site_url('payroll/runs/' . $run['id'] . '/reverse') ?>" data-loading>
                    <?= csrf_field() ?>
                    <div class="modal-header">
                        <h5 class="modal-title" id="reverseModalLabel">Reverse payroll run</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger small">
                            Reversing keeps the locked snapshot for audit but marks this run reversed and reopens the period
                            so a corrected run can be created.
                        </div>
                        <label class="form-label" for="reversal_reason">Reason <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="reversal_reason" name="reversal_reason" rows="3"
                                  minlength="5" maxlength="500" required
                                  placeholder="Explain why this finalized payroll must be reversed."><?= esc(old('reversal_reason')) ?></textarea>
                        <div class="form-text">5 to 500 characters. This reason is written to the audit log.</div>
                        <?php if (isset($errors['reversal_reason'])): ?>
                            <div class="text-danger small mt-1"><?= esc($errors['reversal_reason']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Reverse run
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($canOverrideTax): ?>
    <div class="modal fade" id="taxOverrideModal" tabindex="-1" aria-labelledby="taxOverrideModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="" id="taxOverrideForm" data-loading>
                    <?= csrf_field() ?>
                    <div class="modal-header">
                        <h5 class="modal-title" id="taxOverrideModalLabel">Override income tax</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-warning small">
                            Overrides are written to the audit log with the reason you provide. The run returns to
                            calculated status and must be reviewed again before finalization.
                        </div>
                        <p class="mb-2 small">
                            Employee: <strong id="taxOverrideEmployee"></strong><br>
                            Rule-calculated tax: <strong id="taxOverrideCurrent"></strong>
                        </p>
                        <div class="mb-3">
                            <label class="form-label" for="tax_amount">Override tax amount <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" class="form-control" id="tax_amount" name="tax_amount"
                                   required value="<?= esc(old('tax_amount')) ?>">
                            <div class="form-text">Use a decimal amount such as 1250.00. Zero is allowed.</div>
                            <?php if (isset($errors['tax_amount'])): ?>
                                <div class="text-danger small mt-1"><?= esc($errors['tax_amount']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="form-label" for="override_reason">Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="override_reason" name="override_reason" rows="3"
                                      minlength="5" maxlength="255" required
                                      placeholder="Explain why this tax amount differs from the configured rules."><?= esc(old('override_reason')) ?></textarea>
                            <div class="form-text">5 to 255 characters. This reason is written to the audit log.</div>
                            <?php if (isset($errors['override_reason'])): ?>
                                <div class="text-danger small mt-1"><?= esc($errors['override_reason']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">
                            <i class="bi bi-pencil-square me-1"></i>Save override
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var modal = document.getElementById('taxOverrideModal');

            if (!modal) {
                return;
            }

            modal.addEventListener('show.bs.modal', function (event) {
                var trigger = event.relatedTarget;

                if (!trigger) {
                    return;
                }

                document.getElementById('taxOverrideForm').setAttribute('action', trigger.getAttribute('data-override-action'));
                document.getElementById('taxOverrideEmployee').textContent = trigger.getAttribute('data-override-employee');
                document.getElementById('taxOverrideCurrent').textContent = trigger.getAttribute('data-override-current');
                document.getElementById('tax_amount').value = trigger.getAttribute('data-override-amount');
            });
        });
    </script>
<?php endif; ?>
<?= $this->endSection() ?>
