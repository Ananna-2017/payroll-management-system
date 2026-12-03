<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors   = session('errors') ?? [];
$isEdit   = $employee !== null;
$action   = $isEdit ? site_url('employees/' . $employee['id'] . '/update') : site_url('employees');
$cancel   = $isEdit ? site_url('employees/' . $employee['id']) : site_url('employees');

$val = static function (string $key, mixed $default = '') use ($employee) {
    return old($key, $employee[$key] ?? $default);
};

$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$status  = (string) $val('employment_status', 'active');
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">People</span>
        <h2><?= $isEdit ? 'Edit employee' : 'Add employee' ?></h2>
        <p class="text-muted mb-0">
            <?= $isEdit
                ? 'Update master data for ' . esc((string) $employee['employee_code']) . '.'
                : 'Create an employee record. Payroll and salary details are added in later phases.' ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= $cancel ?>">
        <i class="bi bi-arrow-left me-2"></i>Back
    </a>
</div>

<form method="post" action="<?= $action ?>" data-loading novalidate>
    <?= csrf_field() ?>

    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-person me-2"></i>Identity &amp; contact</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="employee_code">Employee code <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('employee_code') ?>" id="employee_code"
                           name="employee_code" value="<?= esc($val('employee_code')) ?>" maxlength="30"
                           required autofocus placeholder="EMP-005">
                    <div class="form-text">Unique. Letters, numbers, dots, hyphens, underscores or slashes.</div>
                    <?php if (isset($errors['employee_code'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['employee_code']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="first_name">First name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('first_name') ?>" id="first_name"
                           name="first_name" value="<?= esc($val('first_name')) ?>" maxlength="80" required>
                    <?php if (isset($errors['first_name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['first_name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="last_name">Last name</label>
                    <input type="text" class="form-control<?= $invalid('last_name') ?>" id="last_name"
                           name="last_name" value="<?= esc($val('last_name')) ?>" maxlength="80">
                    <?php if (isset($errors['last_name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['last_name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="email">Email</label>
                    <input type="email" class="form-control<?= $invalid('email') ?>" id="email"
                           name="email" value="<?= esc($val('email')) ?>" maxlength="150">
                    <?php if (isset($errors['email'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['email']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="phone">Phone</label>
                    <input type="text" class="form-control<?= $invalid('phone') ?>" id="phone"
                           name="phone" value="<?= esc($val('phone')) ?>" maxlength="40"
                           placeholder="+880 1XXX XXXXXX">
                    <?php if (isset($errors['phone'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['phone']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-briefcase me-2"></i>Employment</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="department_id">Department</label>
                    <select class="form-select<?= $invalid('department_id') ?>" id="department_id" name="department_id">
                        <option value="">Not assigned</option>
                        <?php foreach ($departments as $department): ?>
                            <option value="<?= esc((string) $department['id'], 'attr') ?>"
                                <?= (string) $val('department_id') === (string) $department['id'] ? 'selected' : '' ?>>
                                <?= esc($department['department_name']) ?>
                                <?= (int) $department['is_active'] === 1 ? '' : ' (inactive)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['department_id'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['department_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="designation_id">Designation</label>
                    <select class="form-select<?= $invalid('designation_id') ?>" id="designation_id" name="designation_id">
                        <option value="">Not assigned</option>
                        <?php foreach ($designations as $designation): ?>
                            <option value="<?= esc((string) $designation['id'], 'attr') ?>"
                                <?= (string) $val('designation_id') === (string) $designation['id'] ? 'selected' : '' ?>>
                                <?= esc($designation['designation_name']) ?>
                                <?= (int) $designation['is_active'] === 1 ? '' : ' (inactive)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['designation_id'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['designation_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="joining_date">Joining date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control<?= $invalid('joining_date') ?>" id="joining_date"
                           name="joining_date" value="<?= esc($val('joining_date')) ?>" required>
                    <?php if (isset($errors['joining_date'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['joining_date']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="employment_status">Employment status <span class="text-danger">*</span></label>
                    <select class="form-select<?= $invalid('employment_status') ?>" id="employment_status"
                            name="employment_status" data-employment-status required>
                        <?php foreach ($statuses as $option): ?>
                            <option value="<?= esc($option, 'attr') ?>" <?= $status === $option ? 'selected' : '' ?>>
                                <?= esc(employment_status_label($option)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['employment_status'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['employment_status']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4" data-exit-date-group>
                    <label class="form-label" for="exit_date">Exit date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control<?= $invalid('exit_date') ?>" id="exit_date"
                           name="exit_date" value="<?= esc($val('exit_date')) ?>">
                    <div class="form-text">Required when the employee is not active.</div>
                    <?php if (isset($errors['exit_date'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['exit_date']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <label class="form-label" for="address">Address</label>
                    <textarea class="form-control<?= $invalid('address') ?>" id="address" name="address"
                              rows="3" maxlength="2000"><?= esc($val('address')) ?></textarea>
                    <?php if (isset($errors['address'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['address']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="alert alert-light border mt-3 mb-0 small">
                <i class="bi bi-shield-lock me-1"></i>
                National ID and bank details are intentionally not collected in this phase.
                Add them only after a business need and access policy are approved.
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <?php if ($isEdit): ?>
            <span class="text-muted small">
                Created <?= esc(app_datetime($employee['created_at'] ?? null)) ?>
                · Updated <?= esc(app_datetime($employee['updated_at'] ?? null)) ?>
            </span>
        <?php else: ?>
            <span class="text-muted small"><span class="text-danger">*</span> Required fields</span>
        <?php endif; ?>

        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary" href="<?= $cancel ?>">Cancel</a>
            <button class="btn btn-primary" type="submit">
                <span class="btn-label">
                    <i class="bi bi-check2 me-2"></i><?= $isEdit ? 'Save changes' : 'Create employee' ?>
                </span>
                <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
            </button>
        </div>
    </div>
</form>
<?= $this->endSection() ?>
