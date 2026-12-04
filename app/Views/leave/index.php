<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$ownEmployeeId = auth_user()['employee_id'] ?? null;
$hasFilters = $filters['q'] !== ''
    || $filters['status'] !== null
    || $filters['leave_type_id'] !== null
    || $filters['department_id'] !== null
    || ($canViewAll && $filters['employee_id'] !== null)
    || $filters['from'] !== null
    || $filters['to'] !== null;

$total       = $pager->getTotal();
$perPage     = $pager->getPerPage();
$currentPage = $pager->getCurrentPage();
$pageCount   = $pager->getPageCount();
$rangeStart  = $total === 0 ? 0 : (($currentPage - 1) * $perPage) + 1;
$rangeEnd    = $total === 0 ? 0 : min($total, $currentPage * $perPage);

$scopedName = $scopedEmployee !== null
    ? trim((string) $scopedEmployee['first_name'] . ' ' . (string) ($scopedEmployee['last_name'] ?? ''))
    : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">People</span>
        <h2>Leave</h2>
        <p class="text-muted mb-0">
            Request, review and track leave. Approved records are applied to attendance and drive unpaid-leave calculations.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canManageTypes): ?>
            <a class="btn btn-outline-secondary" href="<?= site_url('leave-types') ?>">
                <i class="bi bi-sliders me-2"></i>Leave types
            </a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= site_url('leave/balances') ?>">
            <i class="bi bi-wallet2 me-2"></i>Balances
        </a>
        <?php if ($canCreate): ?>
            <a class="btn btn-primary" href="<?= site_url('leave/create') ?>">
                <i class="bi bi-plus-lg me-2"></i>New leave request
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($accountUnlinked): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle me-2"></i>
        Your account is not linked to an employee record. You can view this page, but leave requests need an employee link.
    </div>
<?php elseif (! $canViewAll && $scopedEmployee !== null): ?>
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
            <i class="bi bi-person-check me-2"></i>
            Showing leave for <strong><?= esc($scopedName) ?></strong>
            <span class="employee-code ms-1"><?= esc($scopedEmployee['employee_code']) ?></span>
        </span>
        <span class="text-muted small">Self-service view</span>
    </div>
<?php elseif ($canViewAll && $filters['employee_id'] !== null): ?>
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-person-check me-2"></i>Filtered to one employee.</span>
        <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('leave') ?>">Show all employees</a>
    </div>
