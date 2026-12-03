<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$name      = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
$canUpdate = auth_can('salary.update');

$statusBadge = static function (string $status): string {
    return match ($status) {
        'active'     => 'text-bg-success',
        'draft'      => 'text-bg-warning',
        'superseded' => 'text-bg-secondary',
        default      => 'text-bg-light',
    };
};
?>
<div class="page-heading">
    <div class="d-flex align-items-center gap-3">
        <span class="avatar avatar-lg"><?= esc(initials($name)) ?></span>
        <div>
            <span class="eyebrow">Salary history</span>
            <h2 class="mb-1"><?= esc($name) ?></h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="employee-code"><?= esc($employee['employee_code']) ?></span>
                <span class="text-muted small">
                    <?= esc($employee['designation_name'] ?? 'No designation') ?>
                    <?= $employee['department_name'] !== null ? '· ' . esc($employee['department_name']) : '' ?>
                </span>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id']) ?>">
            <i class="bi bi-arrow-left me-2"></i>Employee profile
        </a>
        <?php if ($canUpdate && $employee['employment_status'] === 'active'): ?>
            <a class="btn btn-primary" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures/create') ?>">
                <i class="bi bi-plus-lg me-2"></i>New structure
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($employee['employment_status'] !== 'active'): ?>
    <div class="alert alert-warning">
        <i class="bi bi-info-circle me-2"></i>
        This employee is <?= esc(employment_status_label((string) $employee['employment_status'])) ?>. Salary history stays visible, but new structures cannot be created.
    </div>
<?php endif; ?>

<?php if ($current !== null): ?>
    <?php $currentIsFuture = (string) $current['effective_from'] > date('Y-m-d'); ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-8">
            <div class="card app-card h-100">
                <div class="card-header">
                    <span><i class="bi bi-cash-coin me-2"></i><?= $currentIsFuture ? 'Scheduled salary' : 'Current salary' ?></span>
                    <span class="badge <?= $currentIsFuture ? 'text-bg-warning' : 'text-bg-success' ?>">
                        <?= $currentIsFuture ? 'Starts ' . esc(app_date($current['effective_from'])) : 'Active' ?>
                    </span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Basic</div>
                            <div class="fw-semibold"><?= esc(bdt($current['totals']['basic'])) ?></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Earnings</div>
                            <div class="fw-semibold text-success-emphasis"><?= esc(bdt($current['totals']['earnings'])) ?></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Deductions</div>
                            <div class="fw-semibold text-danger-emphasis"><?= esc(bdt($current['totals']['deductions'])) ?></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="text-muted small">Net pay</div>
                            <div class="fw-bold"><?= esc(bdt($current['totals']['net'])) ?></div>
                        </div>
                    </div>

                    <hr>

                    <dl class="detail-list mb-0">
                        <dt>Gross</dt>
                        <dd><?= esc(bdt($current['totals']['gross'])) ?></dd>
                        <dt>Effective from</dt>
                        <dd><?= esc(app_date($current['effective_from'])) ?></dd>
                        <dt>Effective to</dt>
                        <dd><?= $current['effective_to'] !== null ? esc(app_date($current['effective_to'])) : '<span class="text-muted">Open-ended</span>' ?></dd>
                    </dl>
                </div>
                <div class="card-footer d-flex justify-content-end gap-2">
                    <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('salary-structures/' . $current['id']) ?>">
                        View details
                    </a>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card app-card h-100">
                <div class="card-header">
                    <span><i class="bi bi-list-check me-2"></i>Current components</span>
                </div>
                <div class="card-body">
                    <?php if ($current['items'] === []): ?>
                        <p class="text-muted mb-0">Basic salary only. No additional earning or deduction lines.</p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0 salary-lines">
                            <?php foreach ($current['items'] as $item): ?>
                                <?php $isEarning = $item['component_type'] === 'earning'; ?>
                                <li class="d-flex justify-content-between gap-2 py-1">
                                    <span>
                                        <span class="badge <?= $isEarning ? 'text-bg-success-subtle' : 'text-bg-danger-subtle' ?>">
                                            <?= $isEarning ? 'Earning' : 'Deduction' ?>
                                        </span>
                                        <?= esc($item['component_name']) ?>
                                    </span>
                                    <span class="fw-semibold text-nowrap"><?= esc(bdt($item['amount_formatted'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card app-card">
    <div class="card-header">
        <span><i class="bi bi-clock-history me-2"></i>Structure history</span>
        <span class="text-muted small"><?= esc((string) count($structures)) ?> record<?= count($structures) === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($structures === []): ?>
        <div class="empty-state">
            <i class="bi bi-cash-stack"></i>
            <p class="mb-1 fw-semibold">No salary structure yet</p>
            <p class="text-muted small mb-3">Create the first structure to define this employee's basic salary and components.</p>
            <?php if ($canUpdate && $employee['employment_status'] === 'active'): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures/create') ?>">
                    Set up salary
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Effective from</th>
                        <th scope="col">Effective to</th>
                        <th scope="col" class="text-end">Basic</th>
                        <th scope="col" class="text-end">Gross</th>
                        <th scope="col" class="text-end">Net</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($structures as $structure): ?>
                        <?php $status = (string) $structure['status']; ?>
                        <tr>
                            <td><?= esc(app_date($structure['effective_from'])) ?></td>
                            <td><?= $structure['effective_to'] !== null ? esc(app_date($structure['effective_to'])) : '<span class="text-muted">Open-ended</span>' ?></td>
                            <td class="text-end"><?= esc(bdt($structure['totals']['basic'])) ?></td>
                            <td class="text-end"><?= esc(bdt($structure['totals']['gross'])) ?></td>
                            <td class="text-end fw-semibold"><?= esc(bdt($structure['totals']['net'])) ?></td>
                            <td>
                                <span class="badge <?= esc($statusBadge($status), 'attr') ?>">
                                    <?= esc(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a class="btn btn-outline-secondary" href="<?= site_url('salary-structures/' . $structure['id']) ?>">View</a>
                                    <?php if ($canUpdate && $status === 'draft'): ?>
                                        <a class="btn btn-outline-secondary" href="<?= site_url('salary-structures/' . $structure['id'] . '/edit') ?>">Edit</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
