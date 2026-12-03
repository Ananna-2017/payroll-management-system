<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$status       = (string) $structure['status'];
$isDraft      = $status === 'draft';
$isActive     = $status === 'active';
$isFuture     = $isActive && (string) $structure['effective_from'] > date('Y-m-d');
$name         = trim((string) $structure['first_name'] . ' ' . (string) ($structure['last_name'] ?? ''));
$canUpdate    = auth_can('salary.update');
$badge        = match ($status) {
    'active'     => 'text-bg-success',
    'draft'      => 'text-bg-warning',
    'superseded' => 'text-bg-secondary',
    default      => 'text-bg-light',
};
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Salary structure · <?= esc($structure['employee_code']) ?></span>
        <h2 class="mb-1">
            Effective <?= esc(app_date($structure['effective_from'])) ?>
            <span class="badge <?= esc($badge, 'attr') ?> align-middle"><?= esc(ucfirst($status)) ?></span>
        </h2>
        <p class="text-muted mb-0">
            <a href="<?= site_url('employees/' . $structure['employee_id']) ?>"><?= esc($name) ?></a>
            <?= $structure['department_name'] !== null ? ' · ' . esc($structure['department_name']) : '' ?>
            <?= $structure['designation_name'] !== null ? ' · ' . esc($structure['designation_name']) : '' ?>
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $structure['employee_id'] . '/salary-structures') ?>">
            <i class="bi bi-clock-history me-2"></i>Salary history
        </a>
        <?php if ($canUpdate && $isDraft): ?>
            <a class="btn btn-outline-secondary" href="<?= site_url('salary-structures/' . $structure['id'] . '/edit') ?>">
                <i class="bi bi-pencil me-2"></i>Edit draft
            </a>
            <form method="post" action="<?= site_url('salary-structures/' . $structure['id'] . '/activate') ?>"
                  data-confirm="Activate this salary structure effective <?= esc($structure['effective_from'], 'attr') ?>? The previous structure will be closed the day before.">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-check2-circle me-2"></i>Activate
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($isDraft): ?>
    <div class="alert alert-warning">
        <i class="bi bi-info-circle me-2"></i>
        This structure is a draft and does not affect payroll. Activate it to make it effective. Activation requires a date that does not overlap existing history.
    </div>
<?php elseif ($isFuture): ?>
    <div class="alert alert-info">
        <i class="bi bi-calendar-check me-2"></i>
        This structure is active from <?= esc(app_date($structure['effective_from'])) ?>. The previous structure remains effective until the day before.
    </div>
<?php elseif ($isActive): ?>
    <div class="alert alert-success">
        <i class="bi bi-check-circle me-2"></i>
        This is the current active salary structure. Active structures are immutable; create a new structure to change salary.
    </div>
<?php else: ?>
    <div class="alert alert-secondary">
        <i class="bi bi-archive me-2"></i>
        This structure has been superseded. It is preserved unchanged for payroll history and reporting.
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-12 col-lg-8">
        <div class="card app-card h-100">
            <div class="card-header">
                <span><i class="bi bi-cash-coin me-2"></i>Summary</span>
                <span class="text-muted small">Basic salary is taxable in this preview.</span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Basic</div>
                        <div class="fw-semibold"><?= esc(bdt($structure['totals']['basic'])) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Earnings</div>
                        <div class="fw-semibold text-success-emphasis"><?= esc(bdt($structure['totals']['earnings'])) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Deductions</div>
                        <div class="fw-semibold text-danger-emphasis"><?= esc(bdt($structure['totals']['deductions'])) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Net pay</div>
                        <div class="fw-bold"><?= esc(bdt($structure['totals']['net'])) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Gross</div>
                        <div class="fw-semibold"><?= esc(bdt($structure['totals']['gross'])) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Taxable</div>
                        <div class="fw-semibold"><?= esc(bdt($structure['totals']['taxable'])) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="card app-card h-100">
            <div class="card-header">
                <span><i class="bi bi-info-circle me-2"></i>Details</span>
            </div>
            <div class="card-body">
                <dl class="detail-list mb-0">
                    <dt>Employee</dt>
                    <dd>
                        <a href="<?= site_url('employees/' . $structure['employee_id']) ?>">
                            <?= esc($structure['employee_code']) ?> · <?= esc($name) ?>
                        </a>
                    </dd>
                    <dt>Effective from</dt>
                    <dd><?= esc(app_date($structure['effective_from'])) ?></dd>
                    <dt>Effective to</dt>
                    <dd><?= $structure['effective_to'] !== null ? esc(app_date($structure['effective_to'])) : '<span class="text-muted">Open-ended</span>' ?></dd>
                    <dt>Status</dt>
                    <dd><span class="badge <?= esc($badge, 'attr') ?>"><?= esc(ucfirst($status)) ?></span></dd>
                    <dt>Notes</dt>
                    <dd><?= $structure['notes'] !== null && $structure['notes'] !== '' ? esc($structure['notes']) : '<span class="text-muted">—</span>' ?></dd>
                    <dt>Created</dt>
                    <dd><?= esc(app_datetime($structure['created_at'] ?? null)) ?></dd>
                    <dt>Last updated</dt>
                    <dd><?= esc(app_datetime($structure['updated_at'] ?? null)) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="card app-card">
    <div class="card-header">
        <span><i class="bi bi-list-check me-2"></i>Components</span>
        <span class="text-muted small"><?= esc((string) count($structure['items'])) ?> line<?= count($structure['items']) === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($structure['items'] === []): ?>
        <div class="empty-state">
            <i class="bi bi-dash-circle"></i>
            <p class="mb-1 fw-semibold">Basic salary only</p>
            <p class="text-muted small mb-0">No additional earning or deduction components are attached to this structure.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Component</th>
                        <th scope="col">Type</th>
                        <th scope="col">Calculation</th>
                        <th scope="col" class="text-end">Rate</th>
                        <th scope="col" class="text-end">Amount</th>
                        <th scope="col">Taxable</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($structure['items'] as $item): ?>
                        <?php
                        $isEarning = $item['component_type'] === 'earning';
                        $isFixed   = $item['calculation_type'] === 'fixed';
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($item['component_name']) ?></div>
                                <span class="text-muted small"><?= esc($item['component_code']) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $isEarning ? 'text-bg-success-subtle' : 'text-bg-danger-subtle' ?>">
                                    <?= esc(ucfirst($item['component_type'])) ?>
                                </span>
                            </td>
                            <td><?= esc(ucfirst($item['calculation_type'])) ?></td>
                            <td class="text-end">
                                <?= $isFixed
                                    ? '<span class="text-muted">Fixed</span>'
                                    : esc(rtrim(rtrim((string) $item['percentage'], '0'), '.')) . '% of basic' ?>
                            </td>
                            <td class="text-end fw-semibold"><?= esc(bdt($item['amount_formatted'])) ?></td>
                            <td>
                                <span class="badge <?= $item['effective_taxable'] ? 'text-bg-primary-subtle' : 'text-bg-light' ?>">
                                    <?= $item['effective_taxable'] ? 'Taxable' : 'Non-taxable' ?>
                                </span>
                                <?php if ($item['taxable_override'] !== null): ?>
                                    <span class="text-muted small">override</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
