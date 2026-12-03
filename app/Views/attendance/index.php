<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$filters = $filters ?? [
    'q'             => '',
    'department_id' => null,
    'employee_id'   => null,
    'missing'       => false,
];

$commonParams = [];

foreach (['department_id', 'employee_id', 'q'] as $key) {
    if ($filters[$key] !== null && $filters[$key] !== '') {
        $commonParams[$key] = $filters[$key];
    }
}

$dayQuery = array_merge($commonParams, ['view' => 'day', 'date' => $date]);
$monthQuery = array_merge($commonParams, ['view' => 'month', 'month' => $month]);

if ($filters['missing']) {
    $monthQuery['missing'] = '1';
}

$dayUrl   = site_url('attendance') . '?' . http_build_query($dayQuery);
$monthUrl = site_url('attendance') . '?' . http_build_query($monthQuery);

$exportQuery = array_merge($commonParams, ['month' => $month]);
$exportUrl   = site_url('attendance/export') . '?' . http_build_query($exportQuery);

$selectedName = $selectedEmployee !== null
    ? trim((string) $selectedEmployee['first_name'] . ' ' . (string) ($selectedEmployee['last_name'] ?? ''))
    : '';
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">People</span>
        <h2>Attendance</h2>
        <p class="text-muted mb-0">
            Record daily attendance, review the monthly grid and check for missing records before payroll.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (auth_can('attendance.import')): ?>
            <a class="btn btn-outline-secondary" href="<?= site_url('attendance/import') ?>">
                <i class="bi bi-file-earmark-arrow-up me-2"></i>Import CSV
            </a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= esc($exportUrl, 'attr') ?>">
            <i class="bi bi-download me-2"></i>Export month
        </a>
    </div>
</div>

<?php if ($selectedEmployee !== null): ?>
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
            <i class="bi bi-person-check me-2"></i>
            Showing attendance for <strong><?= esc($selectedName) ?></strong>
            <span class="employee-code ms-1"><?= esc($selectedEmployee['employee_code']) ?></span>
        </span>
        <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('attendance') . '?' . http_build_query(['view' => $view, 'month' => $month, 'date' => $date]) ?>">
            Show all employees
        </a>
    </div>
<?php endif; ?>

<ul class="nav nav-tabs app-tabs mb-3" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link <?= $view === 'day' ? 'active' : '' ?>" href="<?= esc($dayUrl, 'attr') ?>">
            <i class="bi bi-calendar-day me-1"></i>Daily entry
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link <?= $view === 'month' ? 'active' : '' ?>" href="<?= esc($monthUrl, 'attr') ?>">
            <i class="bi bi-calendar3 me-1"></i>Monthly grid
        </a>
    </li>
</ul>

