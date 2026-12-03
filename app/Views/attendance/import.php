<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$summary = $preview['summary'] ?? null;
$hasErrors = $summary !== null && (int) $summary['error_rows'] > 0;
$canCommit = $summary !== null && ! $hasErrors && (int) $summary['valid'] > 0;
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Attendance</span>
        <h2>Import attendance</h2>
        <p class="text-muted mb-0">
            Upload a CSV, review row-level validation, then commit valid attendance in one transaction.
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('attendance') ?>">
        <i class="bi bi-arrow-left me-2"></i>Attendance
    </a>
</div>

<?php if ($preview !== null): ?>
    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-file-earmark-spreadsheet me-2"></i>Preview — <?= esc($preview['filename']) ?></span>
            <span class="badge <?= $hasErrors ? 'text-bg-danger' : 'text-bg-success' ?>">
                <?= $hasErrors ? 'Needs attention' : 'Ready to commit' ?>
            </span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-2">
                    <div class="text-muted small">Rows</div>
                    <div class="fs-5 fw-semibold"><?= esc((string) $summary['total']) ?></div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="text-muted small">Valid</div>
                    <div class="fs-5 fw-semibold text-success-emphasis"><?= esc((string) $summary['valid']) ?></div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="text-muted small">New</div>
                    <div class="fs-5 fw-semibold"><?= esc((string) $summary['create']) ?></div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="text-muted small">Updates</div>
                    <div class="fs-5 fw-semibold"><?= esc((string) $summary['update']) ?></div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="text-muted small">Errors</div>
                    <div class="fs-5 fw-semibold <?= $hasErrors ? 'text-danger-emphasis' : '' ?>"><?= esc((string) $summary['error_rows']) ?></div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="text-muted small">Warnings</div>
                    <div class="fs-5 fw-semibold"><?= esc((string) $summary['warnings']) ?></div>
                </div>
            </div>

            <?php if (($preview['file_warnings'] ?? []) !== []): ?>
                <div class="alert alert-warning mt-3 mb-0">
                    <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-2"></i>File notes</div>
                    <ul class="mb-0 ps-4">
                        <?php foreach ($preview['file_warnings'] as $warning): ?>
                            <li><?= esc($warning) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($hasErrors): ?>
                <div class="alert alert-danger mt-3 mb-0">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Fix every row error and upload the CSV again. <strong>Nothing has been imported.</strong>
                </div>
            <?php else: ?>
                <div class="alert alert-success mt-3 mb-0">
                    <i class="bi bi-check-circle me-2"></i>
                    All rows are valid. Commit the import to save the attendance records.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card app-card mb-3">
        <div class="card-header">
            <span><i class="bi bi-table me-2"></i>Row validation</span>
            <span class="text-muted small">Line numbers refer to the CSV file</span>
        </div>

        <div class="table-responsive attendance-import-table-wrap">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Row</th>
                        <th scope="col">Employee</th>
                        <th scope="col">Date</th>
                        <th scope="col">Status</th>
                        <th scope="col">Minutes late</th>
                        <th scope="col">Remarks</th>
                        <th scope="col">Action</th>
                        <th scope="col">Issues</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview['rows'] as $row): ?>
                        <?php
                        $rowErrors   = $row['errors'] ?? [];
                        $rowWarnings = $row['warnings'] ?? [];
                        $action      = (string) ($row['action'] ?? 'create');
                        $status      = (string) ($row['status'] ?? '');
                        ?>
                        <tr class="<?= $rowErrors !== [] ? 'table-danger' : ($rowWarnings !== [] ? 'table-warning' : '') ?>">
                            <td class="text-muted"><?= esc((string) $row['row']) ?></td>
                            <td>
                                <?php if (($row['employee_name'] ?? '') !== ''): ?>
                                    <div class="fw-semibold"><?= esc($row['employee_name']) ?></div>
                                    <div class="text-muted small"><?= esc($row['employee_code']) ?></div>
                                <?php else: ?>
                                    <span class="text-danger-emphasis"><?= esc($row['employee_code'] !== '' ? $row['employee_code'] : '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= esc($row['attendance_date'] !== '' ? $row['attendance_date'] : '—') ?></td>
                            <td>
                                <?php if (in_array($status, \App\Models\AttendanceRecordModel::STATUSES, true)): ?>
                                    <span class="badge <?= esc(attendance_status_class($status), 'attr') ?>">
                                        <?= esc(attendance_status_label($status)) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted"><?= esc($status !== '' ? $status : '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= $row['minutes_late'] === null ? '<span class="text-muted">—</span>' : esc((string) $row['minutes_late']) ?></td>
                            <td><?= $row['remarks'] !== null ? esc($row['remarks']) : '<span class="text-muted">—</span>' ?></td>
                            <td>
                                <?php if ($action === 'update'): ?>
                                    <span class="badge text-bg-warning">Update</span>
                                <?php elseif ($action === 'create'): ?>
                                    <span class="badge text-bg-success">Create</span>
                                <?php else: ?>
                                    <span class="badge text-bg-danger">Error</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($rowErrors === [] && $rowWarnings === []): ?>
                                    <span class="text-muted">—</span>
                                <?php else: ?>
                                    <?php foreach ($rowErrors as $field => $message): ?>
                                        <div class="text-danger-emphasis small">
                                            <strong><?= esc($field === '_row' ? 'Row' : ucwords(str_replace('_', ' ', $field))) ?>:</strong>
                                            <?= esc($message) ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php foreach ($rowWarnings as $warning): ?>
                                        <div class="text-warning-emphasis small">
                                            <i class="bi bi-info-circle me-1"></i><?= esc($warning) ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="text-muted small">
                <?= esc((string) $summary['valid']) ?> valid row<?= $summary['valid'] === 1 ? '' : 's' ?>,
                <?= esc((string) $summary['error_rows']) ?> error<?= $summary['error_rows'] === 1 ? '' : 's' ?>.
            </span>

            <?php if ($canCommit): ?>
                <form method="post" action="<?= site_url('attendance/import/commit') ?>"
                      data-confirm="Commit this attendance import? Existing employee/date records in the file will be updated."
                      data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="token" value="<?= esc((string) $preview['token'], 'attr') ?>">
                    <button class="btn btn-primary" type="submit">
                        <span class="btn-label"><i class="bi bi-check2-circle me-2"></i>Commit import</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-xl-5">
        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-file-earmark-arrow-up me-2"></i><?= $preview !== null ? 'Upload a different CSV' : 'Upload CSV' ?></span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= site_url('attendance/import/preview') ?>" enctype="multipart/form-data" data-loading novalidate>
                    <?= csrf_field() ?>

                    <label class="form-label" for="csv_file">CSV file <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" id="csv_file" name="csv_file" accept=".csv,text/csv" required>
                    <div class="form-text">Maximum 2 MB and 2,000 data rows.</div>

                    <button class="btn btn-primary w-100 mt-3" type="submit">
                        <span class="btn-label"><i class="bi bi-search me-2"></i>Preview CSV</span>
                        <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                    </button>
                </form>

                <?php if ($preview !== null): ?>
                    <p class="text-muted small mb-0 mt-3">
                        Uploading another file replaces this preview. Nothing is imported until you commit.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-7">
        <div class="card app-card h-100">
            <div class="card-header">
                <span><i class="bi bi-info-circle me-2"></i>CSV format</span>
            </div>
            <div class="card-body">
                <p class="mb-2">Use these columns. Header names are case-insensitive and spaces are allowed.</p>
                <div class="table-responsive mb-3">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Column</th>
                                <th scope="col">Required</th>
                                <th scope="col">Example</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td><code>employee_code</code></td><td>Yes</td><td><code>EMP-001</code></td></tr>
                            <tr><td><code>attendance_date</code></td><td>Yes</td><td><code>2026-12-04</code></td></tr>
                            <tr><td><code>status</code></td><td>Yes</td><td><code>present</code></td></tr>
                            <tr><td><code>minutes_late</code></td><td>No</td><td><code>15</code></td></tr>
                            <tr><td><code>remarks</code></td><td>No</td><td><code>Traffic delay</code></td></tr>
                        </tbody>
                    </table>
                </div>

                <p class="mb-2"><strong>Status values:</strong></p>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?php foreach (\App\Models\AttendanceRecordModel::options() as $value => $label): ?>
                        <span class="badge <?= esc(attendance_status_class($value), 'attr') ?>"><?= esc($value) ?></span>
                    <?php endforeach; ?>
                </div>

                <ul class="mb-0 ps-4 small text-muted">
                    <li>Dates must use <code>YYYY-MM-DD</code>.</li>
                    <li>Duplicate employee/date rows inside one file are rejected.</li>
                    <li>An employee/date that already exists is updated, not duplicated.</li>
                    <li>If any row has an error, the whole import is blocked until the file is corrected.</li>
                    <li>CSV export from the attendance page uses the same format and can be used as a starting point.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
