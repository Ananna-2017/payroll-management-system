<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Leave</span>
        <h2>Edit leave type</h2>
        <p class="text-muted mb-0">Changes affect new requests and derived balances. Historical records keep their type label.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('leave-types') ?>">
        <i class="bi bi-arrow-left me-2"></i>Leave types
    </a>
</div>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= site_url('leave-types/' . $type['id'] . '/update') ?>" data-loading novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('name') ?>" id="name" name="name"
                           maxlength="80" required value="<?= esc(old('name', $type['name'])) ?>">
                    <?php if (isset($errors['name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="is_paid">Pay treatment <span class="text-danger">*</span></label>
                    <select class="form-select<?= $invalid('is_paid') ?>" id="is_paid" name="is_paid" required>
                        <option value="1" <?= (string) old('is_paid', $type['is_paid']) === '1' ? 'selected' : '' ?>>Paid leave</option>
                        <option value="0" <?= (string) old('is_paid', $type['is_paid']) === '0' ? 'selected' : '' ?>>Unpaid leave</option>
                    </select>
                    <?php if (isset($errors['is_paid'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['is_paid']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="annual_entitlement_days">Annual entitlement</label>
                    <input type="number" class="form-control<?= $invalid('annual_entitlement_days') ?>"
                           id="annual_entitlement_days" name="annual_entitlement_days"
                           value="<?= esc(old('annual_entitlement_days', $type['annual_entitlement_days'])) ?>"
                           min="0" max="999.99" step="0.01" placeholder="Leave blank for none">
                    <?php if (isset($errors['annual_entitlement_days'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['annual_entitlement_days']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="alert alert-light border mt-3 mb-0 small">
                <i class="bi bi-info-circle me-2"></i>
                Paid/unpaid cannot change once leave records use this type. Balance is calculated as annual entitlement
                minus approved leave in the selected year.
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4">
                <span class="text-muted small">
                    Created <?= esc(app_datetime($type['created_at'] ?? null)) ?>
                </span>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="<?= site_url('leave-types') ?>">Cancel</a>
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
