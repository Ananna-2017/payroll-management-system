<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DepartmentModel;
use App\Models\DesignationModel;
use App\Models\EmployeeModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class EmployeeManagementTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = 'App\Database\Seeds\DatabaseSeeder';
    protected $seedOnce    = false;

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->resetServices();
    }

    public function testGuestIsRedirectedFromEmployeeList(): void
    {
        $this->get('employees')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeListLoadsForUserWithViewPermission(): void
    {
        $employeeId = $this->createEmployee(['first_name' => 'Listed', 'last_name' => 'Person']);
        $payroll    = $this->user('payroll');

        $result = $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('employees');

        $result->assertOK();
        $result->assertSee('Employees');
        $result->assertSee('Listed Person');

        $this->assertSame(1, model(EmployeeModel::class)->where('id', $employeeId)->countAllResults());
    }

    public function testUserWithoutCreatePermissionCannotOpenCreateForm(): void
    {
        $payroll = $this->user('payroll');

        $result = $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('employees/create');

        $result->assertStatus(403);
        $result->assertSee('Access restricted');
    }

    public function testCreateEmployeeRequiresMandatoryFields(): void
    {
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('employees', [
            'employee_code'     => '',
            'first_name'        => '',
            'joining_date'      => '',
            'employment_status' => 'active',
        ]);

        $result->assertRedirectTo(site_url('employees/create'));
        $result->assertSessionHas('errors');

        $this->dontSeeInDatabase('employees', ['employee_code' => '']);
    }

    public function testDuplicateEmployeeCodeIsRejected(): void
    {
        $this->createEmployee(['employee_code' => 'EMP-100']);
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('employees', [
            'employee_code'     => 'EMP-100',
            'first_name'        => 'Duplicate',
            'joining_date'      => '2025-01-01',
            'employment_status' => 'active',
        ]);

        $result->assertRedirectTo(site_url('employees/create'));
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('employee_code', $errors);
        $this->assertSame(1, model(EmployeeModel::class)->where('employee_code', 'EMP-100')->countAllResults());
    }

    public function testCreateEmployeePersistsRecordAndAuditEvent(): void
    {
        $admin        = $this->user('admin');
        $departmentId = $this->createDepartment();
        $designationId = $this->createDesignation();

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('employees', [
            'employee_code'     => 'EMP-200',
            'first_name'        => 'New',
            'last_name'         => 'Hire',
            'email'             => 'new.hire@example.com',
            'phone'             => '+880 1700 000000',
            'address'           => 'Dhaka',
            'department_id'     => $departmentId,
            'designation_id'    => $designationId,
            'joining_date'      => '2025-02-01',
            'employment_status' => 'active',
        ]);

        $employee = model(EmployeeModel::class)->where('employee_code', 'EMP-200')->first();

        $this->assertNotNull($employee);
        $result->assertRedirectTo(site_url('employees/' . $employee['id']));
        $result->assertSessionHas('success', 'Employee created successfully.');

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'employee.created',
            'target_type' => 'employee',
            'target_id'   => (int) $employee['id'],
            'user_id'     => (int) $admin['id'],
        ]);
    }

    public function testUpdateEmployeePersistsChangesAndAuditEvent(): void
    {
        $employeeId = $this->createEmployee(['first_name' => 'Before']);
        $admin      = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('employees/' . $employeeId . '/update', [
            'employee_code'     => 'EMP-300',
            'first_name'        => 'After',
            'last_name'         => 'Update',
            'joining_date'      => '2025-03-01',
            'employment_status' => 'active',
        ]);

        $result->assertRedirectTo(site_url('employees/' . $employeeId));
        $result->assertSessionHas('success', 'Employee updated successfully.');

        $this->seeInDatabase('employees', [
            'id'           => $employeeId,
            'employee_code' => 'EMP-300',
            'first_name'   => 'After',
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'employee.updated',
            'target_type' => 'employee',
            'target_id'   => $employeeId,
        ]);
    }

    public function testDeactivatePreservesHistoryAndAuditsReason(): void
    {
        $employeeId = $this->createEmployee([
            'employee_code' => 'EMP-400',
            'joining_date'  => '2024-01-01',
        ]);
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('employees/' . $employeeId . '/deactivate', [
                'exit_date' => '2025-06-30',
                'reason'    => 'Resignation',
            ]);

        $result->assertRedirectTo(site_url('employees/' . $employeeId));
        $result->assertSessionHas('success', 'Employee deactivated. History is preserved for payroll and reports.');

        $this->seeInDatabase('employees', [
            'id'                => $employeeId,
            'employment_status' => 'inactive',
            'exit_date'         => '2025-06-30',
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'employee.deactivated',
            'target_type' => 'employee',
            'target_id'   => $employeeId,
            'reason'      => 'Resignation',
        ]);
    }

    public function testDeactivateRejectsExitDateBeforeJoiningDate(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2025-01-01']);
        $admin      = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('employees/' . $employeeId . '/deactivate', [
                'exit_date' => '2024-12-31',
            ]);

        $result->assertRedirectTo(site_url('employees/' . $employeeId));
        $result->assertSessionHas('errors');

        $this->seeInDatabase('employees', [
            'id'                => $employeeId,
            'employment_status' => 'active',
        ]);
    }

    public function testSearchMatchesNameAndCodeButNotUnrelatedEmployees(): void
    {
        $this->createEmployee(['employee_code' => 'EMP-500', 'first_name' => 'Ayesha', 'last_name' => 'Karim']);
        $this->createEmployee(['employee_code' => 'EMP-501', 'first_name' => 'Bashir', 'last_name' => 'Ahmed']);
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->get('employees?q=Ayesha');

        $result->assertOK();
        $result->assertSee('Ayesha Karim');
        $result->assertDontSee('Bashir Ahmed');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-' . random_int(1000, 9999),
            'first_name'        => 'Test',
            'last_name'         => 'Employee',
            'email'             => null,
            'phone'             => null,
            'address'           => null,
            'department_id'     => null,
            'designation_id'    => null,
            'joining_date'      => '2024-01-01',
            'employment_status' => EmployeeModel::STATUS_ACTIVE,
            'exit_date'         => null,
        ], $overrides), true);
    }

    private function createDepartment(): int
    {
        return (int) model(DepartmentModel::class)->insert([
            'department_code' => 'TST' . random_int(100, 999),
            'department_name' => 'Test Department ' . random_int(1, 9999),
            'is_active'       => 1,
        ], true);
    }

    private function createDesignation(): int
    {
        return (int) model(DesignationModel::class)->insert([
            'designation_name' => 'Test Designation ' . random_int(1, 9999),
            'is_active'        => 1,
        ], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function user(string $username): array
    {
        $user = model(UserModel::class)->where('username', $username)->first();

        $this->assertNotNull($user, 'Seeded user ' . $username . ' was not found.');

        return $user;
    }
}
