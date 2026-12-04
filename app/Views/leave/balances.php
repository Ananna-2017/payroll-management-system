<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$yearOptions = range((int) date('Y') + 1, (int) date('Y') - 5);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Leave</span>
        <h2>Leave balances</h2>
        <p class="text-muted mb-0">
            Balances are derived from each type's annual entitlement minus approved leave that starts in the selected year.
            Pending and rejected requests do not reduce a balance.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('leave') ?>">
            <i class="bi bi-arrow-left me-2"></i>Leave records
        </a>
    </div>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('leave/balances') ?>">
    <?php if ($filters['employee_id'] !== null && $filters['employee_id'] > 0): ?>
        <input type="hidden" name="employee_id" value="<?= esc((string) $filters['employee_id'], 'attr') ?>">
    <?php endif; ?>

    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-lg-2">
                <label class="form-label" for="year">Leave year</label>
                <select class="form-select" id="year" name="year">
                    <?php foreach ($yearOptions as $option): ?>
                        <option value="<?= esc((string) $option, 'attr') ?>" <?= $year === $option ? 'selected' : '' ?>>
                            <?= esc((string) $option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-lg-5">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code, name or email">
            </div>

            <?php if ($canViewAll): ?>
                <div class="col-8 col-lg-3">
                    <label class="form-label" for="department_id">Department</label>
                    <select class="form-select" id="department_id" name="department_id">
                        <option value="">All departments</option>
                        <?php foreach ($departments as $department): ?>
                            <option value="<?= esc((string) $department['id'], 'attr') ?>"
                                <?= $filters['department_id'] === (int) $department['id'] ? 'selected' : '' ?>>
                                <?= esc($department['department_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>View
                </button>
                <?php if ($filters['q'] !== '' || $filters['department_id'] !== null): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('leave/balances?year=' . $year) ?>" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-4">
        <div class="stat-card">
            <div class="stat-icon text-bg-primary-subtle"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-label">Employees</div>
                <div class="stat-value"><?= esc((string) count($rows)) ?></div>
                <div class="stat-meta">Active employees in this view</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-4">
        <div class="stat-card">
            <div class="stat-icon text-bg-success-subtle"><i class="bi bi-calendar-check"></i></div>
            <div>
                <div class="stat-label">Entitlement</div>
                <div class="stat-value"><?= esc(leave_days($totals['entitlement'])) ?></div>
                <div class="stat-meta">Days across entitlement-bearing types</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-4">
        <div class="stat-card">
            <div class="stat-icon text-bg-warning-subtle"><i class="bi bi-calendar-x"></i></div>
            <div>
                <div class="stat-label">Used / remaining</div>
                <div class="stat-value"><?= esc(leave_days($totals['used'])) ?> / <?= esc(leave_days($totals['remaining'])) ?></div>
                <div class="stat-meta">Approved leave days in <?= esc((string) $year) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card app-card">
    <div class="card-header">
        <span><i class="bi bi-wallet2 me-2"></i><?= esc((string) $year) ?> balances</span>
        <span class="text-muted small">Remaining days, with used / entitlement below</span>
    </div>

    <?php if ($rows === []): ?>
        <div class="empty-state">
            <i class="bi bi-wallet2"></i>
            <p class="mb-1 fw-semibold">No employees found</p>
            <p class="text-muted small mb-0">Adjust the filters or add active employees first.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 leave-balance-table">
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <?php foreach ($types as $type): ?>
                            <th scope="col" class="text-end">
                                <?= esc($type['name']) ?>
                                <div class="text-muted small fw-normal">
                                    <?= (int) $type['is_paid'] === 1 ? 'Paid' : 'Unpaid' ?>
                                </div>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $employee = $row['employee'];
                        $name = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($name) ?></div>
                                <div class="text-muted small">
                                    <span class="employee-code"><?= esc($employee['employee_code']) ?></span>
                                    <?= $employee['department_name'] !== null ? ' · ' . esc($employee['department_name']) : '' ?>
                                </div>
                            </td>
                            <?php foreach ($row['types'] as $balance): ?>
                                <td class="text-end">
                                    <?php if ($balance['entitlement'] === null): ?>
                                        <span class="text-muted">No entitlement</span>
                                        <div class="text-muted small"><?= esc(leave_days($balance['used'])) ?> used</div>
                                    <?php else: ?>
                                        <span class="fw-semibold <?= $balance['remaining'] < 0 ? 'text-danger-emphasis' : '' ?>">
                                            <?= esc(leave_days($balance['remaining'])) ?>
                                        </span>
                                        <div class="text-muted small">
                                            <?= esc(leave_days($balance['used'])) ?> / <?= esc(leave_days($balance['entitlement'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer text-muted small">
            Negative remaining values mean approved leave exceeds the current annual entitlement.
            Balances are recalculated on every request; no stored balance rows are used.
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
