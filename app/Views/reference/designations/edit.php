<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Reference data</span>
        <h2>Edit designation</h2>
        <p class="text-muted mb-0">Renaming a designation does not change historical employee records.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('designations') ?>">
        <i class="bi bi-arrow-left me-2"></i>Designations
    </a>
</div>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= site_url('designations/' . $designation['id'] . '/update') ?>" data-loading novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-12 col-md-8">
                    <label class="form-label" for="designation_name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('designation_name') ?>" id="designation_name"
                           name="designation_name" maxlength="120" required
                           value="<?= esc(old('designation_name', $designation['designation_name'])) ?>">
                    <?php if (isset($errors['designation_name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['designation_name']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4">
                <span class="text-muted small">
                    Created <?= esc(app_datetime($designation['created_at'] ?? null)) ?>
                </span>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="<?= site_url('designations') ?>">Cancel</a>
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
