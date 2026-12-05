<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeds roles, permission codes and role/permission mappings.
 *
 * Safe to run repeatedly: rows are matched by their unique codes/names.
 */
class RbacSeeder extends Seeder
{
    /**
     * @var array<string, array{module: string, description: string}>
     */
    private const PERMISSIONS = [
        'dashboard.view'      => ['module' => 'Dashboard', 'description' => 'View the dashboard'],
        'employee.view'       => ['module' => 'Employees', 'description' => 'View employee profiles'],
        'employee.create'     => ['module' => 'Employees', 'description' => 'Create employee profiles'],
        'employee.update'     => ['module' => 'Employees', 'description' => 'Update employee profiles'],
        'employee.deactivate' => ['module' => 'Employees', 'description' => 'Deactivate employees'],
        'reference.manage'    => ['module' => 'Reference Data', 'description' => 'Manage departments, designations and reference data'],
        'salary.view'         => ['module' => 'Salary', 'description' => 'View salary structures'],
        'salary.update'       => ['module' => 'Salary', 'description' => 'Create and update salary structures'],
        'attendance.view'     => ['module' => 'Attendance', 'description' => 'View attendance records'],
        'attendance.update'   => ['module' => 'Attendance', 'description' => 'Create and update attendance records'],
        'attendance.import'   => ['module' => 'Attendance', 'description' => 'Import attendance from CSV'],
        'leave.view'          => ['module' => 'Leave', 'description' => 'View leave records and balances'],
        'leave.create'        => ['module' => 'Leave', 'description' => 'Create leave requests'],
        'leave.approve'       => ['module' => 'Leave', 'description' => 'Approve or reject leave requests'],
        'payroll.view'        => ['module' => 'Payroll', 'description' => 'View payroll periods and runs'],
        'payroll.create'      => ['module' => 'Payroll', 'description' => 'Create payroll periods and runs'],
        'payroll.calculate'   => ['module' => 'Payroll', 'description' => 'Calculate payroll runs'],
        'payroll.review'      => ['module' => 'Payroll', 'description' => 'Review calculated payroll'],
        'payroll.finalize'    => ['module' => 'Payroll', 'description' => 'Finalize and lock payroll'],
        'payroll.publish'     => ['module' => 'Payroll', 'description' => 'Publish finalized payroll'],
        'payroll.reverse'     => ['module' => 'Payroll', 'description' => 'Reverse payroll with a reason'],
        'payslip.view'        => ['module' => 'Payslips', 'description' => 'View payslips'],
        'payslip.download'    => ['module' => 'Payslips', 'description' => 'Download payslip PDFs'],
        'reports.view'        => ['module' => 'Reports', 'description' => 'View payroll reports'],
        'reports.export'      => ['module' => 'Reports', 'description' => 'Export payroll reports'],
        'tax.view'            => ['module' => 'Tax Rules', 'description' => 'View tax rule sets'],
        'tax.configure'       => ['module' => 'Tax Rules', 'description' => 'Create and activate tax rules'],
        'tax.override'        => ['module' => 'Tax Rules', 'description' => 'Override payroll income tax with a reason'],
        'users.manage'        => ['module' => 'Administration', 'description' => 'Manage application users'],
        'roles.manage'        => ['module' => 'Administration', 'description' => 'Manage roles and permissions'],
        'settings.manage'     => ['module' => 'Administration', 'description' => 'Manage company settings'],
        'audit.view'          => ['module' => 'Administration', 'description' => 'View the audit log'],
    ];

    /**
     * @var array<string, array{description: string, permissions: list<string>|string}>
     */
    private const ROLES = [
        'super_admin' => [
            'description' => 'Full access to settings, users, roles, tax rules, payroll, and audit logs.',
            'permissions' => '*',
        ],
        'hr_manager' => [
            'description' => 'Manages employees, reference data, attendance, leave, and payroll preparation.',
            'permissions' => [
                'dashboard.view',
                'employee.view', 'employee.create', 'employee.update', 'employee.deactivate',
                'reference.manage',
                'salary.view',
                'attendance.view', 'attendance.update', 'attendance.import',
                'leave.view', 'leave.create', 'leave.approve',
                'payroll.view', 'payroll.create', 'payroll.calculate', 'payroll.review',
                'payslip.view', 'payslip.download',
                'reports.view', 'reports.export',
            ],
        ],
        'payroll_officer' => [
            'description' => 'Processes payroll runs, calculates salaries, generates payslips and reports.',
            'permissions' => [
                'dashboard.view',
                'employee.view',
                'salary.view',
                'attendance.view',
                'leave.view',
                'payroll.view', 'payroll.create', 'payroll.calculate', 'payroll.review',
                'payroll.finalize', 'payroll.publish',
                'payslip.view', 'payslip.download',
                'reports.view', 'reports.export',
            ],
        ],
        'employee' => [
            'description' => 'Restricted self-service role for viewing own payslips and leave records.',
            'permissions' => [
                'dashboard.view',
                'leave.view', 'leave.create',
                'payslip.view', 'payslip.download',
            ],
        ],
    ];

    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        foreach (self::PERMISSIONS as $code => $meta) {
            $existing = $this->db->table('permissions')->where('code', $code)->get()->getRowArray();

            if ($existing === null) {
                $this->db->table('permissions')->insert([
                    'code'        => $code,
                    'module'      => $meta['module'],
                    'description' => $meta['description'],
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            } else {
                $this->db->table('permissions')->where('id', $existing['id'])->update([
                    'module'      => $meta['module'],
                    'description' => $meta['description'],
                    'updated_at'  => $now,
                ]);
            }
        }

        $permissionIds = [];

        foreach ($this->db->table('permissions')->get()->getResultArray() as $row) {
            $permissionIds[(string) $row['code']] = (int) $row['id'];
        }

        foreach (self::ROLES as $name => $meta) {
            $role = $this->db->table('roles')->where('name', $name)->get()->getRowArray();

            if ($role === null) {
                $this->db->table('roles')->insert([
                    'name'        => $name,
                    'description' => $meta['description'],
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);

                $roleId = (int) $this->db->insertID();
            } else {
                $roleId = (int) $role['id'];

                $this->db->table('roles')->where('id', $roleId)->update([
                    'description' => $meta['description'],
                    'updated_at'  => $now,
                ]);
            }

            $codes = $meta['permissions'] === '*'
                ? array_keys(self::PERMISSIONS)
                : $meta['permissions'];

            foreach ($codes as $code) {
                if (! isset($permissionIds[$code])) {
                    continue;
                }

                $exists = $this->db->table('role_permissions')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionIds[$code])
                    ->countAllResults();

                if ($exists === 0) {
                    $this->db->table('role_permissions')->insert([
                        'role_id'       => $roleId,
                        'permission_id' => $permissionIds[$code],
                    ]);
                }
            }
        }
    }
}
