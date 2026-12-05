<?php
/**
 * Permission-aware sidebar navigation.
 *
 * Modules that are not implemented yet are shown as clearly labelled,
 * non-interactive "Soon" items — never as fake buttons.
 *
 * @var array<string, mixed>|null $authUser
 */
$user = $authUser ?? auth_user();

$workspace = [
    ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'path' => 'dashboard', 'permission' => 'dashboard.view', 'phase' => null],
];

$people = [
    ['label' => 'Employees', 'icon' => 'bi-people', 'path' => 'employees', 'permission' => 'employee.view', 'phase' => null],
    ['label' => 'Departments', 'icon' => 'bi-diagram-3', 'path' => 'departments', 'permission' => 'reference.manage', 'phase' => null],
    ['label' => 'Designations', 'icon' => 'bi-person-badge', 'path' => 'designations', 'permission' => 'reference.manage', 'phase' => null],
    ['label' => 'Attendance', 'icon' => 'bi-calendar-check', 'path' => 'attendance', 'permission' => 'attendance.view', 'phase' => null],
    ['label' => 'Attendance import', 'icon' => 'bi-file-earmark-arrow-up', 'path' => 'attendance/import', 'permission' => 'attendance.import', 'phase' => null],
    ['label' => 'Leave', 'icon' => 'bi-airplane', 'path' => 'leave', 'permission' => 'leave.view', 'phase' => null],
    ['label' => 'Leave balances', 'icon' => 'bi-wallet2', 'path' => 'leave/balances', 'permission' => 'leave.view', 'phase' => null],
    ['label' => 'Leave types', 'icon' => 'bi-sliders', 'path' => 'leave-types', 'permission' => 'reference.manage', 'phase' => null],
];

$payroll = [
    ['label' => 'Salary structures', 'icon' => 'bi-cash-coin', 'path' => 'salary-structures', 'permission' => 'salary.view', 'phase' => null],
    ['label' => 'Salary components', 'icon' => 'bi-cash-stack', 'path' => 'salary-components', 'permission' => 'salary.view', 'phase' => null],
    ['label' => 'Payroll periods', 'icon' => 'bi-calendar3', 'path' => 'payroll/periods', 'permission' => 'payroll.view', 'phase' => null],
    ['label' => 'Payroll runs', 'icon' => 'bi-calculator', 'path' => 'payroll/runs', 'permission' => 'payroll.view', 'phase' => null],
    ['label' => 'Payslips', 'icon' => 'bi-file-earmark-text', 'path' => 'payslips', 'permission' => 'payslip.view', 'phase' => null],
    ['label' => 'Reports', 'icon' => 'bi-bar-chart', 'path' => 'reports', 'permission' => 'reports.view', 'phase' => null],
];

$admin = [
    ['label' => 'Users & Roles', 'icon' => 'bi-person-gear', 'path' => 'users', 'permission' => 'users.manage', 'phase' => 'Later'],
    ['label' => 'Tax Rules', 'icon' => 'bi-percent', 'path' => 'tax/rule-sets', 'permission' => 'tax.view', 'phase' => null],
    ['label' => 'Company Settings', 'icon' => 'bi-building', 'path' => 'company-settings', 'permission' => 'settings.manage', 'phase' => null],
    ['label' => 'Audit Logs', 'icon' => 'bi-shield-check', 'path' => 'audit-logs', 'permission' => 'audit.view', 'phase' => null],
];

$renderItems = static function (array $items): string {
    $html = '';

    foreach ($items as $item) {
        if (! auth_can($item['permission'])) {
            continue;
        }

        if ($item['phase'] !== null) {
            $html .= '<span class="nav-link nav-link-soon">'
                . '<i class="bi ' . esc($item['icon'], 'attr') . '"></i>'
                . '<span>' . esc($item['label']) . '</span>'
                . '<span class="soon-badge">' . esc($item['phase']) . '</span>'
                . '</span>';

            continue;
        }

        $active = nav_active($item['path']);

        $html .= '<a class="nav-link ' . $active . '" href="' . site_url($item['path']) . '"'
            . ($active !== '' ? ' aria-current="page"' : '') . '>'
            . '<i class="bi ' . esc($item['icon'], 'attr') . '"></i>'
            . '<span>' . esc($item['label']) . '</span>'
            . '</a>';
    }

    return $html;
};
?>
<aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-labelledby="sidebar-brand">
    <div class="sidebar-brand" id="sidebar-brand">
        <span class="brand-mark"><i class="bi bi-wallet2"></i></span>
        <span class="brand-text">
            <span class="brand-name">Payroll</span>
            <span class="brand-sub">Management</span>
        </span>
        <button type="button" class="btn-close btn-close-white ms-auto d-lg-none"
                data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close"></button>
    </div>

    <nav class="sidebar-nav" aria-label="Primary">
        <div class="nav-section">Workspace</div>
        <?= $renderItems($workspace) ?>

        <?php if ($peopleHtml = $renderItems($people)): ?>
            <div class="nav-section">People</div>
            <?= $peopleHtml ?>
        <?php endif; ?>

        <?php if ($payrollHtml = $renderItems($payroll)): ?>
            <div class="nav-section">Payroll</div>
            <?= $payrollHtml ?>
        <?php endif; ?>

        <?php if ($adminHtml = $renderItems($admin)): ?>
            <div class="nav-section">Administration</div>
            <?= $adminHtml ?>
        <?php endif; ?>

        <div class="nav-section">Account</div>
        <a class="nav-link <?= nav_active('profile') ?>" href="<?= site_url('profile') ?>">
            <i class="bi bi-person-circle"></i><span>My Profile</span>
        </a>
    </nav>

    <div class="sidebar-foot">
        <span class="badge rounded-pill text-bg-light">Phase 8</span>
        <span>Hardening &amp; release</span>
    </div>
</aside>
