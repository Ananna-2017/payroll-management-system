<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Salary</span>
        <h2>Salary components</h2>
        <p class="text-muted mb-0">
            Earnings and deductions used by employee salary structures. Rows are deactivated, never deleted.
        </p>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-plus-circle me-2"></i>Add component</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= site_url('salary-components') ?>" data-loading novalidate>
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-5">
                            <label class="form-label" for="component_code">Code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="component_code" name="component_code"
                                   value="<?= esc(old('component_code')) ?>" maxlength="30" required placeholder="HRA">
                        </div>
                        <div class="col-7">
                            <label class="form-label" for="component_name">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="component_name" name="component_name"
                                   value="<?= esc(old('component_name')) ?>" maxlength="120" required
                                   placeholder="House Rent Allowance">
                        </div>

                        <div class="col-6">
                            <label class="form-label" for="component_type">Type <span class="text-danger">*</span></label>
                            <select class="form-select" id="component_type" name="component_type" required>
                                <?php foreach ($types as $type): ?>
                                    <option value="<?= esc($type, 'attr') ?>" <?= old('component_type', 'earning') === $type ? 'selected' : '' ?>>
                                        <?= esc(ucfirst($type)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="calculation_type">Calculation <span class="text-danger">*</span></label>
                            <select class="form-select" id="calculation_type" name="calculation_type" required>
                                <?php foreach ($calculations as $calculation): ?>
                                    <option value="<?= esc($calculation, 'attr') ?>" <?= old('calculation_type', 'fixed') === $calculation ? 'selected' : '' ?>>
                                        <?= esc(ucfirst($calculation)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="display_order">Display order</label>
                            <input type="number" class="form-control" id="display_order" name="display_order"
                                   value="<?= esc(old('display_order', '10')) ?>" min="0" max="9999" step="1">
                        </div>

                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="taxable" name="taxable" value="1"
                                    <?= old('taxable', session('errors') === null) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="taxable">Taxable by default</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_recurring" name="is_recurring" value="1"
                                    <?= old('is_recurring', session('errors') === null) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_recurring">Recurring every payroll period</label>
                            </div>
                        </div>
                    </div>

                    <button class="btn btn-primary w-100 mt-3" type="submit">
                        <span class="btn-label"><i class="bi bi-check2 me-2"></i>Create component</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-cash-stack me-2"></i><?= esc((string) count($components)) ?> components</span>
            </div>

            <?php if ($components === []): ?>
                <div class="empty-state">
                    <i class="bi bi-cash-stack"></i>
                    <p class="mb-1 fw-semibold">No salary components yet</p>
                    <p class="text-muted small mb-0">Create the first earning or deduction component.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Component</th>
                                <th scope="col">Type</th>
                                <th scope="col">Calculation</th>
                                <th scope="col">Flags</th>
                                <th scope="col" class="text-center">In use</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($components as $component): ?>
                                <?php
                                $active = (int) $component['is_active'] === 1;
                                $inUse  = (int) $component['in_use_count'];
                                ?>
                                <tr>
                                    <td><span class="employee-code"><?= esc($component['component_code']) ?></span></td>
                                    <td>
                                        <div class="fw-semibold"><?= esc($component['component_name']) ?></div>
                                        <div class="text-muted small">Order <?= esc((string) $component['display_order']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge <?= $component['component_type'] === 'earning' ? 'text-bg-success-subtle' : 'text-bg-danger-subtle' ?>">
                                            <?= esc(ucfirst($component['component_type'])) ?>
                                        </span>
                                    </td>
                                    <td><?= esc(ucfirst($component['calculation_type'])) ?></td>
                                    <td>
                                        <span class="badge <?= (int) $component['taxable'] === 1 ? 'text-bg-primary-subtle' : 'text-bg-light' ?>">
                                            <?= (int) $component['taxable'] === 1 ? 'Taxable' : 'Non-taxable' ?>
                                        </span>
                                        <span class="badge <?= (int) $component['is_recurring'] === 1 ? 'text-bg-light' : 'text-bg-warning-subtle' ?>">
                                            <?= (int) $component['is_recurring'] === 1 ? 'Recurring' : 'One-time' ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge text-bg-light"><?= esc((string) $inUse) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                            <?= $active ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex justify-content-end gap-1">
                                            <a class="btn btn-sm btn-outline-secondary"
                                               href="<?= site_url('salary-components/' . $component['id'] . '/edit') ?>">Edit</a>
                                            <?php if ($active): ?>
                                                <form method="post" action="<?= site_url('salary-components/' . $component['id'] . '/deactivate') ?>"
                                                      data-confirm="Deactivate <?= esc($component['component_name'], 'attr') ?>?">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-sm btn-outline-danger" type="submit"
                                                        <?= $inUse > 0 ? 'disabled title="Used by a draft or active salary structure"' : '' ?>>
                                                        Deactivate
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" action="<?= site_url('salary-components/' . $component['id'] . '/activate') ?>">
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
