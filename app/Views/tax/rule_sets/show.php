<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';

$statusBadge = match ((string) $ruleSet['status']) {
    'draft'    => 'text-bg-secondary',
    'active'   => 'text-bg-success',
    'archived' => 'text-bg-dark',
    default    => 'text-bg-light',
};

$ruleTypeLabel = static fn (string $type): string => \App\Models\TaxExemptionModel::typeLabel($type);
$ruleTypeShort = static fn (string $type): string => ucfirst($type);
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Tax rule set</span>
        <h2><?= esc($ruleSet['version_label']) ?></h2>
        <p class="text-muted mb-0">
            <?= esc($ruleSet['tax_year']) ?> &middot; <?= esc($ruleSet['country_code']) ?>
            &middot; effective <?= esc(app_date($ruleSet['effective_from'])) ?>
            <?= $ruleSet['effective_to'] === null ? 'with no end date' : 'to ' . esc(app_date($ruleSet['effective_to'])) ?>
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge <?= esc($statusBadge, 'attr') ?>"><?= esc(ucfirst((string) $ruleSet['status'])) ?></span>
        <?php if ((int) $ruleSet['is_placeholder'] === 1): ?>
            <span class="badge text-bg-warning">Placeholder</span>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= site_url('tax/rule-sets') ?>">
            <i class="bi bi-arrow-left me-2"></i>All rule sets
        </a>
    </div>
</div>

<?php if ((int) $ruleSet['is_placeholder'] === 1): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2">
        <i class="bi bi-shield-exclamation mt-1"></i>
        <div>
            <div class="fw-semibold">This rule set is an unreviewed placeholder.</div>
            <div class="small">It cannot be activated until it has valid slabs and a reviewer confirms the configuration.</div>
        </div>
    </div>
<?php endif; ?>