<form class="card app-card filter-card mb-3" method="get" action="<?= site_url('attendance') ?>">
    <input type="hidden" name="view" value="<?= esc($view, 'attr') ?>">
    <?php if ($filters['employee_id'] !== null): ?>
        <input type="hidden" name="employee_id" value="<?= esc((string) $filters['employee_id'], 'attr') ?>">
    <?php endif; ?>

    <div class="card-body">
        <div class="row g-2 align-items-end">
            <?php if ($view === 'day'): ?>
                <div class="col-12 col-lg-2">
                    <label class="form-label" for="date">Date</label>
                    <input type="date" class="form-control" id="date" name="date" value="<?= esc($date, 'attr') ?>">
                </div>
            <?php else: ?>
                <div class="col-12 col-lg-2">
                    <label class="form-label" for="month">Month</label>
                    <input type="month" class="form-control" id="month" name="month" value="<?= esc($month, 'attr') ?>">
                </div>
            <?php endif; ?>

            <div class="col-12 col-lg-5">
                <label class="form-label" for="q">Search</label>
                <input type="search" class="form-control" id="q" name="q"
                       value="<?= esc($filters['q']) ?>" maxlength="100"
                       placeholder="Employee code, name or email">
            </div>

            <div class="col-8 col-lg-3">
                <label class="form-label" for="department_id">Department</label>
                <select class="form-select" id="department_id" name="department_id">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= esc((string) $department['id'], 'attr') ?>"
                            <?= $filters['department_id'] === (int) $department['id'] ? 'selected' : '' ?>>
                            <?= esc($department['department_name']) ?>
                            <?= (int) $department['is_active'] === 1 ? '' : ' (inactive)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-4 col-lg-2 d-flex gap-2">
                <button class="btn btn-dark flex-fill" type="submit">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($filters['q'] !== '' || $filters['department_id'] !== null || $filters['missing']): ?>
                    <a class="btn btn-outline-secondary" href="<?= site_url('attendance') . '?' . http_build_query(['view' => $view, 'month' => $month, 'date' => $date, 'employee_id' => $filters['employee_id']]) ?>" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($view === 'month'): ?>
                <div class="col-12">
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" id="missing" name="missing" value="1"
                            <?= $filters['missing'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="missing">
                            Show only employees with missing attendance on elapsed days
                        </label>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($view === 'day'): ?>
    <?php
    $summary = $dayData['summary'];
    $missingCount = (int) $summary['missing'];
    $canUpdate = auth_can('attendance.update');
    ?>
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-primary-subtle"><i class="bi bi-people"></i></div>
                <div>
                    <div class="stat-label">Employees</div>
                    <div class="stat-value"><?= esc((string) $summary['employees']) ?></div>
                    <div class="stat-meta"><?= esc(app_date($date)) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-success-subtle"><i class="bi bi-check2-circle"></i></div>
                <div>
                    <div class="stat-label">Recorded</div>
                    <div class="stat-value"><?= esc((string) $summary['recorded']) ?></div>
                    <div class="stat-meta">Attendance rows for this date</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-warning-subtle"><i class="bi bi-exclamation-circle"></i></div>
                <div>
                    <div class="stat-label">Not recorded</div>
                    <div class="stat-value"><?= esc((string) $missingCount) ?></div>
                    <div class="stat-meta">Employees still missing</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-danger-subtle"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="stat-label">Late / absent</div>
                    <div class="stat-value"><?= esc((string) ($summary['late'] + $summary['absent'])) ?></div>
                    <div class="stat-meta"><?= esc((string) $summary['late']) ?> late, <?= esc((string) $summary['absent']) ?> absent</div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($missingCount > 0): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <strong><?= esc((string) $missingCount) ?></strong> active employee<?= $missingCount === 1 ? '' : 's' ?>
            have no attendance record for <?= esc(app_date($date)) ?>.
            Use the status column to record them before payroll.
        </div>
    <?php endif; ?>

    <form method="post" action="<?= site_url('attendance/save') ?>" data-confirm="Save attendance for <?= esc(app_date($date), 'attr') ?>?" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="attendance_date" value="<?= esc($date, 'attr') ?>">
        <input type="hidden" name="department_id" value="<?= esc((string) ($filters['department_id'] ?? ''), 'attr') ?>">
        <input type="hidden" name="employee_id" value="<?= esc((string) ($filters['employee_id'] ?? ''), 'attr') ?>">
        <input type="hidden" name="q" value="<?= esc($filters['q'], 'attr') ?>">

        <div class="card app-card">
            <div class="card-header">
                <span><i class="bi bi-calendar-day me-2"></i>Daily attendance — <?= esc(app_date($date)) ?></span>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($canUpdate && $dayData['rows'] !== []): ?>
                        <button class="btn btn-sm btn-outline-secondary" type="button" id="mark-all-present">
                            <i class="bi bi-check2-all me-1"></i>Mark all present
                        </button>
                    <?php endif; ?>
                    <span class="text-muted small"><?= esc((string) count($dayData['rows'])) ?> employee<?= count($dayData['rows']) === 1 ? '' : 's' ?></span>
                </div>
            </div>

            <?php if ($dayData['rows'] === []): ?>
                <div class="empty-state">
                    <i class="bi bi-calendar-x"></i>
                    <p class="mb-1 fw-semibold">No employees match these filters</p>
                    <p class="text-muted small mb-0">Try a different search term or department.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 attendance-day-table">
                        <thead>
                            <tr>
                                <th scope="col" style="min-width: 220px;">Employee</th>
                                <th scope="col">Department</th>
                                <th scope="col" style="min-width: 150px;">Status</th>
                                <th scope="col" style="min-width: 110px;">Minutes late</th>
                                <th scope="col" style="min-width: 220px;">Remarks</th>
                                <th scope="col">Record</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dayData['rows'] as $row): ?>
                                <?php
                                $employee = $row['employee'];
                                $record   = $row['record'];
                                $id       = (int) $employee['id'];
                                $name     = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
                                $status   = (string) old('entries.' . $id . '.status', $record['status'] ?? '', false);
                                $minutes  = old('entries.' . $id . '.minutes_late', $record['minutes_late'] ?? '', false);
                                $remarks  = old('entries.' . $id . '.remarks', $record['remarks'] ?? '', false);
                                ?>
                                <tr class="<?= $row['missing'] ? 'table-warning' : '' ?>">
                                    <td>
                                        <div class="employee-cell">
                                            <span class="avatar avatar-sm"><?= esc(initials($name)) ?></span>
                                            <div>
                                                <div class="employee-name"><?= esc($name) ?></div>
                                                <div class="text-muted small"><span class="employee-code"><?= esc($employee['employee_code']) ?></span></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?= $employee['department_name'] !== null
                                            ? esc($employee['department_name'])
                                            : '<span class="text-muted">Not assigned</span>' ?>
                                    </td>
                                    <td>
                                        <select class="form-select form-select-sm attendance-status"
                                                name="entries[<?= esc((string) $id, 'attr') ?>][status]"
                                                aria-label="Attendance status for <?= esc($name, 'attr') ?>"
                                                <?= $canUpdate ? '' : 'disabled' ?>>
                                            <option value="">— Not recorded —</option>
                                            <?php foreach (\App\Models\AttendanceRecordModel::options() as $value => $label): ?>
                                                <option value="<?= esc($value, 'attr') ?>" <?= $status === $value ? 'selected' : '' ?>>
                                                    <?= esc($label) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" class="form-control form-control-sm"
                                               name="entries[<?= esc((string) $id, 'attr') ?>][minutes_late]"
                                               value="<?= esc((string) $minutes) ?>" min="0" max="1440" step="1"
                                               inputmode="numeric" placeholder="0"
                                               aria-label="Minutes late for <?= esc($name, 'attr') ?>"
                                               <?= $canUpdate ? '' : 'disabled' ?>>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-control-sm"
                                               name="entries[<?= esc((string) $id, 'attr') ?>][remarks]"
                                               value="<?= esc((string) $remarks) ?>" maxlength="255"
                                               placeholder="Optional note"
                                               aria-label="Remarks for <?= esc($name, 'attr') ?>"
                                               <?= $canUpdate ? '' : 'disabled' ?>>
                                    </td>
                                    <td>
                                        <?php if ($record !== null): ?>
                                            <span class="badge <?= esc(attendance_status_class((string) $record['status']), 'attr') ?>">
                                                <?= esc(attendance_status_label((string) $record['status'])) ?>
                                            </span>
                                            <div class="text-muted small">
                                                <?= esc(attendance_source_label($record['source'] ?? null)) ?>
                                                <?= $record['updated_at'] !== null ? ' · ' . esc(app_datetime($record['updated_at'])) : '' ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge text-bg-warning-subtle text-warning-emphasis">Missing</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="text-muted small">
                        <?php if ($canUpdate): ?>
                            Empty statuses are ignored. Existing employee/date rows are updated, never duplicated.
                        <?php else: ?>
                            You have view-only access to attendance. Ask an administrator for attendance.update to make changes.
                        <?php endif; ?>
                    </span>
                    <?php if ($canUpdate): ?>
                        <button class="btn btn-primary" type="submit">
                            <span class="btn-label"><i class="bi bi-check2 me-2"></i>Save attendance</span>
                            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </form>

    <script>
        (function () {
            var button = document.getElementById('mark-all-present');

            if (!button) {
                return;
            }

            button.addEventListener('click', function () {
                document.querySelectorAll('.attendance-status').forEach(function (select) {
                    select.value = 'present';
                });
            });
        }());
    </script>
