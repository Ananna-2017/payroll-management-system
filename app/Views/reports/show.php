<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$isRunScope = ($report['scope'] ?? 'run') === 'run';
$run        = is_array($report['run'] ?? null) ? $report['run'] : null;
$columns    = is_array($report['columns'] ?? null) ? $report['columns'] : [];
$rows       = is_array($report['rows'] ?? null) ? $report['rows'] : [];
$summary    = is_array($report['summary'] ?? null) ? $report['summary'] : [];
$reconciliation = is_array($report['reconciliation'] ?? null) ? $report['reconciliation'] : [];
$showPayment = in_array($reportKey, ['salary-register', 'payment-status'], true);

$formatValue = static function (mixed $value, string $format): string {
    if ($value === null || $value === '') {
        return '—';
    }

    return match ($format) {
        'money', 'money_optional' => bdt((string) $value),
        'int'   => number_format((float) $value),
        'days'  => number_format((float) $value, 2),
        'number' => number_format((float) $value, 2),
        'percent' => number_format((float) $value, 1) . '%',
        'date'  => app_date((string) $value),
        default => (string) $value,
    };
};

$formatSummary = static function (array $item) use ($formatValue): string {
    return $formatValue($item['value'] ?? null, (string) ($item['format'] ?? 'text'));
};
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Reports</span>
        <h2><?= esc((string) $report['label']) ?></h2>
        <p class="text-muted mb-0"><?= esc((string) $report['description']) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canExport && $report['ok']): ?>
            <a class="btn btn-dark" href="<?= esc($exportUrl, 'attr') ?>">
                <i class="bi bi-file-earmark-arrow-down me-2"></i>Export CSV
            </a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= site_url('reports') ?>">
            <i class="bi bi-arrow-left me-2"></i>All reports
        </a>
    </div>
</div>

