<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$hasFilters = $filters['q'] !== '' || $filters['department_id'] !== null || $filters['status'] !== null;

$total       = $pager->getTotal();
$perPage     = $pager->getPerPage();
$currentPage = $pager->getCurrentPage();
$pageCount   = $pager->getPageCount();
$rangeStart  = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
$rangeEnd    = $total === 0 ? 0 : min($total, $currentPage * $perPage);

$sortUrl = static function (string $key) use ($filters, $sortKey, $direction): string {
    $params = [];

    if ($filters['q'] !== '') {
        $params['q'] = $filters['q'];
    }

    if ($filters['department_id'] !== null) {
        $params['department_id'] = $filters['department_id'];
    }

    if ($filters['status'] !== null) {
        $params['status'] = $filters['status'];
    }

    $params['sort'] = $key;
    $params['dir']  = $sortKey === $key && $direction === 'asc' ? 'desc' : 'asc';

    return site_url('employees') . '?' . http_build_query($params);
};

$sortIcon = static fn (string $key): string => $sortKey === $key
    ? '<i class="bi bi-caret-' . ($direction === 'asc' ? 'up' : 'down') . '-fill"></i>'
    : '<i class="bi bi-arrow-down-up text-muted"></i>';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">People</span>
        <h2>Employees</h2>
        <p class="text-muted mb-0">Search, review and maintain employee master records.</p>
    </div>

    <?php if (auth_can('employee.create')): ?>
        <a class="btn btn-primary" href="<?= site_url('employees/create') ?>">
            <i class="bi bi-person-plus me-2"></i>Add employee
        </a>
    <?php endif; ?>
</div>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('employees') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-5">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code, name or email">
            </div>

            <div class="col-6 col-lg-3">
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

            <div class="col-6 col-lg-2">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= esc($status, 'attr') ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                            <?= esc(employment_status_label($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('employees') ?>" title="Clear filters">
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
                No employees
            <?php else: ?>
                Showing <?= esc((string) $rangeStart) ?>–<?= esc((string) $rangeEnd) ?>
                of <?= esc((string) $total) ?>
            <?php endif; ?>
        </span>
        <span class="text-muted small"><?= esc((string) count($employees)) ?> on this page</span>
    </div>

    <?php if ($employees === []): ?>
        <div class="empty-state">
            <i class="bi bi-person-x"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No employees match these filters' : 'No employees yet' ?></p>
            <p class="text-muted small mb-3">
                <?= $hasFilters
                    ? 'Try a different search term, department or status.'
                    : 'Create the first employee record to start building payroll.' ?>
            </p>
            <?php if ($hasFilters): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= site_url('employees') ?>">Clear filters</a>
            <?php elseif (auth_can('employee.create')): ?>
                <a class="btn btn-primary btn-sm" href="<?= site_url('employees/create') ?>">Add employee</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col"><a class="table-sort" href="<?= $sortUrl('code') ?>">Code <?= $sortIcon('code') ?></a></th>
                        <th scope="col"><a class="table-sort" href="<?= $sortUrl('name') ?>">Name <?= $sortIcon('name') ?></a></th>
                        <th scope="col"><a class="table-sort" href="<?= $sortUrl('department') ?>">Department <?= $sortIcon('department') ?></a></th>
                        <th scope="col">Designation</th>
                        <th scope="col"><a class="table-sort" href="<?= $sortUrl('joining') ?>">Joined <?= $sortIcon('joining') ?></a></th>
                        <th scope="col"><a class="table-sort" href="<?= $sortUrl('status') ?>">Status <?= $sortIcon('status') ?></a></th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $employee): ?>
                        <?php
                        $name = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
                        $status = (string) $employee['employment_status'];
                        ?>
                        <tr>
                            <td><span class="employee-code"><?= esc($employee['employee_code']) ?></span></td>
                            <td>
                                <div class="employee-cell">
                                    <span class="avatar avatar-sm"><?= esc(initials($name)) ?></span>
                                    <div>
                                        <a class="employee-name" href="<?= site_url('employees/' . $employee['id']) ?>">
                                            <?= esc($name) ?>
                                        </a>
                                        <div class="text-muted small"><?= esc($employee['email'] ?? 'No email') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?= $employee['department_name'] !== null
                                    ? esc($employee['department_name'])
                                    : '<span class="text-muted">Not assigned</span>' ?>
                            </td>
                            <td>
                                <?= $employee['designation_name'] !== null
                                    ? esc($employee['designation_name'])
                                    : '<span class="text-muted">Not assigned</span>' ?>
                            </td>
                            <td><?= esc(app_date($employee['joining_date'])) ?></td>
                            <td>
                                <span class="badge <?= esc(employment_status_class($status), 'attr') ?>">
                                    <?= esc(employment_status_label($status)) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id']) ?>">
                                        View
                                    </a>
                                    <?php if (auth_can('employee.update')): ?>
                                        <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id'] . '/edit') ?>">
                                            Edit
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="text-muted small">
                Page <?= esc((string) $currentPage) ?> of <?= esc((string) $pageCount) ?>
            </span>
            <?= $pager->links('default', 'bootstrap5') ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
