<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$scopedName = $scopedEmployee !== null
    ? trim((string) $scopedEmployee['first_name'] . ' ' . (string) ($scopedEmployee['last_name'] ?? ''))
    : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Leave</span>
        <h2>New leave request</h2>
        <p class="text-muted mb-0">
            Requests start as pending. An authorized reviewer approves or rejects them, and approval marks the dates as leave in attendance.
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('leave') ?>">
        <i class="bi bi-arrow-left me-2"></i>Leave
    </a>
</div>

<?php if ($leaveTypes === []): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle me-2"></i>
        No active leave types are configured. Ask an HR manager to add one before creating a request.
    </div>
<?php endif; ?>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= site_url('leave/create') ?>" data-loading novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-12 col-lg-5">
                    <?php if ($canChoose): ?>
                        <label class="form-label" for="employee_id">Employee <span class="text-danger">*</span></label>
                        <select class="form-select<?= $invalid('employee_id') ?>" id="employee_id" name="employee_id" required>
                            <option value="">Select an employee</option>
                            <?php foreach ($employees as $employee): ?>
                                <?php
                                $employeeName = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
                                $selected = (string) old('employee_id') === (string) $employee['id'];
                                ?>
                                <option value="<?= esc((string) $employee['id'], 'attr') ?>" <?= $selected ? 'selected' : '' ?>>
                                    <?= esc($employeeName . ' · ' . $employee['employee_code']) ?>
                                    <?= (string) $employee['employment_status'] === 'active' ? '' : ' (inactive)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['employee_id'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['employee_id']) ?></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <label class="form-label">Employee</label>
                        <div class="form-control-plaintext">
                            <span class="fw-semibold"><?= esc($scopedName) ?></span>
                            <?php if ($scopedEmployee !== null): ?>
                                <span class="employee-code ms-2"><?= esc($scopedEmployee['employee_code']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-text">Self-service requests are always created for your linked employee record.</div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-lg-3">
                    <label class="form-label" for="leave_type_id">Leave type <span class="text-danger">*</span></label>
                    <select class="form-select<?= $invalid('leave_type_id') ?>" id="leave_type_id" name="leave_type_id" required>
                        <option value="">Select a type</option>
                        <?php foreach ($leaveTypes as $type): ?>
                            <option value="<?= esc((string) $type['id'], 'attr') ?>"
                                <?= (string) old('leave_type_id') === (string) $type['id'] ? 'selected' : '' ?>>
                                <?= esc($type['name']) ?>
                                · <?= (int) $type['is_paid'] === 1 ? 'Paid' : 'Unpaid' ?>
                                <?php if ($type['annual_entitlement_days'] !== null): ?>
                                    · <?= esc(leave_days($type['annual_entitlement_days'])) ?> days/year
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['leave_type_id'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['leave_type_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-6 col-lg-2">
                    <label class="form-label" for="start_date">Start date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control<?= $invalid('start_date') ?>" id="start_date" name="start_date"
                           value="<?= esc(old('start_date', $today)) ?>" required>
                    <?php if (isset($errors['start_date'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['start_date']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-6 col-lg-2">
                    <label class="form-label" for="end_date">End date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control<?= $invalid('end_date') ?>" id="end_date" name="end_date"
                           value="<?= esc(old('end_date', $today)) ?>" required>
                    <?php if (isset($errors['end_date'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['end_date']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <label class="form-label" for="reason">Reason <span class="text-muted small">(optional)</span></label>
                    <textarea class="form-control<?= $invalid('reason') ?>" id="reason" name="reason" rows="3"
                              maxlength="500" placeholder="Short reason for the request"><?= esc(old('reason')) ?></textarea>
                    <?php if (isset($errors['reason'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['reason']) ?></div>
                    <?php endif; ?>
                    <div class="form-text">Up to 500 characters.</div>
                </div>
            </div>

            <div class="alert alert-light border mt-3 mb-0 small">
                <i class="bi bi-info-circle me-2"></i>
                Leave days are counted inclusively from start to end date. Approved leave is written to attendance
                for each day, except days already marked holiday or weekly off. Payroll uses approved leave records,
                not attendance leave badges, to deduct unpaid leave.
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a class="btn btn-outline-secondary" href="<?= site_url('leave') ?>">Cancel</a>
                <button class="btn btn-primary" type="submit" <?= $leaveTypes === [] ? 'disabled' : '' ?>>
                    <span class="btn-label"><i class="bi bi-send me-2"></i>Submit request</span>
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                </button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