<?php if ((string) $ruleSet['status'] === 'active'): ?>
    <div class="alert alert-success d-flex align-items-start gap-2">
        <i class="bi bi-check-circle mt-1"></i>
        <div>
            <div class="fw-semibold">This rule set is active and immutable.</div>
            <div class="small">
                Payroll periods covered by these dates use it during calculation. Existing payroll snapshots are never
                recalculated when the rule set is archived.
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card app-card mb-3">
    <div class="card-header">
        <span><i class="bi bi-info-circle me-2"></i>Rule set details</span>
    </div>
    <div class="card-body">
        <?php if ($isDraft && $canConfigure): ?>
            <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/update') ?>" data-loading novalidate>
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-12 col-lg-3">
                        <label class="form-label" for="tax_year">Tax year / fiscal label</label>
                        <input type="text" class="form-control<?= $invalid('tax_year') ?>" id="tax_year"
                               name="tax_year" maxlength="30" value="<?= esc(old('tax_year', $ruleSet['tax_year'])) ?>" required>
                        <?php if (isset($errors['tax_year'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['tax_year']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-lg-4">
                        <label class="form-label" for="version_label">Version label</label>
                        <input type="text" class="form-control<?= $invalid('version_label') ?>" id="version_label"
                               name="version_label" maxlength="100" value="<?= esc(old('version_label', $ruleSet['version_label'])) ?>" required>
                        <?php if (isset($errors['version_label'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['version_label']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="effective_from">Effective from</label>
                        <input type="date" class="form-control<?= $invalid('effective_from') ?>" id="effective_from"
                               name="effective_from" value="<?= esc(old('effective_from', $ruleSet['effective_from'])) ?>" required>
                        <?php if (isset($errors['effective_from'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['effective_from']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="effective_to">Effective to</label>
                        <input type="date" class="form-control<?= $invalid('effective_to') ?>" id="effective_to"
                               name="effective_to" value="<?= esc(old('effective_to', $ruleSet['effective_to'])) ?>">
                        <?php if (isset($errors['effective_to'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['effective_to']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="notes">Notes</label>
                        <textarea class="form-control<?= $invalid('notes') ?>" id="notes" name="notes" rows="2"
                                  maxlength="500"><?= esc(old('notes', $ruleSet['notes'])) ?></textarea>
                        <?php if (isset($errors['notes'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['notes']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" value="1" id="is_placeholder"
                                   name="is_placeholder" <?= (int) old('is_placeholder', $ruleSet['is_placeholder']) === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is_placeholder">Unreviewed placeholder</label>
                        </div>
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-save me-2"></i>Save details
                        </button>
                    </div>
                </div>
            </form>
        <?php else: ?>
            <dl class="row mb-0 small">
                <dt class="col-sm-3">Tax year</dt>
                <dd class="col-sm-9"><?= esc($ruleSet['tax_year']) ?></dd>
                <dt class="col-sm-3">Version</dt>
                <dd class="col-sm-9"><?= esc($ruleSet['version_label']) ?></dd>
                <dt class="col-sm-3">Effective window</dt>
                <dd class="col-sm-9">
                    <?= esc(app_date($ruleSet['effective_from'])) ?>
                    <?= $ruleSet['effective_to'] === null ? 'with no end date' : 'to ' . esc(app_date($ruleSet['effective_to'])) ?>
                </dd>
                <dt class="col-sm-3">Created</dt>
                <dd class="col-sm-9">
                    <?= esc(app_datetime($ruleSet['created_at'])) ?>
                    <?= $ruleSet['creator_name'] !== null ? 'by ' . esc($ruleSet['creator_name']) : '' ?>
                </dd>
                <dt class="col-sm-3">Approved</dt>
                <dd class="col-sm-9">
                    <?php if ($ruleSet['approved_at'] !== null): ?>
                        <?= esc(app_datetime($ruleSet['approved_at'])) ?>
                        <?= $ruleSet['approver_name'] !== null ? 'by ' . esc($ruleSet['approver_name']) : '' ?>
                    <?php else: ?>
                        <span class="text-muted">Not approved</span>
                    <?php endif; ?>
                </dd>
                <dt class="col-sm-3">Notes</dt>
                <dd class="col-sm-9"><?= $ruleSet['notes'] === null ? '<span class="text-muted">None</span>' : esc($ruleSet['notes']) ?></dd>
            </dl>
        <?php endif; ?>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-header">
        <span><i class="bi bi-layers me-2"></i>Progressive slabs</span>
        <span class="badge text-bg-light"><?= esc((string) count($slabs)) ?></span>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            Slabs are applied progressively to taxable earnings. A blank upper limit means no upper bound and is only
            allowed on the final slab. Touching boundaries are allowed; overlapping ranges are rejected.
        </p>

        <?php if ($slabs === []): ?>
            <div class="alert alert-light border mb-3">
                No slabs configured. Income tax will be zero even if this rule set is activated.
            </div>
        <?php else: ?>
            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col" class="text-end">Lower limit</th>
                            <th scope="col" class="text-end">Upper limit</th>
                            <th scope="col" class="text-end">Rate</th>
                            <th scope="col" class="text-end">Order</th>
                            <?php if ($isDraft && $canConfigure): ?><th scope="col" class="text-end">Actions</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($slabs as $slab): ?>
                            <tr>
                                <td class="text-end"><?= esc(bdt($slab['lower_limit'])) ?></td>
                                <td class="text-end"><?= $slab['upper_limit'] === null ? '<span class="text-muted">No limit</span>' : esc(bdt($slab['upper_limit'])) ?></td>
                                <td class="text-end"><?= esc((string) $slab['rate_percent']) ?>%</td>
                                <td class="text-end"><?= esc((string) $slab['display_order']) ?></td>
                                <?php if ($isDraft && $canConfigure): ?>
                                    <td class="text-end">
                                        <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/slabs/' . $slab['id'] . '/delete') ?>"
                                              data-confirm="Delete this slab?">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-danger" type="submit">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($isDraft && $canConfigure): ?>
            <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/slabs') ?>" data-loading novalidate>
                <?= csrf_field() ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="lower_limit">Lower limit <span class="text-danger">*</span></label>
                        <input type="text" inputmode="decimal" class="form-control<?= $invalid('lower_limit') ?>"
                               id="lower_limit" name="lower_limit" value="<?= esc(old('lower_limit', '0')) ?>" required>
                        <?php if (isset($errors['lower_limit'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['lower_limit']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="upper_limit">Upper limit</label>
                        <input type="text" inputmode="decimal" class="form-control<?= $invalid('upper_limit') ?>"
                               id="upper_limit" name="upper_limit" value="<?= esc(old('upper_limit')) ?>"
                               placeholder="Blank = no limit">
                        <?php if (isset($errors['upper_limit'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['upper_limit']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-3">
                        <label class="form-label" for="rate_percent">Rate (%) <span class="text-danger">*</span></label>
                        <input type="text" inputmode="decimal" class="form-control<?= $invalid('rate_percent') ?>"
                               id="rate_percent" name="rate_percent" value="<?= esc(old('rate_percent')) ?>"
                               placeholder="e.g. 10.0000" required>
                        <?php if (isset($errors['rate_percent'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['rate_percent']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-3">
                        <button class="btn btn-outline-primary w-100" type="submit">
                            <i class="bi bi-plus-lg me-1"></i>Add slab
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-header">
        <span><i class="bi bi-sliders me-2"></i>Thresholds, exemptions, rebates and caps</span>
        <span class="badge text-bg-light"><?= esc((string) count($exemptions)) ?></span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-2">
            Thresholds reduce taxable income by a fixed amount. Exemptions reduce it by an amount or percentage.
            Rebates reduce the calculated tax. Caps limit the final tax. Provide exactly one of amount or percentage,
            except thresholds which require a fixed amount. <code>Limit amount</code> caps an exemption or rebate.
        </p>

        <?php if ($exemptions === []): ?>
            <div class="alert alert-light border mb-3">No threshold, exemption, rebate or cap rules configured.</div>
        <?php else: ?>
            <div class="table-responsive mb-3">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Code</th>
                            <th scope="col">Description</th>
                            <th scope="col">Type</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col" class="text-end">Percentage</th>
                            <th scope="col" class="text-end">Limit</th>
                            <?php if ($isDraft && $canConfigure): ?><th scope="col" class="text-end">Actions</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($exemptions as $rule): ?>
                            <tr>
                                <td><code><?= esc($rule['rule_code']) ?></code></td>
                                <td><?= esc($rule['description']) ?></td>
                                <td><span class="badge text-bg-light"><?= esc($ruleTypeShort((string) $rule['rule_type'])) ?></span></td>
                                <td class="text-end"><?= $rule['amount'] === null ? '<span class="text-muted">—</span>' : esc(bdt($rule['amount'])) ?></td>
                                <td class="text-end"><?= $rule['percentage'] === null ? '<span class="text-muted">—</span>' : esc((string) $rule['percentage']) . '%' ?></td>
                                <td class="text-end"><?= $rule['limit_amount'] === null ? '<span class="text-muted">—</span>' : esc(bdt($rule['limit_amount'])) ?></td>
                                <?php if ($isDraft && $canConfigure): ?>
                                    <td class="text-end">
                                        <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/exemptions/' . $rule['id'] . '/delete') ?>"
                                              data-confirm="Delete this tax rule?">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-danger" type="submit">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($isDraft && $canConfigure): ?>
            <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/exemptions') ?>" data-loading novalidate>
                <?= csrf_field() ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="rule_code">Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= $invalid('rule_code') ?>" id="rule_code"
                               name="rule_code" maxlength="40" value="<?= esc(old('rule_code')) ?>" placeholder="ANNUAL_EXEMPT" required>
                        <?php if (isset($errors['rule_code'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['rule_code']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-lg-3">
                        <label class="form-label" for="description">Description <span class="text-danger">*</span></label>
                        <input type="text" class="form-control<?= $invalid('description') ?>" id="description"
                               name="description" maxlength="255" value="<?= esc(old('description')) ?>" required>
                        <?php if (isset($errors['description'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['description']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="rule_type">Type <span class="text-danger">*</span></label>
                        <select class="form-select<?= $invalid('rule_type') ?>" id="rule_type" name="rule_type" required>
                            <option value="">Choose…</option>
                            <?php foreach ($ruleTypes as $type): ?>
                                <option value="<?= esc($type, 'attr') ?>" <?= old('rule_type') === $type ? 'selected' : '' ?>>
                                    <?= esc($ruleTypeShort($type)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['rule_type'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['rule_type']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="amount">Amount</label>
                        <input type="text" inputmode="decimal" class="form-control<?= $invalid('amount') ?>"
                               id="amount" name="amount" value="<?= esc(old('amount')) ?>" placeholder="0.00">
                        <?php if (isset($errors['amount'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['amount']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="percentage">Percentage</label>
                        <input type="text" inputmode="decimal" class="form-control<?= $invalid('percentage') ?>"
                               id="percentage" name="percentage" value="<?= esc(old('percentage')) ?>" placeholder="e.g. 10">
                        <?php if (isset($errors['percentage'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['percentage']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-6 col-lg-2">
                        <label class="form-label" for="limit_amount">Limit amount</label>
                        <input type="text" inputmode="decimal" class="form-control<?= $invalid('limit_amount') ?>"
                               id="limit_amount" name="limit_amount" value="<?= esc(old('limit_amount')) ?>" placeholder="Optional cap">
                        <?php if (isset($errors['limit_amount'])): ?>
                            <div class="invalid-feedback"><?= esc($errors['limit_amount']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-lg-1">
                        <button class="btn btn-outline-primary w-100" type="submit" title="Add rule">
                            <i class="bi bi-plus-lg"></i>
                        </button>
                    </div>
                </div>
                <div class="form-text mt-2">
                    <?php foreach ($ruleTypes as $type): ?>
                        <span class="me-3"><strong><?= esc($ruleTypeShort($type)) ?>:</strong> <?= esc($ruleTypeLabel($type)) ?></span>
                    <?php endforeach; ?>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card app-card">
    <div class="card-header">
        <span><i class="bi bi-shield-check me-2"></i>Approval and lifecycle</span>
    </div>
    <div class="card-body">
        <?php if ($isDraft && $canConfigure): ?>
            <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/activate') ?>" data-loading>
                <?= csrf_field() ?>
                <div class="alert alert-warning small">
                    Activation makes this rule set immutable and available to payroll runs whose period falls inside its
                    effective window. It must not overlap another active rule set.
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" value="1" id="reviewed" name="reviewed" required>
                    <label class="form-check-label" for="reviewed">
                        I confirm a qualified tax reviewer has reviewed these slabs and rules.
                    </label>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-success" type="submit" <?= $slabs === [] ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i>Activate rule set
                    </button>
                </div>
                <?php if ($slabs === []): ?>
                    <div class="form-text text-danger mt-2">Add at least one slab before activation.</div>
                <?php endif; ?>
            </form>

            <hr>

            <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/delete') ?>"
                  data-confirm="Delete this draft rule set and all of its slabs and rules?">
                <?= csrf_field() ?>
                <button class="btn btn-outline-danger" type="submit">
                    <i class="bi bi-trash me-1"></i>Delete draft
                </button>
            </form>
        <?php elseif ($isActive && $canConfigure): ?>
            <p class="mb-3">
                This rule set is active. Archiving it leaves existing payroll snapshots untouched and prevents it from
                being selected for new calculations.
            </p>
            <form method="post" action="<?= site_url('tax/rule-sets/' . $ruleSet['id'] . '/archive') ?>"
                  data-confirm="Archive this active tax rule set?">
                <?= csrf_field() ?>
                <button class="btn btn-outline-dark" type="submit">
                    <i class="bi bi-archive me-1"></i>Archive rule set
                </button>
            </form>
        <?php elseif ((string) $ruleSet['status'] === 'archived'): ?>
            <p class="text-muted mb-0">
                Archived rule sets are retained for audit. Existing payroll items keep the rule-version snapshot that
                was used when they were calculated.
            </p>
        <?php else: ?>
            <p class="text-muted mb-0">No lifecycle actions are available for your role.</p>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
