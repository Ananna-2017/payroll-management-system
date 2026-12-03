<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Reference data</span>
        <h2>Designations</h2>
        <p class="text-muted mb-0">Designations describe an employee's role. Rows are deactivated, never deleted.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-plus-circle me-2"></i>Add designation</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= site_url('designations') ?>" data-loading novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="designation_name">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="designation_name" name="designation_name"
                               value="<?= esc(old('designation_name')) ?>" maxlength="120" required
                               placeholder="Software Engineer">
                    </div>
                    <button class="btn btn-primary w-100" type="submit">
                        <span class="btn-label"><i class="bi bi-check2 me-2"></i>Create designation</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-person-badge me-2"></i><?= esc((string) count($designations)) ?> designations</span>
            </div>

            <?php if ($designations === []): ?>
                <div class="empty-state">
                    <i class="bi bi-person-badge"></i>
                    <p class="mb-1 fw-semibold">No designations yet</p>
                    <p class="text-muted small mb-0">Create the first designation using the form.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Designation</th>
                                <th scope="col" class="text-center">Active employees</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($designations as $designation): ?>
                                <?php $active = (int) $designation['is_active'] === 1; ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($designation['designation_name']) ?></td>
                                    <td class="text-center">
                                        <span class="badge text-bg-light"><?= esc((string) $designation['active_employee_count']) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                            <?= $active ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex justify-content-end gap-1">
                                            <a class="btn btn-sm btn-outline-secondary"
                                               href="<?= site_url('designations/' . $designation['id'] . '/edit') ?>">Edit</a>
                                            <?php if ($active): ?>
                                                <form method="post" action="<?= site_url('designations/' . $designation['id'] . '/deactivate') ?>"
                                                      data-confirm="Deactivate <?= esc($designation['designation_name'], 'attr') ?>?">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-sm btn-outline-danger" type="submit"
                                                        <?= (int) $designation['active_employee_count'] > 0 ? 'disabled title="Reassign active employees first"' : '' ?>>
                                                        Deactivate
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" action="<?= site_url('designations/' . $designation['id'] . '/activate') ?>">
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
