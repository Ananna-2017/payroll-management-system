<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors     = session('errors') ?? [];
$invalid    = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$hasFilters = $filters['q'] !== '' || $filters['status'] !== null;

$statusBadge = static fn (string $status): string => match ($status) {
    'draft'    => 'text-bg-secondary',
    'active'   => 'text-bg-success',
    'archived' => 'text-bg-dark',
    default    => 'text-bg-light',
};
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Administration</span>
        <h2>Tax rule sets</h2>
        <p class="text-muted mb-0">
            Versioned, effective-dated tax configuration. No legal tax values are hard-coded in the application.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('payroll/runs') ?>">
            <i class="bi bi-calculator me-2"></i>Payroll runs
        </a>
    </div>
</div>

<div class="alert alert-warning d-flex align-items-start gap-2">
    <i class="bi bi-shield-exclamation mt-1"></i>
    <div>
        <div class="fw-semibold">Tax rules must be reviewed before use.</div>
        <div class="small">
            The seeded placeholder contains no slabs and cannot be activated. Active rules are immutable and are
            snapshotted into each payroll item so historical calculations remain auditable.
        </div>
    </div>
</div>

<?php if ($canConfigure): ?>
    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-plus-circle me-2"></i>Create draft tax rule set</span>
        </div>
        <div class="card-body">
            <form method="post" action="<?= site_url('tax/rule-sets') ?>" data-loading novalidate>
                <?= csrf_field() ?>

                <div class="row g-3">
                    <div class="col-12 col-lg-3">
                        <label class="form-label" for="tax_year">Tax year / fiscal label <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= $invalid('tax_year') ?>" id="tax_year"
                               name="tax_year" maxlength="30" value="<?= esc(old('tax_year')) ?>"
                               placeholder="e.g. 2024-2025" required>
                        <?php if (isset($errors['tax_year'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['tax_year']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-lg-4">
                        <label class="form-label" for="version_label">Version label <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= $invalid('version_label') ?>" id="version_label"
                               name="version_label" maxlength="100" value="<?= esc(old('version_label')) ?>"
                               placeholder="e.g. Reviewed rules v1" required>
                        <?php if (isset($errors['version_label'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['version_label']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="effective_from">Effective from <span class="text-danger">*</span></label>
                        <input type="date" class="form-control<?= $invalid('effective_from') ?>" id="effective_from"
                               name="effective_from" value="<?= esc(old('effective_from', date('Y-m-01'))) ?>" required>
                        <?php if (isset($errors['effective_from'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['effective_from']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="effective_to">Effective to</label>
                        <input type="date" class="form-control<?= $invalid('effective_to') ?>" id="effective_to"
                               name="effective_to" value="<?= esc(old('effective_to')) ?>">
                        <?php if (isset($errors['effective_to'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['effective_to']) ?></div>
                        <?php endif; ?>
                        <div class="form-text">Leave blank for no end date.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="notes">Notes</label>
                        <textarea class="form-control<?= $invalid('notes') ?>" id="notes" name="notes" rows="2"
                                  maxlength="500" placeholder="Record the source and reviewer reference for this version."><?= esc(old('notes')) ?></textarea>
                        <?php if (isset($errors['notes'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['notes']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="is_placeholder"
                                   name="is_placeholder" <?= old('is_placeholder', '1') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_placeholder">
                                Mark as an unreviewed placeholder (cannot be activated until reviewer confirmation)
                            </label>
                        </div>
                    </div>

                    <div class="col-12">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-plus-lg me-2"></i>Create draft
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('tax/rule-sets') ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-lg-6">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Tax year, version or notes">
            </div>

            <div class="col-8 col-lg-4">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= esc($status, 'attr') ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                            <?= esc(ucfirst($status)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($hasFilters): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('tax/rule-sets') ?>" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<div class="card app-card">
    <div class="card-header">
        <span><i class="bi bi-percent me-2"></i>Rule sets</span>
        <span class="text-muted small"><?= esc((string) count($ruleSets)) ?> shown</span>
    </div>

    <?php if ($ruleSets === []): ?>
        <div class="empty-state">
            <i class="bi bi-percent"></i>
            <p class="mb-1 fw-semibold"><?= $hasFilters ? 'No rule sets match these filters' : 'No tax rule sets yet' ?></p>
            <p class="text-muted small mb-0">
                <?= $hasFilters ? 'Try a different status or search term.' : 'Create a draft, add slabs and exemptions, then activate it after review.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Tax year / version</th>
                        <th scope="col">Effective window</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Slabs</th>
                        <th scope="col" class="text-end">Rules</th>
                        <th scope="col">Approved</th>
                        <th scope="col" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ruleSets as $ruleSet): ?>
                        <tr>
                            <td>
                                <a class="fw-semibold" href="<?= site_url('tax/rule-sets/' . $ruleSet['id']) ?>">
                                    <?= esc($ruleSet['version_label']) ?>
                                </a>
                                <div class="text-muted small"><?= esc($ruleSet['tax_year']) ?> &middot; <?= esc($ruleSet['country_code']) ?></div>
                                <?php if ((int) $ruleSet['is_placeholder'] === 1): ?>
                                    <span class="badge text-bg-warning mt-1">Placeholder</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= esc(app_date($ruleSet['effective_from'])) ?>
                                <span class="text-muted">&ndash;</span>
                                <?= $ruleSet['effective_to'] === null ? 'No end' : esc(app_date($ruleSet['effective_to'])) ?>
                            </td>
                            <td>
                                <span class="badge <?= esc($statusBadge((string) $ruleSet['status']), 'attr') ?>">
                                    <?= esc(ucfirst((string) $ruleSet['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end"><?= esc((string) (int) $ruleSet['slab_count']) ?></td>
                            <td class="text-end"><?= esc((string) (int) $ruleSet['exemption_count']) ?></td>
                            <td>
                                <?php if ($ruleSet['approved_at'] !== null): ?>
                                    <div><?= esc(app_datetime($ruleSet['approved_at'])) ?></div>
                                    <div class="text-muted small"><?= esc((string) ($ruleSet['approver_name'] ?? 'System')) ?></div>
                                <?php else: ?>
                                    <span class="text-muted">Not approved</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('tax/rule-sets/' . $ruleSet['id']) ?>">
                                    <i class="bi bi-eye me-1"></i>Open
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
