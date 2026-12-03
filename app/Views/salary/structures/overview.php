<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$hasFilters = $filters['q'] !== '' || $filters['department_id'] !== null;

$total       = $pager->getTotal();
$perPage     = $pager->getPerPage();
$currentPage = $pager->getCurrentPage();
$pageCount   = $pager->getPageCount();
$rangeStart  = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
$rangeEnd    = $total === 0 ? 0 : min($total, $currentPage * $perPage);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Salary</span>
        <h2>Salary structures</h2>
        <p class="text-muted mb-0">
            Current effective salary for active employees. Structures are effective-dated and preserved as history.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (auth_can('salary.update')): ?>
            <a class="btn btn-outline-secondary" href="<?= site_url('salary-components') ?>">
                <i class="bi bi-cash-stack me-2"></i>Salary components
            </a>
        <?php endif; ?>
    </div>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('salary-structures') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-6">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code, name or email">
            </div>

            <div class="col-8 col-lg-4">
                <label class="form-label" for="department_id">Department</label>
                <select class="form-select" id="department_id" name="department_id">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= esc((string) $department['id'], 'attr') ?>"
                            <?= $filters['department_id'] === (int) $department['id'] ? 'selected' : '' ?>>
                            <?= esc($department['department_name']) ?>
                            <?= (int) $department['is_active'] === 1 ? '' : ' (inactive)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('salary-structures') ?>" title="Clear filters">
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
            <i class="bi bi-cash-coin me-2"></i>
            <?php if ($total === 0): ?>
                No active employees
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>–<?= esc((string) $rangeEnd) ?>
                of <?= esc((string) $total) ?> active employees
            <?php endif; ?>
        </span>
        <span class="text-muted small"><?= esc((string) count($rows)) ?> on this page</span>
    </div>

    <?php if ($rows === []): ?>
        <div class="empty-state">
            <i class="bi bi-cash-coin"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No employees match these filters' : 'No active employees yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters
                    ? 'Try a different search term or department.'
                    : 'Add active employees before setting up salary structures.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Department</th>
                        <th scope="col" class="text-end">Basic</th>
                        <th scope="col" class="text-end">Gross</th>
                        <th scope="col" class="text-end">Deductions</th>
                        <th scope="col" class="text-end">Net</th>
                        <th scope="col">Effective from</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $employee  = $row['employee'];
                        $structure = $row['structure'];
                        $name      = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
                        $future    = $structure !== null && (string) $structure['effective_from'] > date('Y-m-d');
                        ?>
                        <tr>
                            <td>
                                <div class="employee-cell">
                                    <span class="avatar avatar-sm"><?= esc(initials($name)) ?></span>
                                    <div>
                                        <a class="employee-name" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures') ?>">
                                            <?= esc($name) ?>
                                        </a>
                                        <div class="text-muted small"><span class="employee-code"><?= esc($employee['employee_code']) ?></span></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= $employee['department_name'] !== null ? esc($employee['department_name']) : '<span class="text-muted">Not assigned</span>' ?></td>
                            <?php if ($structure !== null): ?>
                                <td class="text-end"><?= esc(bdt($structure['totals']['basic'])) ?></td>
                                <td class="text-end"><?= esc(bdt($structure['totals']['gross'])) ?></td>
                                <td class="text-end text-danger-emphasis"><?= esc(bdt($structure['totals']['deductions'])) ?></td>
                                <td class="text-end fw-semibold"><?= esc(bdt($structure['totals']['net'])) ?></td>
                                <td><?= esc(app_date($structure['effective_from'])) ?></td>
                                <td>
                                    <span class="badge <?= $future ? 'text-bg-warning' : 'text-bg-success' ?>">
                                        <?= $future ? 'Scheduled' : 'Active' ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures') ?>">
                                            History
                                        </a>
                                        <?php if (auth_can('salary.update')): ?>
                                            <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures/create') ?>">
                                                New
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            <?php else: ?>
                                <td class="text-end text-muted" colspan="6">No salary structure</td>
                                <td class="text-end">
                                    <?php if (auth_can('salary.update')): ?>
                                        <a class="btn btn-sm btn-primary" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures/create') ?>">
                                            Set up salary
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">Not set</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="text-muted small">Page <?= esc((string) $currentPage) ?> of <?= esc((string) $pageCount) ?></span>
            <?= $pager->links('default', 'bootstrap5') ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