<?php endif; ?>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('leave') ?>">
    <?php if ($filters['employee_id'] !== null && $filters['employee_id'] > 0): ?>
        <input type="hidden" name="employee_id" value="<?= esc((string) $filters['employee_id'], 'attr') ?>">
    <?php endif; ?>

    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-3">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code, name or leave type">
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= esc($status, 'attr') ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                            <?= esc(leave_status_label($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label" for="leave_type_id">Leave type</label>
                <select class="form-select" id="leave_type_id" name="leave_type_id">
                    <option value="">All types</option>
                    <?php foreach ($leaveTypes as $type): ?>
                        <option value="<?= esc((string) $type['id'], 'attr') ?>"
                            <?= $filters['leave_type_id'] === (int) $type['id'] ? 'selected' : '' ?>>
                            <?= esc($type['name']) ?>
                            <?= (int) $type['is_active'] === 1 ? '' : ' (inactive)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($canViewAll): ?>
                <div class="col-6 col-lg-2">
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

            <div class="col-6 col-lg-<?= $canViewAll ? '1' : '2' ?>">
                <label class="form-label" for="from">From</label>
                <input type="date" class="form-control" id="from" name="from" value="<?= esc($filters['from'] ?? '', 'attr') ?>">
            </div>

            <div class="col-6 col-lg-<?= $canViewAll ? '1' : '2' ?>">
                <label class="form-label" for="to">To</label>
                <input type="date" class="form-control" id="to" name="to" value="<?= esc($filters['to'] ?? '', 'attr') ?>">
            </div>

            <div class="col-12 col-lg-1 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit" title="Apply filters">
                    <i class="bi bi-funnel"></i>
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('leave') ?>" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<div class="card app-card">
    <div class="card-header">
        <span><i class="bi bi-airplane me-2"></i>Leave records</span>
        <?php if ($total > 0): ?>
            <span class="text-muted small">Showing <?= esc((string) $rangeStart) ?>–<?= esc((string) $rangeEnd) ?> of <?= esc((string) $total) ?></span>
        <?php endif; ?>
    </div>

    <?php if ($records === []): ?>
        <div class="empty-state">
            <i class="bi bi-airplane"></i>
            <p class="mb-1 fw-semibold">No leave records found</p>
            <p class="text-muted small mb-0">
                <?= $hasFilters ? 'Try clearing the filters.' : 'Create a leave request to get started.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 leave-table">
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Leave type</th>
                        <th scope="col">Dates</th>
                        <th scope="col" class="text-end">Days</th>
                        <th scope="col">Status</th>
                        <th scope="col">Reason / review</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $record): ?>
                        <?php
                        $name   = trim((string) $record['first_name'] . ' ' . (string) ($record['last_name'] ?? ''));
                        $status = (string) $record['status'];
                        $isOwn  = $ownEmployeeId !== null && (int) $record['employee_id'] === (int) $ownEmployeeId;
                        $canCancel = in_array($status, ['pending', 'approved'], true)
                            && ($canApprove || $isOwn || (int) $record['created_by'] === (int) auth_id());
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($name) ?></div>
                                <div class="text-muted small">
                                    <span class="employee-code"><?= esc($record['employee_code']) ?></span>
                                    <?= $record['department_name'] !== null ? ' · ' . esc($record['department_name']) : '' ?>
                                </div>
                            </td>
                            <td>
                                <div><?= esc($record['leave_type_name']) ?></div>
                                <span class="badge <?= (int) $record['is_paid'] === 1 ? 'text-bg-success-subtle text-success-emphasis' : 'text-bg-danger-subtle text-danger-emphasis' ?>">
                                    <?= (int) $record['is_paid'] === 1 ? 'Paid' : 'Unpaid' ?>
                                </span>
                            </td>
                            <td>
                                <div><?= esc(app_date($record['start_date'])) ?></div>
                                <div class="text-muted small">to <?= esc(app_date($record['end_date'])) ?></div>
                            </td>
                            <td class="text-end fw-semibold"><?= esc(leave_days($record['days_requested'])) ?></td>
                            <td>
                                <span class="badge <?= esc(leave_status_class($status), 'attr') ?>">
                                    <?= esc(leave_status_label($status)) ?>
                                </span>
                                <?php if ($record['reviewer_name'] !== null): ?>
                                    <div class="text-muted small mt-1">by <?= esc($record['reviewer_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="leave-reason">
                                <?php if ($record['reason'] !== null && $record['reason'] !== ''): ?>
                                    <div><?= esc($record['reason']) ?></div>
                                <?php else: ?>
                                    <div class="text-muted">No reason provided</div>
                                <?php endif; ?>
                                <?php if ($record['review_notes'] !== null && $record['review_notes'] !== ''): ?>
                                    <div class="text-muted small mt-1"><i class="bi bi-chat-left-text me-1"></i><?= esc($record['review_notes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-column align-items-end gap-2">
                                    <?php if ($status === 'pending' && $canApprove): ?>
                                        <form class="d-flex flex-wrap justify-content-end gap-1"
                                              method="post"
                                              action="<?= site_url('leave/' . $record['id'] . '/approve') ?>"
                                              data-loading>
                                            <?= csrf_field() ?>
                                            <input type="text" class="form-control form-control-sm leave-review-input"
                                                   name="review_notes" maxlength="255" placeholder="Review notes (optional)"
                                                   aria-label="Review notes">
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-success" type="submit">Approve</button>
                                                <button class="btn btn-outline-danger" type="submit"
                                                        formaction="<?= site_url('leave/' . $record['id'] . '/reject') ?>"
                                                        data-confirm="Reject this leave request?">Reject</button>
                                            </div>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($canCancel): ?>
                                        <form method="post" action="<?= site_url('leave/' . $record['id'] . '/cancel') ?>"
                                              data-confirm="Cancel this leave request?">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Cancel</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (! ($status === 'pending' && $canApprove) && ! $canCancel): ?>
                                        <span class="text-muted small">—</span>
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
