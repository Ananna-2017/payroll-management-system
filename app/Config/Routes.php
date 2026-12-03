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