<?php else: ?>
    <?php
    $summary = $monthData['summary'];
    $dayCount = (int) $monthData['days_in_month'];
    $weekdayShort = ['', 'M', 'T', 'W', 'T', 'F', 'S', 'S'];
    ?>
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-primary-subtle"><i class="bi bi-people"></i></div>
                <div>
                    <div class="stat-label">Employees shown</div>
                    <div class="stat-value"><?= esc((string) count($monthData['rows'])) ?></div>
                    <div class="stat-meta"><?= esc(date('F Y', strtotime($month . '-01'))) ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-info-subtle"><i class="bi bi-calendar-check"></i></div>
                <div>
                    <div class="stat-label">Expected records</div>
                    <div class="stat-value"><?= esc((string) $summary['expected']) ?></div>
                    <div class="stat-meta"><?= esc((string) $monthData['elapsed_days']) ?> elapsed day<?= $monthData['elapsed_days'] === 1 ? '' : 's' ?></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-success-subtle"><i class="bi bi-check2-circle"></i></div>
                <div>
                    <div class="stat-label">Recorded</div>
                    <div class="stat-value"><?= esc((string) $summary['recorded']) ?></div>
                    <div class="stat-meta">Rows in this month</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon text-bg-warning-subtle"><i class="bi bi-exclamation-circle"></i></div>
                <div>
                    <div class="stat-label">Missing</div>
                    <div class="stat-value"><?= esc((string) $summary['missing']) ?></div>
                    <div class="stat-meta">Elapsed days only</div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($summary['missing'] > 0): ?>
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>
                <i class="bi bi-exclamation-triangle me-2"></i>
                <strong><?= esc((string) $summary['missing']) ?></strong> attendance record<?= $summary['missing'] === 1 ? '' : 's' ?>
                are missing across the elapsed days of <?= esc(date('F Y', strtotime($month . '-01'))) ?>.
            </span>
            <?php if (! $filters['missing']): ?>
                <a class="btn btn-sm btn-outline-secondary"
                   href="<?= site_url('attendance') . '?' . http_build_query(array_merge($commonParams, ['view' => 'month', 'month' => $month, 'missing' => '1'])) ?>">
                    Show only missing
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="card app-card">
        <div class="card-header">
            <span><i class="bi bi-calendar3 me-2"></i>Monthly attendance — <?= esc(date('F Y', strtotime($month . '-01'))) ?></span>
            <span class="text-muted small">Click a day to open daily entry. P = present, A = absent, L = late, HD = half day, H = holiday, WO = weekly off, LV = leave.</span>
        </div>

        <?php if ($monthData['rows'] === []): ?>
            <div class="empty-state">
                <i class="bi bi-calendar-x"></i>
                <p class="mb-1 fw-semibold"><?= $filters['missing'] ? 'No missing attendance' : 'No employees match these filters' ?></p>
                <p class="text-muted small mb-0">
                    <?= $filters['missing']
                        ? 'Every elapsed day has a record for the employees in this view.'
                        : 'Try a different search term, department or month.' ?>
                </p>
            </div>
        <?php else: ?>
            <div class="table-responsive attendance-month-wrap">
                <table class="table table-sm align-middle mb-0 attendance-month-table">
                    <thead>
                        <tr>
                            <th scope="col" class="attendance-sticky-col">Employee</th>
                            <th scope="col" class="attendance-sticky-col-2">Department</th>
                            <?php for ($day = 1; $day <= $dayCount; $day++): ?>
                                <?php
                                $dayDate = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                                $weekday = (int) date('N', strtotime($dayDate));
                                ?>
                                <th scope="col" class="text-center attendance-day-head <?= $weekday >= 6 ? 'attendance-weekend' : '' ?>"
                                    title="<?= esc(date('l, d M Y', strtotime($dayDate)), 'attr') ?>">
                                    <?= esc((string) $day) ?><br>
                                    <span class="fw-normal text-muted"><?= esc($weekdayShort[$weekday]) ?></span>
                                </th>
                            <?php endfor; ?>
                            <th scope="col" class="text-center">Recorded</th>
                            <th scope="col" class="text-center">Missing</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthData['rows'] as $row): ?>
                            <?php
                            $employee = $row['employee'];
                            $id       = (int) $employee['id'];
                            $name     = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
                            ?>
                            <tr class="<?= $row['missing'] > 0 ? 'attendance-row-missing' : '' ?>">
                                <td class="attendance-sticky-col">
                                    <div class="employee-cell">
                                        <span class="avatar avatar-sm"><?= esc(initials($name)) ?></span>
                                        <div>
                                            <a class="employee-name" href="<?= site_url('attendance') . '?' . http_build_query(array_merge($commonParams, ['view' => 'month', 'month' => $month, 'employee_id' => $id])) ?>">
                                                <?= esc($name) ?>
                                            </a>
                                            <div class="text-muted small"><span class="employee-code"><?= esc($employee['employee_code']) ?></span></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="attendance-sticky-col-2">
                                    <?= $employee['department_name'] !== null
                                        ? esc($employee['department_name'])
                                        : '<span class="text-muted">—</span>' ?>
                                </td>
                                <?php for ($day = 1; $day <= $dayCount; $day++): ?>
                                    <?php
                                    $dayDate = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                                    $record  = $row['days'][$day] ?? null;
                                    $dayUrl  = site_url('attendance') . '?' . http_build_query(array_merge($commonParams, ['view' => 'day', 'date' => $dayDate]));
                                    $weekday = (int) date('N', strtotime($dayDate));
                                    ?>
                                    <td class="text-center attendance-day-cell <?= $weekday >= 6 ? 'attendance-weekend' : '' ?>">
                                        <a href="<?= esc($dayUrl, 'attr') ?>" class="attendance-day-link"
                                           title="<?= esc($record !== null ? attendance_status_label((string) $record['status']) : 'No record', 'attr') ?>">
                                            <?php if ($record !== null): ?>
                                                <span class="badge <?= esc(attendance_status_class((string) $record['status']), 'attr') ?> attendance-day-badge">
                                                    <?= esc(attendance_status_code((string) $record['status'])) ?>
                                                </span>
                                            <?php elseif ($day <= $monthData['elapsed_days']): ?>
                                                <span class="attendance-missing-dot" aria-label="Missing">&middot;</span>
                                            <?php else: ?>
                                                <span class="text-muted">&ndash;</span>
                                            <?php endif; ?>
                                        </a>
                                    </td>
                                <?php endfor; ?>
                                <td class="text-center fw-semibold"><?= esc((string) $row['recorded']) ?></td>
                                <td class="text-center">
                                    <?php if ($row['missing'] > 0): ?>
                                        <span class="badge text-bg-warning"><?= esc((string) $row['missing']) ?></span>
                                    <?php else: ?>
                                        <span class="badge text-bg-success-subtle text-success-emphasis">0</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="card-footer text-muted small">
                Missing counts include elapsed days only. Weekends are not automatically treated as weekly off; record a status for each day.
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
