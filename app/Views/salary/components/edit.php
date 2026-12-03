<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$type    = old('component_type', $component['component_type']);
$calc    = old('calculation_type', $component['calculation_type']);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Salary</span>
        <h2>Edit salary component</h2>
        <p class="text-muted mb-0">Changes apply to future salary structures. Existing structures keep their captured values.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('salary-components') ?>">
        <i class="bi bi-arrow-left me-2"></i>Salary components
    </a>
</div>

<?php if ($locked): ?>
    <div class="alert alert-warning">
        <i class="bi bi-lock me-2"></i>
        This component is already used by a salary structure. Its type and calculation method are locked so historical lines stay meaningful.
    </div>
<?php endif; ?>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= site_url('salary-components/' . $component['id'] . '/update') ?>" data-loading novalidate>
            <?= csrf_field() ?>

            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="component_code">Code <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('component_code') ?>" id="component_code"
                           name="component_code" maxlength="30" required
                           value="<?= esc(old('component_code', $component['component_code'])) ?>">
                    <?php if (isset($errors['component_code'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['component_code']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-8">
                    <label class="form-label" for="component_name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control<?= $invalid('component_name') ?>" id="component_name"
                           name="component_name" maxlength="120" required
                           value="<?= esc(old('component_name', $component['component_name'])) ?>">
                    <?php if (isset($errors['component_name'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['component_name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="component_type">Type</label>
                    <?php if ($locked): ?>
                        <input type="hidden" name="component_type" value="<?= esc($type, 'attr') ?>">
                        <select class="form-select" id="component_type" disabled>
                            <option selected><?= esc(ucfirst($type)) ?></option>
                        </select>
                    <?php else: ?>
                        <select class="form-select<?= $invalid('component_type') ?>" id="component_type" name="component_type" required>
                            <?php foreach ($types as $option): ?>
                                <option value="<?= esc($option, 'attr') ?>" <?= $type === $option ? 'selected' : '' ?>>
                                    <?= esc(ucfirst($option)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if (isset($errors['component_type'])): ?>
                        <div class="invalid-feedback d-block"><?= esc($errors['component_type']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="calculation_type">Calculation</label>
                    <?php if ($locked): ?>
                        <input type="hidden" name="calculation_type" value="<?= esc($calc, 'attr') ?>">
                        <select class="form-select" id="calculation_type" disabled>
                            <option selected><?= esc(ucfirst($calc)) ?></option>
                        </select>
                    <?php else: ?>
                        <select class="form-select<?= $invalid('calculation_type') ?>" id="calculation_type" name="calculation_type" required>
                            <?php foreach ($calculations as $option): ?>
                                <option value="<?= esc($option, 'attr') ?>" <?= $calc === $option ? 'selected' : '' ?>>
                                    <?= esc(ucfirst($option)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if (isset($errors['calculation_type'])): ?>
                        <div class="invalid-feedback d-block"><?= esc($errors['calculation_type']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label" for="display_order">Display order</label>
                    <input type="number" class="form-control<?= $invalid('display_order') ?>" id="display_order"
                           name="display_order" min="0" max="9999" step="1"
                           value="<?= esc(old('display_order', $component['display_order'])) ?>">
                    <?php if (isset($errors['display_order'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['display_order']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="taxable" name="taxable" value="1"
                            <?= old('taxable', (int) $component['taxable'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="taxable">Taxable by default</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="is_recurring" name="is_recurring" value="1"
                            <?= old('is_recurring', (int) $component['is_recurring'] === 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_recurring">Recurring every payroll period</label>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4">
                <span class="text-muted small">Created <?= esc(app_datetime($component['created_at'] ?? null)) ?></span>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-secondary" href="<?= site_url('salary-components') ?>">Cancel</a>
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
