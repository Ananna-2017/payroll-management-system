<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Reference data</span>
        <h2>Edit department</h2>
        <p class="text-muted mb-0">Renaming a department does not change historical employee records.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('departments') ?>">
        <i class="bi bi-arrow-left me-2"></i>Departments
    </a>
</div>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= site_url('departments/' . $department['id'] . '/update') ?>" data-loading novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-12 col-md-8">
                    <label class="form-label" for="department_name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('department_name') ?>" id="department_name"
                           name="department_name" maxlength="120" required
                           value="<?= esc(old('department_name', $department['department_name'])) ?>">
                    <?php if (isset($errors['department_name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['department_name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="department_code">Code</label>
                    <input type="text" class="form-control<?= $invalid('department_code') ?>" id="department_code"
                           name="department_code" maxlength="30"
                           value="<?= esc(old('department_code', $department['department_code'] ?? '')) ?>">
                    <div class="form-text">Stored uppercase.</div>
                    <?php if (isset($errors['department_code'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['department_code']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4">
                <span class="text-muted small">
                    Created <?= esc(app_datetime($department['created_at'] ?? null)) ?>
                </span>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="<?= site_url('departments') ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit">
                        <span class="btn-label"><i class="bi bi-check2 me-2"></i>Save changes</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
