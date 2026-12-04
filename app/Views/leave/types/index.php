<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Leave</span>
        <h2>Leave types</h2>
        <p class="text-muted mb-0">
            Configure paid/unpaid leave and optional annual entitlement. Types are deactivated, never deleted, so historical requests keep their label.
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('leave') ?>">
        <i class="bi bi-arrow-left me-2"></i>Leave records
    </a>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-plus-circle me-2"></i>Add leave type</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= site_url('leave-types') ?>" data-loading novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="name">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= $invalid('name') ?>" id="name" name="name"
                               value="<?= esc(old('name')) ?>" maxlength="80" required
                               placeholder="Casual Leave">
                        <?php if (isset($errors['name'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="is_paid">Pay treatment <span class="text-danger">*</span></label>
                        <select class="form-select<?= $invalid('is_paid') ?>" id="is_paid" name="is_paid" required>
                            <option value="1" <?= old('is_paid') === '1' ? 'selected' : '' ?>>Paid leave</option>
                            <option value="0" <?= old('is_paid') === '0' ? 'selected' : '' ?>>Unpaid leave</option>
                        </select>
                        <?php if (isset($errors['is_paid'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['is_paid']) ?></div>
                        <?php endif; ?>
                        <div class="form-text">Unpaid leave is deducted by payroll; paid leave is not.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="annual_entitlement_days">
                            Annual entitlement <span class="text-muted small">(optional days)</span>
                        </label>
                        <input type="number" class="form-control<?= $invalid('annual_entitlement_days') ?>" id="annual_entitlement_days"
                               name="annual_entitlement_days" value="<?= esc(old('annual_entitlement_days')) ?>"
                               min="0" max="999.99" step="0.01" placeholder="e.g. 10">
                        <?php if (isset($errors['annual_entitlement_days'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['annual_entitlement_days']) ?></div>
                        <?php endif; ?>
                        <div class="form-text">Leave blank for unlimited or no fixed entitlement.</div>
                    </div>
                    <button class="btn btn-primary w-100" type="submit">
                        <span class="btn-label"><i class="bi bi-check2 me-2"></i>Create leave type</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-sliders me-2"></i><?= esc((string) count($types)) ?> leave types</span>
            </div>

            <?php if ($types === []): ?>
                <div class="empty-state">
                    <i class="bi bi-sliders"></i>
                    <p class="mb-1 fw-semibold">No leave types yet</p>
                    <p class="text-muted small mb-0">Create the first type using the form.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Type</th>
                                <th scope="col">Pay treatment</th>
                                <th scope="col" class="text-end">Annual entitlement</th>
                                <th scope="col" class="text-center">Requests</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($types as $type): ?>
                                <?php $active = (int) $type['is_active'] === 1; ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($type['name']) ?></td>
                                    <td>
                                        <span class="badge <?= (int) $type['is_paid'] === 1
                                            ? 'text-bg-success-subtle text-success-emphasis'
                                            : 'text-bg-danger-subtle text-danger-emphasis' ?>">
                                            <?= (int) $type['is_paid'] === 1 ? 'Paid' : 'Unpaid' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <?= $type['annual_entitlement_days'] === null
                                            ? '<span class="text-muted">No fixed entitlement</span>'
                                            : esc(leave_days($type['annual_entitlement_days']) . ' days') ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge text-bg-light"><?= esc((string) $type['leave_record_count']) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                            <?= $active ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex justify-content-end gap-1">
                                            <a class="btn btn-sm btn-outline-secondary"
                                               href="<?= site_url('leave-types/' . $type['id'] . '/edit') ?>">Edit</a>
                                            <?php if ($active): ?>
                                                <form method="post" action="<?= site_url('leave-types/' . $type['id'] . '/deactivate') ?>"
                                                      data-confirm="Deactivate <?= esc($type['name'], 'attr') ?>?">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-sm btn-outline-danger" type="submit">Deactivate</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" action="<?= site_url('leave-types/' . $type['id'] . '/activate') ?>">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-sm btn-outline-success" type="submit">Activate</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
