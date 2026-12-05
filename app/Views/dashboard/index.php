<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$user = $authUser ?? auth_user();
$hour = (int) now_local()->format('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Overview</span>
        <h2><?= esc($greeting) ?>, <?= esc($user['full_name'] ?? 'there') ?></h2>
        <p class="text-muted mb-0">
            You are signed in as
            <?php foreach (($user['roles'] ?? []) as $role): ?>
                <span class="badge text-bg-primary-subtle text-primary-emphasis"><?= esc(role_label($role)) ?></span>
            <?php endforeach; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if (auth_can('leave.view')): ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('leave?status=pending') ?>">
                <i class="bi bi-airplane me-1"></i>Pending leave
                <span class="badge text-bg-warning ms-1"><?= esc((string) $pendingLeave) ?></span>
            </a>
        <?php endif; ?>
        <span class="badge text-bg-success-subtle text-success-emphasis phase-badge">
            <i class="bi bi-check2-circle me-1"></i>Phase 8 hardening &amp; release ready
        </span>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon text-bg-primary-subtle"><i class="bi bi-people"></i></div>
            <div>
                <div class="stat-label">Active employees</div>
                <div class="stat-value"><?= esc((string) $activeEmployees) ?></div>
                <div class="stat-meta"><?= esc((string) $inactiveEmployees) ?> inactive / exited</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon text-bg-warning-subtle">
                <i class="bi <?= $attendance !== null ? 'bi-calendar-check' : 'bi-airplane' ?>"></i>
            </div>
            <div>
                <div class="stat-label"><?= $attendance !== null ? 'Attendance today' : 'Pending leave' ?></div>
                <?php if ($attendance !== null): ?>
                    <div class="stat-value"><?= esc((string) $attendance['recorded']) ?> / <?= esc((string) $attendance['employees']) ?></div>
                    <div class="stat-meta">
                        <?= esc((string) $attendance['missing']) ?> missing,
                        <?= esc((string) $attendance['late']) ?> late,
                        <?= esc((string) $attendance['absent']) ?> absent
                    </div>
                <?php else: ?>
                    <div class="stat-value"><?= esc((string) $pendingLeave) ?></div>
                    <div class="stat-meta">Awaiting review</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon text-bg-info-subtle"><i class="bi bi-building"></i></div>
            <div>
                <div class="stat-label">Departments</div>
                <div class="stat-value"><?= esc((string) $activeDepartments) ?></div>
                <div class="stat-meta">Active reference data</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon text-bg-success-subtle"><i class="bi bi-calendar3"></i></div>
            <div>
                <div class="stat-label">Open payroll period</div>
                <div class="stat-value stat-value-sm">
                    <?= esc($currentPeriod['period_code'] ?? 'None') ?>
                </div>
                <div class="stat-meta">
                    <?php if ($currentPeriod): ?>
                        <?= esc(app_date($currentPeriod['period_start']) . ' - ' . app_date($currentPeriod['period_end'])) ?>
                    <?php else: ?>
                        Create one in Payroll periods
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-7">
        <div class="card app-card h-100">
            <div class="card-header">
                <span><i class="bi bi-activity me-2"></i>Latest payroll run</span>
            </div>
            <div class="card-body">
                <?php if ($latestRun === null): ?>
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p class="mb-1 fw-semibold">No payroll runs yet</p>
                        <p class="text-muted small mb-0">Create a payroll period, then calculate a run.</p>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div class="h5 mb-1">
                                <a href="<?= site_url('payroll/runs/' . $latestRun['id']) ?>"><?= esc($latestRun['period_code']) ?></a>
                                <span class="text-muted">· run #<?= esc((string) $latestRun['run_number']) ?></span>
                            </div>
                            <div class="text-muted small">
                                <?= esc(ucfirst((string) $latestRun['run_type'])) ?> run
                                <?= $latestRun['finalized_at'] ? '· finalized ' . esc(app_datetime($latestRun['finalized_at'])) : '' ?>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge status-<?= esc((string) $latestRun['status'], 'attr') ?>">
                                <?= esc(ucfirst((string) $latestRun['status'])) ?>
                            </span>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('payroll/runs/' . $latestRun['id']) ?>">
                                Open
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card app-card h-100">
            <div class="card-header">
                <span><i class="bi bi-signpost-split me-2"></i>Delivery roadmap</span>
            </div>
            <div class="card-body p-0">
                <ul class="roadmap-list">
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 0</strong><span>Foundation, auth &amp; RBAC</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 1</strong><span>Employees &amp; reference data</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 2</strong><span>Salary structures &amp; components</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 3</strong><span>Attendance &amp; CSV import</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 4</strong><span>Leave workflow &amp; balances</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 5</strong><span>Payroll calculation &amp; finalization</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 6</strong><span>Configurable Bangladesh tax rules</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="done">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 7</strong><span>Payslips &amp; reports</span></div>
                        <span class="badge text-bg-success">Complete</span>
                    </li>
                    <li class="current">
                        <span class="roadmap-dot"></span>
                        <div><strong>Phase 8</strong><span>Hardening &amp; release</span></div>
                        <span class="badge text-bg-primary">Current</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<div class="card app-card mt-3">
    <div class="card-header">
        <span><i class="bi bi-info-circle me-2"></i>What works in this phase</span>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-4">
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Payroll periods with attendance cutoff</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Salary and attendance-based deductions</div>
            </div>
            <div class="col-md-4">
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Review warnings and finalization gate</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Immutable payroll item snapshots</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Reviewed, effective-dated tax rule sets</div>
            </div>
            <div class="col-md-4">
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Finalized runs locked and audited</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> PDF payslips from finalized snapshots</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Payroll, tax and payment reports with safe CSV export</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Audited, reasoned tax overrides</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Company settings and a read-only audit browser</div>
                <div class="feature-line"><i class="bi bi-check2 text-success"></i> Security headers, tested backup and restore, release docs</div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
