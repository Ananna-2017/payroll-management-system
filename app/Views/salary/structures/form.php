<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$errors  = session('errors') ?? [];
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';

$isEdit       = $structure !== null;
$effectiveFrom = old('effective_from', $structure['effective_from'] ?? $today ?? date('Y-m-d'));
$effectiveTo   = old('effective_to', $structure['effective_to'] ?? '');
$basicSalary   = old('basic_salary', $structure['basic_salary'] ?? '');
$notes         = old('notes', $structure['notes'] ?? '');

$oldItems = old('items');

if (is_array($oldItems)) {
    $selectedItems = $oldItems;
} else {
    $selectedItems = [];

    foreach ($items as $componentId => $item) {
        $selectedItems[$componentId] = [
            'included'         => '1',
            'amount'           => $item['amount'] ?? '',
            'percentage'       => $item['percentage'] ?? '',
            'taxable_override' => $item['taxable_override'] ?? '',
        ];
    }
}

$formAction = $isEdit
    ? site_url('salary-structures/' . $structure['id'] . '/update')
    : site_url('employees/' . $employee['id'] . '/salary-structures/create');

$name = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Salary · <?= esc($employee['employee_code']) ?></span>
        <h2><?= $isEdit ? 'Edit draft salary structure' : 'New salary structure' ?></h2>
        <p class="text-muted mb-0">
            <?= esc($name) ?>
            <?= $employee['department_name'] !== null ? ' · ' . esc($employee['department_name']) : '' ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures') ?>">
        <i class="bi bi-arrow-left me-2"></i>Salary history
    </a>
</div>

<?php if (isset($errors['_form'])): ?>
    <div class="alert alert-danger">
        <i class="bi bi-exclamation-triangle me-2"></i><?= esc($errors['_form']) ?>
    </div>
<?php endif; ?>

