<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Public authentication routes.
$routes->get('login', 'Auth\LoginController::showLogin', ['filter' => 'guest']);
$routes->post('login', 'Auth\LoginController::attemptLogin', ['filter' => 'guest']);
$routes->post('logout', 'Auth\LoginController::logout', ['filter' => 'auth']);

// Authenticated application routes.
$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('/', 'Dashboard::index', ['filter' => 'permission:dashboard.view']);
    $routes->get('dashboard', 'Dashboard::index', ['filter' => 'permission:dashboard.view']);
    $routes->get('profile', 'Profile::index');
    $routes->post('profile/password', 'Profile::updatePassword');

    // Employee master data.
    $routes->get('employees', 'Employees\EmployeeController::index', ['filter' => 'permission:employee.view']);
    $routes->get('employees/create', 'Employees\EmployeeController::create', ['filter' => 'permission:employee.create']);
    $routes->post('employees', 'Employees\EmployeeController::store', ['filter' => 'permission:employee.create']);
    $routes->get('employees/(:num)', 'Employees\EmployeeController::show/$1', ['filter' => 'permission:employee.view']);
    $routes->get('employees/(:num)/edit', 'Employees\EmployeeController::edit/$1', ['filter' => 'permission:employee.update']);
    $routes->post('employees/(:num)/update', 'Employees\EmployeeController::update/$1', ['filter' => 'permission:employee.update']);
    $routes->post('employees/(:num)/deactivate', 'Employees\EmployeeController::deactivate/$1', ['filter' => 'permission:employee.deactivate']);

    // Salary components.
    $routes->get('salary-components', 'Salary\SalaryComponentController::index', ['filter' => 'permission:salary.view']);
    $routes->post('salary-components', 'Salary\SalaryComponentController::store', ['filter' => 'permission:salary.update']);
    $routes->get('salary-components/(:num)/edit', 'Salary\SalaryComponentController::edit/$1', ['filter' => 'permission:salary.update']);
    $routes->post('salary-components/(:num)/update', 'Salary\SalaryComponentController::update/$1', ['filter' => 'permission:salary.update']);
    $routes->post('salary-components/(:num)/activate', 'Salary\SalaryComponentController::activate/$1', ['filter' => 'permission:salary.update']);
    $routes->post('salary-components/(:num)/deactivate', 'Salary\SalaryComponentController::deactivate/$1', ['filter' => 'permission:salary.update']);

    // Effective-dated employee salary structures.
    $routes->get('salary-structures', 'Salary\SalaryStructureController::overview', ['filter' => 'permission:salary.view']);
    $routes->get('employees/(:num)/salary-structures', 'Salary\SalaryStructureController::index/$1', ['filter' => 'permission:salary.view']);
    $routes->get('employees/(:num)/salary-structures/create', 'Salary\SalaryStructureController::create/$1', ['filter' => 'permission:salary.update']);
    $routes->post('employees/(:num)/salary-structures/create', 'Salary\SalaryStructureController::store/$1', ['filter' => 'permission:salary.update']);
    $routes->get('salary-structures/(:num)', 'Salary\SalaryStructureController::show/$1', ['filter' => 'permission:salary.view']);
    $routes->get('salary-structures/(:num)/edit', 'Salary\SalaryStructureController::edit/$1', ['filter' => 'permission:salary.update']);
    $routes->post('salary-structures/(:num)/update', 'Salary\SalaryStructureController::update/$1', ['filter' => 'permission:salary.update']);
    $routes->post('salary-structures/(:num)/activate', 'Salary\SalaryStructureController::activate/$1', ['filter' => 'permission:salary.update']);

    // Attendance: daily/monthly grid, CSV import and export.
    $routes->get('attendance', 'Attendance\AttendanceController::index', ['filter' => 'permission:attendance.view']);
    $routes->post('attendance/save', 'Attendance\AttendanceController::save', ['filter' => 'permission:attendance.update']);
    $routes->get('attendance/import', 'Attendance\AttendanceController::import', ['filter' => 'permission:attendance.import']);
    $routes->post('attendance/import/preview', 'Attendance\AttendanceController::previewImport', ['filter' => 'permission:attendance.import']);
    $routes->post('attendance/import/commit', 'Attendance\AttendanceController::commitImport', ['filter' => 'permission:attendance.import']);
    $routes->get('attendance/export', 'Attendance\AttendanceController::export', ['filter' => 'permission:attendance.view']);

    // Leave requests, review workflow and derived balances.
    $routes->get('leave', 'Leave\LeaveController::index', ['filter' => 'permission:leave.view']);
    $routes->get('leave/create', 'Leave\LeaveController::create', ['filter' => 'permission:leave.create']);
    $routes->post('leave/create', 'Leave\LeaveController::store', ['filter' => 'permission:leave.create']);
    $routes->post('leave/(:num)/approve', 'Leave\LeaveController::approve/$1', ['filter' => 'permission:leave.approve']);
    $routes->post('leave/(:num)/reject', 'Leave\LeaveController::reject/$1', ['filter' => 'permission:leave.approve']);
    $routes->post('leave/(:num)/cancel', 'Leave\LeaveController::cancel/$1', ['filter' => 'permission:leave.create']);
    $routes->get('leave/balances', 'Leave\LeaveController::balances', ['filter' => 'permission:leave.view']);

    // Leave type reference data.
    $routes->get('leave-types', 'Leave\LeaveTypeController::index', ['filter' => 'permission:reference.manage']);
    $routes->post('leave-types', 'Leave\LeaveTypeController::store', ['filter' => 'permission:reference.manage']);
    $routes->get('leave-types/(:num)/edit', 'Leave\LeaveTypeController::edit/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('leave-types/(:num)/update', 'Leave\LeaveTypeController::update/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('leave-types/(:num)/activate', 'Leave\LeaveTypeController::activate/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('leave-types/(:num)/deactivate', 'Leave\LeaveTypeController::deactivate/$1', ['filter' => 'permission:reference.manage']);

    // Payroll periods and runs.
    $routes->get('payroll', 'Payroll\PayrollPeriodController::index', ['filter' => 'permission:payroll.view']);
    $routes->get('payroll/periods', 'Payroll\PayrollPeriodController::index', ['filter' => 'permission:payroll.view']);
    $routes->post('payroll/periods', 'Payroll\PayrollPeriodController::store', ['filter' => 'permission:payroll.create']);
    $routes->get('payroll/runs', 'Payroll\PayrollRunController::index', ['filter' => 'permission:payroll.view']);
    $routes->post('payroll/runs/create', 'Payroll\PayrollRunController::store', ['filter' => 'permission:payroll.create']);
    $routes->get('payroll/runs/(:num)', 'Payroll\PayrollRunController::show/$1', ['filter' => 'permission:payroll.view']);
    $routes->post('payroll/runs/(:num)/calculate', 'Payroll\PayrollRunController::calculate/$1', ['filter' => 'permission:payroll.calculate']);
    $routes->post('payroll/runs/(:num)/mark-reviewed', 'Payroll\PayrollRunController::markReviewed/$1', ['filter' => 'permission:payroll.review']);
    $routes->post('payroll/runs/(:num)/finalize', 'Payroll\PayrollRunController::finalize/$1', ['filter' => 'permission:payroll.finalize']);
    $routes->post('payroll/runs/(:num)/publish', 'Payroll\PayrollRunController::publish/$1', ['filter' => 'permission:payroll.publish']);
    $routes->post('payroll/runs/(:num)/reverse', 'Payroll\PayrollRunController::reverse/$1', ['filter' => 'permission:payroll.reverse']);
    $routes->post('payroll/runs/(:num)/items/(:num)/tax-override', 'Payroll\PayrollRunController::overrideTax/$1/$2', ['filter' => 'permission:tax.override']);
    $routes->post('payroll/runs/(:num)/items/(:num)/payment-status', 'Payroll\PayrollRunController::updatePaymentStatus/$1/$2', ['filter' => 'permission:payroll.finalize']);

    // Payslips generated from finalized payroll snapshots.
    $routes->get('payslips', 'Payslip\PayslipController::index', ['filter' => 'permission:payslip.view']);
    $routes->get('payroll/items/(:num)/payslip', 'Payslip\PayslipController::show/$1', ['filter' => 'permission:payslip.view']);
    $routes->get('payroll/items/(:num)/payslip/download', 'Payslip\PayslipController::download/$1', ['filter' => 'permission:payslip.download']);

    // Payroll and operational reports with audited CSV export.
    $routes->get('reports', 'Reports\ReportController::index', ['filter' => 'permission:reports.view']);
    $routes->get('reports/export/csv', 'Reports\ReportController::export', ['filter' => 'permission:reports.export']);
    $routes->get('reports/(:segment)', 'Reports\ReportController::show/$1', ['filter' => 'permission:reports.view']);

    // Configurable, versioned tax rule sets.
    $routes->get('tax/rule-sets', 'Tax\TaxRuleSetController::index', ['filter' => 'permission:tax.view']);
    $routes->post('tax/rule-sets', 'Tax\TaxRuleSetController::store', ['filter' => 'permission:tax.configure']);
    $routes->get('tax/rule-sets/(:num)', 'Tax\TaxRuleSetController::show/$1', ['filter' => 'permission:tax.view']);
    $routes->post('tax/rule-sets/(:num)/update', 'Tax\TaxRuleSetController::update/$1', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/slabs', 'Tax\TaxRuleSetController::addSlab/$1', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/slabs/(:num)/delete', 'Tax\TaxRuleSetController::deleteSlab/$1/$2', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/exemptions', 'Tax\TaxRuleSetController::addExemption/$1', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/exemptions/(:num)/delete', 'Tax\TaxRuleSetController::deleteExemption/$1/$2', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/activate', 'Tax\TaxRuleSetController::activate/$1', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/archive', 'Tax\TaxRuleSetController::archive/$1', ['filter' => 'permission:tax.configure']);
    $routes->post('tax/rule-sets/(:num)/delete', 'Tax\TaxRuleSetController::delete/$1', ['filter' => 'permission:tax.configure']);

    // Administration: company profile and read-only audit trail.
    $routes->get('company-settings', 'Administration\CompanySettingsController::index', ['filter' => 'permission:settings.manage']);
    $routes->post('company-settings', 'Administration\CompanySettingsController::update', ['filter' => 'permission:settings.manage']);
    $routes->get('audit-logs', 'Administration\AuditLogController::index', ['filter' => 'permission:audit.view']);

    // Reference data.
    $routes->get('departments', 'Reference\DepartmentController::index', ['filter' => 'permission:reference.manage']);
    $routes->post('departments', 'Reference\DepartmentController::store', ['filter' => 'permission:reference.manage']);
    $routes->get('departments/(:num)/edit', 'Reference\DepartmentController::edit/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('departments/(:num)/update', 'Reference\DepartmentController::update/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('departments/(:num)/activate', 'Reference\DepartmentController::activate/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('departments/(:num)/deactivate', 'Reference\DepartmentController::deactivate/$1', ['filter' => 'permission:reference.manage']);

    $routes->get('designations', 'Reference\DesignationController::index', ['filter' => 'permission:reference.manage']);
    $routes->post('designations', 'Reference\DesignationController::store', ['filter' => 'permission:reference.manage']);
    $routes->get('designations/(:num)/edit', 'Reference\DesignationController::edit/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('designations/(:num)/update', 'Reference\DesignationController::update/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('designations/(:num)/activate', 'Reference\DesignationController::activate/$1', ['filter' => 'permission:reference.manage']);
    $routes->post('designations/(:num)/deactivate', 'Reference\DesignationController::deactivate/$1', ['filter' => 'permission:reference.manage']);
});