<?php if (! $report['ok']): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2">
        <i class="bi bi-exclamation-triangle mt-1"></i>
        <div>
            <div class="fw-semibold">This report cannot be generated yet.</div>
            <ul class="mb-0 ps-3 small">
                <?php foreach (($report['errors'] ?? []) as $message): ?>
                    <li><?= esc((string) $message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form class="card app-card filter-card mb-3" method="get" action="<?= esc($reportUrl, 'attr') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <?php if ($isRunScope): ?>
                <div class="col-12 col-lg-4">
                    <label class="form-label" for="run_id">Finalized payroll run</label>
                    <select class="form-select" id="run_id" name="run_id">
                        <?php if ($runs === []): ?>
                            <option value="">No finalized runs</option>
                        <?php else: ?>
                            <?php foreach ($runs as $option): ?>
                                <option value="<?= esc((string) $option['id'], 'attr') ?>"
                                    <?= ($filters['run_id'] ?? null) === (int) $option['id'] ? 'selected' : '' ?>>
                                    <?= esc((string) $option['period_code']) ?>
                                    <?= (int) $option['run_number'] > 1 ? ' · run #' . esc((string) $option['run_number']) : '' ?>
                                    · <?= esc(ucfirst((string) $option['status'])) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            <?php else: ?>
                <div class="col-6 col-lg-3">
                    <label class="form-label" for="month">Month</label>
                    <input type="month" class="form-control" id="month" name="month"
                           value="<?= esc((string) ($filters['month'] ?? ''), 'attr') ?>">
                </div>
            <?php endif; ?>

            <div class="col-6 col-lg-3">
                <label class="form-label" for="department_id">Department</label>
                <select class="form-select" id="department_id" name="department_id">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= esc((string) $department['id'], 'attr') ?>"
                            <?= ($filters['department_id'] ?? null) === (int) $department['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $department['department_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-3">
                <label class="form-label" for="employee_id">Employee</label>
                <select class="form-select" id="employee_id" name="employee_id">
                    <option value="">All employees</option>
                    <?php foreach ($employees as $employee): ?>
                        <option value="<?= esc((string) $employee['id'], 'attr') ?>"
                            <?= ($filters['employee_id'] ?? null) === (int) $employee['id'] ? 'selected' : '' ?>>
                            <?= esc((string) $employee['employee_code']) ?>
                            · <?= esc(trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($isRunScope && $showPayment): ?>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="payment_status">Payment status</label>
                    <select class="form-select" id="payment_status" name="payment_status">
                        <option value="">All statuses</option>
                        <?php foreach ($paymentStatuses as $value => $label): ?>
                            <option value="<?= esc((string) $value, 'attr') ?>"
                                <?= ($filters['payment_status'] ?? null) === (string) $value ? 'selected' : '' ?>>
                                <?= esc((string) $label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-6 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Apply
                </button>
                <a class="btn btn-outline-secondary" href="<?= esc($reportUrl, 'attr') ?>" title="Clear filters">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </div>
    </div>
</form>

<?php if ($run !== null): ?>
    <div class="card app-card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="fw-semibold">
                    <?= esc((string) $run['period_code']) ?>
                    <?= (int) $run['run_number'] > 1 ? ' · run #' . esc((string) $run['run_number']) : '' ?>
                    <span class="badge text-bg-success ms-1"><?= esc(ucfirst((string) $run['status'])) ?></span>
                </div>
                <div class="text-muted small">
                    <?= esc(app_date((string) $run['period_start'])) ?> – <?= esc(app_date((string) $run['period_end'])) ?>
                    · Tax rules <?= esc((string) ($run['tax_rule_version'] ?? 'none')) ?>
                    <?php if (! empty($run['tax_rule_placeholder'])): ?>
                        <span class="badge text-bg-warning ms-1">Placeholder rules</span>
                    <?php endif; ?>
                </div>
            </div>
            <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('payroll/runs/' . $run['id']) ?>">
                Open payroll run
            </a>
        </div>
    </div>
<?php endif; ?>

<?php if ($summary !== []): ?>
    <div class="row g-3 mb-3">
        <?php foreach ($summary as $item): ?>
            <div class="col-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon text-bg-light"><i class="bi bi-graph-up"></i></div>
                    <div>
                        <div class="stat-label"><?= esc((string) ($item['label'] ?? 'Total')) ?></div>
                        <div class="stat-value stat-value-sm"><?= esc($formatSummary($item)) ?></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($reconciliation !== []): ?>
    <?php $reconciled = $report['reconciles'] === true; ?>
    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-check2-square me-2"></i>Reconciliation to payroll snapshot totals</span>
            <span class="badge <?= $reconciled ? 'text-bg-success' : 'text-bg-danger' ?>">
                <?= $reconciled ? 'Reconciled' : 'Difference detected' ?>
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Measure</th>
                        <th scope="col" class="text-end">Snapshot total</th>
                        <th scope="col" class="text-end">Report total</th>
                        <th scope="col" class="text-end">Difference</th>
                        <th scope="col" class="text-end">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reconciliation as $line): ?>
                        <tr>
                            <td><?= esc((string) $line['label']) ?></td>
                            <td class="text-end"><?= esc(bdt((string) $line['expected'])) ?></td>
                            <td class="text-end"><?= esc(bdt((string) $line['actual'])) ?></td>
                            <td class="text-end"><?= esc(bdt((string) $line['difference'])) ?></td>
                            <td class="text-end">
                                <span class="badge <?= $line['ok'] ? 'text-bg-success' : 'text-bg-danger' ?>">
                                    <?= $line['ok'] ? 'OK' : 'Check' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card app-card">
    <div class="card-header">
        <span>
            <i class="bi <?= esc((string) $report['icon'], 'attr') ?> me-2"></i>
            <?= esc((string) $report['label']) ?>
        </span>
        <span class="text-muted small"><?= esc((string) count($rows)) ?> row<?= count($rows) === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($rows === []): ?>
        <div class="empty-state">
            <i class="bi bi-inbox"></i>
            <p class="mb-1 fw-semibold">No data for this report</p>
            <p class="text-muted small mb-0"><?= esc((string) $report['empty_message']) ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <?php foreach ($columns as $column): ?>
                            <th scope="col" class="text-<?= esc((string) ($column['align'] ?? 'start'), 'attr') ?>">
                                <?= esc((string) $column['label']) ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($columns as $column): ?>
                                <?php
                                $key    = (string) $column['key'];
                                $format = (string) ($column['format'] ?? 'text');
                                $value  = $row[$key] ?? null;
                                ?>
                                <td class="text-<?= esc((string) ($column['align'] ?? 'start'), 'attr') ?>">
                                    <?php if ($format === 'text' && $key === 'payment_label'): ?>
                                        <span class="badge <?= esc(\App\Models\PayrollItemModel::paymentBadgeClass((string) $row['payment_status']), 'attr') ?>">
                                            <?= esc((string) $value) ?>
                                        </span>
                                    <?php else: ?>
                                        <?= esc($formatValue($value, $format)) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<p class="text-muted small mt-3 mb-0">
    Payroll reports only include finalized or published runs. Attendance and leave reports read operational records for the
    selected month. Exports are limited to the current filters and recorded in the audit log.
</p>
<?= $this->endSection() ?>