<?php if (isset($errors['items'])): ?>
    <div class="alert alert-danger">
        <i class="bi bi-exclamation-triangle me-2"></i><?= esc($errors['items']) ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= $formAction ?>" data-loading novalidate id="salary-structure-form">
    <?= csrf_field() ?>

    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-calendar-range me-2"></i>Effective period and basic salary</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-3">
                    <label class="form-label" for="effective_from">Effective from <span class="text-danger">*</span></label>
                    <input type="date" class="form-control<?= $invalid('effective_from') ?>" id="effective_from"
                           name="effective_from" required value="<?= esc((string) $effectiveFrom) ?>">
                    <?php if (isset($errors['effective_from'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['effective_from']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="effective_to">Effective to <span class="text-muted small">(optional)</span></label>
                    <input type="date" class="form-control<?= $invalid('effective_to') ?>" id="effective_to"
                           name="effective_to" value="<?= esc((string) $effectiveTo) ?>">
                    <div class="form-text">Leave blank for open-ended.</div>
                    <?php if (isset($errors['effective_to'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['effective_to']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="basic_salary">Basic salary (BDT) <span class="text-danger">*</span></label>
                    <input type="number" class="form-control<?= $invalid('basic_salary') ?>" id="basic_salary"
                           name="basic_salary" min="0.01" step="0.01" required
                           value="<?= esc((string) $basicSalary) ?>" placeholder="0.00" data-preview-basic>
                    <?php if (isset($errors['basic_salary'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['basic_salary']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="notes">Notes <span class="text-muted small">(optional)</span></label>
                    <input type="text" class="form-control<?= $invalid('notes') ?>" id="notes" name="notes"
                           maxlength="255" value="<?= esc((string) $notes) ?>" placeholder="Approval reference, remarks">
                    <?php if (isset($errors['notes'])): ?>
                        <div class="invalid-feedback"><?= esc($errors['notes']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-list-check me-2"></i>Components</span>
            <span class="text-muted small">Tick the components to include. Amounts are captured at activation.</span>
        </div>

        <?php if ($components === []): ?>
            <div class="empty-state">
                <i class="bi bi-cash-stack"></i>
                <p class="mb-1 fw-semibold">No salary components available</p>
                <p class="text-muted small mb-3">Create earning and deduction components before building a salary structure.</p>
                <?php if (auth_can('salary.update')): ?>
                    <a class="btn btn-sm btn-primary" href="<?= site_url('salary-components') ?>">Manage components</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 3rem;">Use</th>
                            <th scope="col">Component</th>
                            <th scope="col">Type</th>
                            <th scope="col" style="width: 12rem;">Value</th>
                            <th scope="col" style="width: 12rem;">Taxable</th>
                            <th scope="col" class="text-end" style="width: 9rem;">Calculated</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($components as $component): ?>
                            <?php
                            $componentId = (int) $component['id'];
                            $row         = $selectedItems[$componentId] ?? [];
                            $included    = (string) ($row['included'] ?? '') === '1';
                            $isFixed     = $component['calculation_type'] === 'fixed';
                            $isEarning   = $component['component_type'] === 'earning';
                            $rowErrors   = [
                                'amount'           => $errors['items.' . $componentId . '.amount'] ?? null,
                                'percentage'       => $errors['items.' . $componentId . '.percentage'] ?? null,
                                'taxable_override' => $errors['items.' . $componentId . '.taxable_override'] ?? null,
                            ];
                            ?>
                            <tr class="salary-component-row"
                                data-type="<?= esc($component['component_type'], 'attr') ?>"
                                data-calc="<?= esc($component['calculation_type'], 'attr') ?>"
                                data-taxable="<?= (int) $component['taxable'] === 1 ? '1' : '0' ?>">
                                <td>
                                    <input class="form-check-input" type="checkbox"
                                           id="include_<?= $componentId ?>"
                                           name="items[<?= $componentId ?>][included]" value="1"
                                           data-preview-include <?= $included ? 'checked' : '' ?>>
                                </td>
                                <td>
                                    <label class="fw-semibold d-block" for="include_<?= $componentId ?>">
                                        <?= esc($component['component_name']) ?>
                                    </label>
                                    <span class="text-muted small"><?= esc($component['component_code']) ?></span>
                                    <?php if ((int) $component['is_active'] !== 1): ?>
                                        <span class="badge text-bg-secondary ms-1">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $isEarning ? 'text-bg-success-subtle' : 'text-bg-danger-subtle' ?>">
                                        <?= esc(ucfirst($component['component_type'])) ?>
                                    </span>
                                    <div class="text-muted small"><?= esc(ucfirst($component['calculation_type'])) ?></div>
                                </td>
                                <td>
                                    <?php if ($isFixed): ?>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">BDT</span>
                                            <input type="number" class="form-control<?= $rowErrors['amount'] !== null ? ' is-invalid' : '' ?>"
                                                   name="items[<?= $componentId ?>][amount]" min="0.01" step="0.01"
                                                   value="<?= esc((string) ($row['amount'] ?? '')) ?>"
                                                   placeholder="0.00" data-preview-value>
                                            <?php if ($rowErrors['amount'] !== null): ?>
                                                <div class="invalid-feedback"><?= esc($rowErrors['amount']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="input-group input-group-sm">
                                            <input type="number" class="form-control<?= $rowErrors['percentage'] !== null ? ' is-invalid' : '' ?>"
                                                   name="items[<?= $componentId ?>][percentage]" min="0.0001" max="100" step="0.0001"
                                                   value="<?= esc((string) ($row['percentage'] ?? '')) ?>"
                                                   placeholder="0.0000" data-preview-value>
                                            <span class="input-group-text">% of basic</span>
                                            <?php if ($rowErrors['percentage'] !== null): ?>
                                                <div class="invalid-feedback"><?= esc($rowErrors['percentage']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <select class="form-select form-select-sm<?= $rowErrors['taxable_override'] !== null ? ' is-invalid' : '' ?>"
                                            name="items[<?= $componentId ?>][taxable_override]" data-preview-taxable>
                                        <option value="" <?= (string) ($row['taxable_override'] ?? '') === '' ? 'selected' : '' ?>>
                                            Default (<?= (int) $component['taxable'] === 1 ? 'taxable' : 'non-taxable' ?>)
                                        </option>
                                        <option value="1" <?= (string) ($row['taxable_override'] ?? '') === '1' ? 'selected' : '' ?>>Taxable</option>
                                        <option value="0" <?= (string) ($row['taxable_override'] ?? '') === '0' ? 'selected' : '' ?>>Non-taxable</option>
                                    </select>
                                    <?php if ($rowErrors['taxable_override'] !== null): ?>
                                        <div class="invalid-feedback d-block"><?= esc($rowErrors['taxable_override']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold text-nowrap" data-preview-amount>—</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-calculator me-2"></i>Preview</span>
            <span class="text-muted small">Basic salary is treated as taxable in this preview.</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="text-muted small">Basic</div>
                    <div class="fw-semibold" data-preview-basic-out>BDT 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small">Earnings</div>
                    <div class="fw-semibold text-success-emphasis" data-preview-earnings>BDT 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small">Deductions</div>
                    <div class="fw-semibold text-danger-emphasis" data-preview-deductions>BDT 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small">Net pay</div>
                    <div class="fw-bold" data-preview-net>BDT 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small">Gross</div>
                    <div class="fw-semibold" data-preview-gross>BDT 0.00</div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-muted small">Taxable</div>
                    <div class="fw-semibold" data-preview-taxable>BDT 0.00</div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center gap-2">
            <span class="text-muted small">
                <?= $isEdit ? 'Saving keeps this structure in draft until activated.' : 'Creates a draft. Activate it to make it effective.' ?>
            </span>
            <div class="d-flex gap-2">
                <a class="btn btn-outline-secondary" href="<?= site_url('employees/' . $employee['id'] . '/salary-structures') ?>">Cancel</a>
                <button class="btn btn-primary" type="submit">
                    <span class="btn-label">
                        <i class="bi bi-check2 me-2"></i><?= $isEdit ? 'Save draft' : 'Create draft' ?>
                    </span>
                    <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                </button>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    'use strict';

    var form = document.getElementById('salary-structure-form');

    if (!form) {
        return;
    }

    var basicInput = form.querySelector('[data-preview-basic]');
    var outputs = {
        basic: form.querySelector('[data-preview-basic-out]'),
        earnings: form.querySelector('[data-preview-earnings]'),
        deductions: form.querySelector('[data-preview-deductions]'),
        net: form.querySelector('[data-preview-net]'),
        gross: form.querySelector('[data-preview-gross]'),
        taxable: form.querySelector('[data-preview-taxable]')
    };

    function toMinor(value) {
        var text = String(value || '').trim();

        if (!/^\d{1,10}(\.\d{1,2})?$/.test(text)) {
            return null;
        }

        var parts = text.split('.');
        return BigInt(parts[0]) * 100n + BigInt((parts[1] || '').padEnd(2, '0'));
    }

    function rateToScaled(value) {
        var text = String(value || '').trim();

        if (!/^\d{1,3}(\.\d{1,4})?$/.test(text)) {
            return null;
        }

        var parts = text.split('.');
        return BigInt(parts[0]) * 10000n + BigInt((parts[1] || '').padEnd(4, '0'));
    }

    function money(minor) {
        var sign = minor < 0n ? '-' : '';
        var abs = minor < 0n ? -minor : minor;
        var whole = (abs / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        var cents = (abs % 100n).toString().padStart(2, '0');

        return 'BDT ' + sign + whole + '.' + cents;
    }

    function recalculate() {
        var basicMinor = toMinor(basicInput.value) || 0n;
        var earnings = 0n;
        var deductions = 0n;
        var taxable = basicMinor;

        form.querySelectorAll('.salary-component-row').forEach(function (row) {
            var include = row.querySelector('[data-preview-include]');
            var amountCell = row.querySelector('[data-preview-amount]');
            var valueInput = row.querySelector('[data-preview-value]');

            if (!include || !include.checked || !valueInput) {
                if (amountCell) {
                    amountCell.textContent = '—';
                }

                return;
            }

            var amount = null;

            if (row.dataset.calc === 'fixed') {
                amount = toMinor(valueInput.value);
            } else {
                var rate = rateToScaled(valueInput.value);

                if (rate !== null) {
                    amount = (basicMinor * rate + 500000n) / 1000000n;
                }
            }

            if (amount === null) {
                if (amountCell) {
                    amountCell.textContent = 'Invalid';
                }

                return;
            }

            if (amountCell) {
                amountCell.textContent = money(amount);
            }

            var taxableSelect = row.querySelector('[data-preview-taxable]');
            var effectiveTaxable = row.dataset.taxable === '1';

            if (taxableSelect && taxableSelect.value !== '') {
                effectiveTaxable = taxableSelect.value === '1';
            }

            if (row.dataset.type === 'earning') {
                earnings += amount;

                if (effectiveTaxable) {
                    taxable += amount;
                }
            } else {
                deductions += amount;
            }
        });

        var gross = basicMinor + earnings;
        var net = gross - deductions;

        outputs.basic.textContent = money(basicMinor);
        outputs.earnings.textContent = money(earnings);
        outputs.deductions.textContent = money(deductions);
        outputs.gross.textContent = money(gross);
        outputs.net.textContent = money(net);
        outputs.taxable.textContent = money(taxable);
    }

    form.addEventListener('input', recalculate);
    form.addEventListener('change', recalculate);
    recalculate();
})();
</script>
<?= $this->endSection() ?>
