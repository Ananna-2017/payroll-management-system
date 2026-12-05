<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\PayrollPeriodModel;
use App\Models\PayrollRunModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureModel;
use App\Services\Payroll\PayrollService;
use CodeIgniter\Database\Seeder;

/**
 * Optional local demonstration data.
 *
 * This seeder is deliberately NOT part of DatabaseSeeder so automated tests and
 * production baseline installs stay minimal. Run it explicitly in a development
 * database:
 *
 *     php spark db:seed DemoSeeder
 *
 * It creates reference data, three employees, active salary structures, a small
 * attendance sample and one finalized payroll run so payslips and reports can be
 * explored immediately. Every record is matched by a stable code, so repeated
 * runs do not duplicate data. It never runs in production.
 */
class DemoSeeder extends Seeder
{
    private const PERIOD_CODE = 'DEMO-2024-04';

    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            log_message('warning', 'DemoSeeder: refusing to seed demonstration data in production.');

            return;
        }

        $now = date('Y-m-d H:i:s');

        $departments = [
            'HR'  => 'Human Resources',
            'FIN' => 'Finance',
            'ENG' => 'Engineering',
        ];

        $departmentIds = [];

        foreach ($departments as $code => $name) {
            $row = $this->db->table('departments')->where('department_code', $code)->get()->getRowArray();

            if ($row === null) {
                $this->db->table('departments')->insert([
                    'department_code' => $code,
                    'department_name' => $name,
                    'is_active'       => 1,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);

                $departmentIds[$code] = (int) $this->db->insertID();
            } else {
                $departmentIds[$code] = (int) $row['id'];
            }
        }

        $designations = ['HR Officer', 'Accountant', 'Software Engineer'];
        $designationIds = [];

        foreach ($designations as $name) {
            $row = $this->db->table('designations')->where('designation_name', $name)->get()->getRowArray();

            if ($row === null) {
                $this->db->table('designations')->insert([
                    'designation_name' => $name,
                    'is_active'        => 1,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ]);

                $designationIds[$name] = (int) $this->db->insertID();
            } else {
                $designationIds[$name] = (int) $row['id'];
            }
        }

        $components = [
            'DEMO-HOUSE' => [
                'component_name'   => 'House rent allowance',
                'component_type'   => SalaryComponentModel::TYPE_EARNING,
                'calculation_type' => SalaryComponentModel::CALC_FIXED,
                'taxable'          => 1,
                'display_order'    => 10,
            ],
            'DEMO-MEDICAL' => [
                'component_name'   => 'Medical allowance',
                'component_type'   => SalaryComponentModel::TYPE_EARNING,
                'calculation_type' => SalaryComponentModel::CALC_FIXED,
                'taxable'          => 1,
                'display_order'    => 20,
            ],
            'DEMO-PF' => [
                'component_name'   => 'Provident fund',
                'component_type'   => SalaryComponentModel::TYPE_DEDUCTION,
                'calculation_type' => SalaryComponentModel::CALC_FIXED,
                'taxable'          => 0,
                'display_order'    => 30,
            ],
        ];

        $componentIds = [];

        foreach ($components as $code => $meta) {
            $row = $this->db->table('salary_components')->where('component_code', $code)->get()->getRowArray();

            if ($row === null) {
                $this->db->table('salary_components')->insert(array_merge([
                    'component_code' => $code,
                    'is_recurring'   => 1,
                    'is_active'      => 1,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ], $meta));

                $componentIds[$code] = (int) $this->db->insertID();
            } else {
                $componentIds[$code] = (int) $row['id'];
            }
        }

        $employees = [
            [
                'employee_code'  => 'DEMO-001',
                'first_name'     => 'Ayesha',
                'last_name'      => 'Rahman',
                'email'          => 'demo.ayesha.rahman@payroll.local',
                'department'     => 'HR',
                'designation'    => 'HR Officer',
                'joining_date'   => '2019-01-15',
                'basic_salary'   => '40000.00',
                'house_rent'     => '12000.00',
                'medical'        => '2000.00',
                'provident_fund' => '3000.00',
            ],
            [
                'employee_code'  => 'DEMO-002',
                'first_name'     => 'Rafiq',
                'last_name'      => 'Hasan',
                'email'          => 'demo.rafiq.hasan@payroll.local',
                'department'     => 'FIN',
                'designation'    => 'Accountant',
                'joining_date'   => '2020-06-01',
                'basic_salary'   => '35000.00',
                'house_rent'     => '10000.00',
                'medical'        => '2000.00',
                'provident_fund' => '2500.00',
            ],
            [
                'employee_code'  => 'DEMO-003',
                'first_name'     => 'Nusrat',
                'last_name'      => 'Jahan',
                'email'          => 'demo.nusrat.jahan@payroll.local',
                'department'     => 'ENG',
                'designation'    => 'Software Engineer',
                'joining_date'   => '2021-03-10',
                'basic_salary'   => '50000.00',
                'house_rent'     => '15000.00',
                'medical'        => '2500.00',
                'provident_fund' => '4000.00',
            ],
        ];

        $employeeIds = [];
        $admin       = $this->db->table('users')->where('username', 'admin')->get()->getRowArray();
        $actorId     = $admin === null ? null : (int) $admin['id'];

        foreach ($employees as $employee) {
            $row = $this->db->table('employees')->where('employee_code', $employee['employee_code'])->get()->getRowArray();

            if ($row === null) {
                $this->db->table('employees')->insert([
                    'employee_code'     => $employee['employee_code'],
                    'first_name'        => $employee['first_name'],
                    'last_name'         => $employee['last_name'],
                    'email'             => $employee['email'],
                    'phone'             => null,
                    'address'           => 'Dhaka, Bangladesh',
                    'department_id'     => $departmentIds[$employee['department']],
                    'designation_id'    => $designationIds[$employee['designation']],
                    'joining_date'      => $employee['joining_date'],
                    'employment_status' => EmployeeModel::STATUS_ACTIVE,
                    'exit_date'         => null,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);

                $employeeId = (int) $this->db->insertID();
            } else {
                $employeeId = (int) $row['id'];
            }

            $employeeIds[$employee['employee_code']] = $employeeId;

            $structure = $this->db->table('employee_salary_structures')
                ->where('employee_id', $employeeId)
                ->where('status', SalaryStructureModel::STATUS_ACTIVE)
                ->get()
                ->getRowArray();

            if ($structure === null) {
                $this->db->table('employee_salary_structures')->insert([
                    'employee_id'    => $employeeId,
                    'effective_from' => '2019-01-01',
                    'effective_to'   => null,
                    'basic_salary'   => $employee['basic_salary'],
                    'status'         => SalaryStructureModel::STATUS_ACTIVE,
                    'notes'          => 'Demo salary structure.',
                    'created_by'     => $actorId,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);

                $structureId = (int) $this->db->insertID();
            } else {
                $structureId = (int) $structure['id'];
            }

            foreach ([
                'DEMO-HOUSE'   => $employee['house_rent'],
                'DEMO-MEDICAL' => $employee['medical'],
                'DEMO-PF'      => $employee['provident_fund'],
            ] as $code => $amount) {
                $itemExists = $this->db->table('employee_salary_structure_items')
                    ->where('salary_structure_id', $structureId)
                    ->where('salary_component_id', $componentIds[$code])
                    ->countAllResults();

                if ($itemExists > 0) {
                    continue;
                }

                $this->db->table('employee_salary_structure_items')->insert([
                    'salary_structure_id' => $structureId,
                    'salary_component_id' => $componentIds[$code],
                    'amount'              => $amount,
                    'percentage'          => null,
                    'calculation_base'    => null,
                    'taxable_override'    => null,
                ]);
            }
        }

        $this->seedAttendance($employeeIds, $now);
        $this->seedEmployeeLogin($employeeIds['DEMO-001'] ?? null, $now);

        if ($actorId === null) {
            log_message('warning', 'DemoSeeder: admin user not found; skipped payroll run creation.');

            return;
        }

        $period = $this->db->table('payroll_periods')->where('period_code', self::PERIOD_CODE)->get()->getRowArray();

        if ($period !== null) {
            return;
        }

        $this->db->table('payroll_periods')->insert([
            'period_code'            => self::PERIOD_CODE,
            'period_start'           => '2024-04-01',
            'period_end'             => '2024-04-30',
            'attendance_cutoff_date' => '2024-04-30',
            'status'                 => PayrollPeriodModel::STATUS_OPEN,
            'created_by'             => $actorId,
            'created_at'             => $now,
            'updated_at'             => $now,
        ]);

        $periodId = (int) $this->db->insertID();

        $this->db->table('payroll_runs')->insert([
            'payroll_period_id' => $periodId,
            'run_number'        => 1,
            'run_type'          => PayrollRunModel::TYPE_REGULAR,
            'status'            => PayrollRunModel::STATUS_DRAFT,
            'created_by'        => $actorId,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        $runId  = (int) $this->db->insertID();
        $payroll = new PayrollService();

        $calculated = $payroll->calculateRun($runId, $actorId);

        if (! $calculated['ok']) {
            log_message('warning', 'DemoSeeder: payroll calculation failed: {errors}', [
                'errors' => json_encode($calculated['errors']),
            ]);

            return;
        }

        $payroll->markReviewed($runId, $actorId);
        $payroll->finalizeRun($runId, true, $actorId);
    }

    /**
     * @param array<string, int> $employeeIds
     */
    private function seedAttendance(array $employeeIds, string $now): void
    {
        foreach ($employeeIds as $employeeId) {
            foreach (['2024-04-01', '2024-04-02', '2024-04-03'] as $date) {
                $exists = $this->db->table('attendance_records')
                    ->where('employee_id', $employeeId)
                    ->where('attendance_date', $date)
                    ->countAllResults();

                if ($exists > 0) {
                    continue;
                }

                $this->db->table('attendance_records')->insert([
                    'employee_id'     => $employeeId,
                    'attendance_date' => $date,
                    'status'          => AttendanceRecordModel::STATUS_PRESENT,
                    'minutes_late'    => 0,
                    'remarks'         => 'Demo attendance record.',
                    'source'          => AttendanceRecordModel::SOURCE_MANUAL,
                    'created_by'      => null,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            }
        }
    }

    private function seedEmployeeLogin(?int $employeeId, string $now): void
    {
        if ($employeeId === null) {
            return;
        }

        $role = $this->db->table('roles')->where('name', 'employee')->get()->getRowArray();

        if ($role === null) {
            return;
        }

        $user = $this->db->table('users')->where('username', 'employee')->get()->getRowArray();

        if ($user === null) {
            $this->db->table('users')->insert([
                'employee_id'   => $employeeId,
                'username'      => 'employee',
                'email'         => 'employee@payroll.local',
                'full_name'     => 'Ayesha Rahman (Demo)',
                'password_hash' => password_hash('Employee@123456', PASSWORD_DEFAULT),
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            $userId = (int) $this->db->insertID();
        } else {
            $userId = (int) $user['id'];
        }

        $linkExists = $this->db->table('user_roles')
            ->where('user_id', $userId)
            ->where('role_id', (int) $role['id'])
            ->countAllResults();

        if ($linkExists === 0) {
            $this->db->table('user_roles')->insert([
                'user_id' => $userId,
                'role_id' => (int) $role['id'],
            ]);
        }
    }
}
