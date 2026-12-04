<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$name     = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
$status   = (string) $employee['employment_status'];
$isActive = $status === 'active';
$canEdit  = auth_can('employee.update');
$canDeactivate = auth_can('employee.deactivate');
?>
<div class="page-heading">
    <div class="d-flex align-items-center gap-3">
        <span class="avatar avatar-lg"><?= esc(initials($name)) ?></span>
        <div>
            <span class="eyebrow">Employee profile</span>
            <h2 class="mb-1"><?= esc($name) ?></h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="employee-code"><?= esc($employee['employee_code']) ?></span>
                <span class="badge <?= esc(employment_status_class($status), 'attr') ?>">
                    <?= esc(employment_status_label($status)) ?>
                </span>
                <span class="text-muted small">
                    <?= esc($employee['designation_name'] ?? 'No designation') ?>
                    <?= $employee['department_name'] !== null ? '· ' . esc($employee['department_name']) : '' ?>
                </span>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('employees') ?>">
            <i class="bi bi-arrow-left me-2"></i>Employees
        </a>
        <?php if ($canEdit): ?>
            <a class="btn btn-primary" href="<?= site_url('employees/' . $employee['id'] . '/edit') ?>">
                <i class="bi bi-pencil me-2"></i>Edit
            </a>
        <?php endif; ?>
        <?php if ($isActive && $canDeactivate): ?>
            <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse"
                    data-bs-target="#deactivatePanel" aria-expanded="false" aria-controls="deactivatePanel">
                <i class="bi bi-person-dash me-2"></i>Deactivate
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($isActive && $canDeactivate): ?>
    <div class="collapse mb-3" id="deactivatePanel">
        <div class="card app-card border-danger-subtle">
            <div class="card-header text-danger-emphasis">
                <span><i class="bi bi-exclamation-triangle me-2"></i>Deactivate employee</span>
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    Deactivation preserves all history. The employee stays visible in past payroll and reports,
                    but cannot be included in new payroll.
                </p>
                <form method="post" action="<?= site_url('employees/' . $employee['id'] . '/deactivate') ?>"
                      data-confirm="Deactivate <?= esc($employee['employee_code'], 'attr') ?>? This keeps history but blocks new payroll."
                      novalidate>
                    <?= csrf_field() ?>
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="exit_date">Exit date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="exit_date" name="exit_date"
                                   value="<?= esc(date('Y-m-d')) ?>" required>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label" for="reason">Reason <span class="text-muted small">(optional)</span></label>
                            <input type="text" class="form-control" id="reason" name="reason" maxlength="500"
                                   placeholder="Resignation, contract end, etc.">
                        </div>
                        <div class="col-12 col-md-3">
                            <button class="btn btn-danger w-100" type="submit">
                                <span class="btn-label">Confirm deactivation</span>
                                <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<ul class="nav nav-tabs app-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile-pane"
                type="button" role="tab" aria-controls="profile-pane" aria-selected="true">
            Profile
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <?php if (auth_can('salary.view')): ?>
            <a class="nav-link" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures') ?>">
                Salary
            </a>
        <?php else: ?>
            <span class="nav-link disabled" aria-disabled="true" title="You do not have salary access">
                Salary
            </span>
        <?php endif; ?>
    </li>
    <li class="nav-item" role="presentation">
        <?php if (auth_can('attendance.view')): ?>
            <a class="nav-link" href="<?= site_url('attendance?view=month&employee_id=' . $employee['id']) ?>">
                Attendance
            </a>
        <?php else: ?>
            <span class="nav-link disabled" aria-disabled="true" title="You do not have attendance access">
                Attendance
            </span>
        <?php endif; ?>
    </li>
    <li class="nav-item" role="presentation">
        <?php if (auth_can('leave.view')): ?>
            <a class="nav-link" href="<?= site_url('leave?employee_id=' . $employee['id']) ?>">
                Leave
            </a>
        <?php else: ?>
            <span class="nav-link disabled" aria-disabled="true" title="You do not have leave access">
                Leave
            </span>
        <?php endif; ?>
    </li>
    <li class="nav-item" role="presentation">
        <span class="nav-link disabled" aria-disabled="true" title="Payroll history arrives in Phase 5">
            Payroll <span class="soon-badge soon-badge-light">Phase 5</span>
        </span>
    </li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="profile-pane" role="tabpanel" aria-labelledby="profile-tab" tabindex="0">
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <div class="card app-card h-100">
                    <div class="card-header">
                        <span><i class="bi bi-person-lines-fill me-2"></i>Contact</span>
                    </div>
                    <div class="card-body">
                        <dl class="detail-list">
                            <dt>Email</dt>
                            <dd><?= $employee['email'] !== null ? esc($employee['email']) : '<span class="text-muted">Not provided</span>' ?></dd>

                            <dt>Phone</dt>
                            <dd><?= $employee['phone'] !== null ? esc($employee['phone']) : '<span class="text-muted">Not provided</span>' ?></dd>

                            <dt>Address</dt>
                            <dd>
                                <?= $employee['address'] !== null && $employee['address'] !== ''
                                    ? nl2br(esc($employee['address']))
                                    : '<span class="text-muted">Not provided</span>' ?>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="card app-card h-100">
                    <div class="card-header">
                        <span><i class="bi bi-briefcase me-2"></i>Employment</span>
                    </div>
                    <div class="card-body">
                        <dl class="detail-list">
                            <dt>Employee code</dt>
                            <dd><span class="employee-code"><?= esc($employee['employee_code']) ?></span></dd>

                            <dt>Department</dt>
                            <dd><?= $employee['department_name'] !== null ? esc($employee['department_name']) : '<span class="text-muted">Not assigned</span>' ?></dd>

                            <dt>Designation</dt>
                            <dd><?= $employee['designation_name'] !== null ? esc($employee['designation_name']) : '<span class="text-muted">Not assigned</span>' ?></dd>

                            <dt>Joining date</dt>
                            <dd><?= esc(app_date($employee['joining_date'])) ?></dd>

                            <dt>Exit date</dt>
                            <dd><?= $employee['exit_date'] !== null ? esc(app_date($employee['exit_date'])) : '<span class="text-muted">—</span>' ?></dd>

                            <dt>Status</dt>
                            <dd>
                                <span class="badge <?= esc(employment_status_class($status), 'attr') ?>">
                                    <?= esc(employment_status_label($status)) ?>
                                </span>
                            </dd>

                            <dt>Record updated</dt>
                            <dd><?= esc(app_datetime($employee['updated_at'] ?? null)) ?></dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
