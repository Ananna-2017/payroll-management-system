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
final class ReferenceDataTest extends CIUnitTestCase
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

    public function testDepartmentPageLoadsForHrManager(): void
    {
        $hr = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])->get('departments');

        $result->assertOK();
        $result->assertSee('Departments');
    }

    public function testPayrollOfficerCannotManageReferenceData(): void
    {
        $payroll = $this->user('payroll');

        $result = $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('departments');

        $result->assertStatus(403);
        $result->assertSee('Access restricted');
    }

    public function testDepartmentIsCreatedWithAuditEvent(): void
    {
        $hr = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])->post('departments', [
            'department_name' => 'Sales & Marketing',
            'department_code' => 'sales',
        ]);

        $result->assertRedirectTo(site_url('departments'));
        $result->assertSessionHas('success', 'Department created.');

        $department = model(DepartmentModel::class)->where('department_name', 'Sales & Marketing')->first();

        $this->assertNotNull($department);
        $this->assertSame('SALES', $department['department_code']);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'department.created',
            'target_type' => 'department',
            'target_id'   => (int) $department['id'],
        ]);
    }

    public function testDuplicateDepartmentNameIsRejected(): void
    {
        $this->createDepartment(['department_name' => 'Finance', 'department_code' => 'FIN']);
        $hr = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])->post('departments', [
            'department_name' => 'Finance',
            'department_code' => 'FIN2',
        ]);

        $result->assertRedirectTo(site_url('departments'));
        $result->assertSessionHas('errors');
        $this->assertSame(1, model(DepartmentModel::class)->where('department_name', 'Finance')->countAllResults());
    }

    public function testDepartmentWithActiveEmployeesCannotBeDeactivated(): void
    {
        $departmentId = $this->createDepartment();
        $this->createEmployee(['department_id' => $departmentId]);
        $hr = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('departments/' . $departmentId . '/deactivate');

        $result->assertRedirectTo(site_url('departments'));
        $result->assertSessionHas('error', 'The department status was not changed.');

        $this->seeInDatabase('departments', ['id' => $departmentId, 'is_active' => 1]);
    }

    public function testUnusedDepartmentCanBeDeactivatedAndReactivated(): void
    {
        $departmentId = $this->createDepartment();
        $hr           = $this->user('hr');
        $session      = ['auth_user_id' => (int) $hr['id']];

        $this->withSession($session)->post('departments/' . $departmentId . '/deactivate')
            ->assertRedirectTo(site_url('departments'));

        $this->seeInDatabase('departments', ['id' => $departmentId, 'is_active' => 0]);
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'department.deactivated',
            'target_id'  => $departmentId,
        ]);

        $this->withSession($session)->post('departments/' . $departmentId . '/activate')
            ->assertRedirectTo(site_url('departments'));

        $this->seeInDatabase('departments', ['id' => $departmentId, 'is_active' => 1]);
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'department.activated',
            'target_id'  => $departmentId,
        ]);
    }

    public function testDesignationIsCreatedWithAuditEvent(): void
    {
        $hr = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])->post('designations', [
            'designation_name' => 'Senior Accountant',
        ]);

        $result->assertRedirectTo(site_url('designations'));
        $result->assertSessionHas('success', 'Designation created.');

        $designation = model(DesignationModel::class)->where('designation_name', 'Senior Accountant')->first();

        $this->assertNotNull($designation);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'designation.created',
            'target_type' => 'designation',
            'target_id'   => (int) $designation['id'],
        ]);
    }

    public function testDuplicateDesignationNameIsRejected(): void
    {
        $this->createDesignation(['designation_name' => 'Driver']);
        $hr = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])->post('designations', [
            'designation_name' => 'Driver',
        ]);

        $result->assertRedirectTo(site_url('designations'));
        $result->assertSessionHas('errors');
        $this->assertSame(1, model(DesignationModel::class)->where('designation_name', 'Driver')->countAllResults());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createDepartment(array $overrides = []): int
    {
        return (int) model(DepartmentModel::class)->insert(array_merge([
            'department_code' => 'TST' . random_int(100, 999),
            'department_name' => 'Department ' . random_int(1, 9999),
            'is_active'       => 1,
        ], $overrides), true);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createDesignation(array $overrides = []): int
    {
        return (int) model(DesignationModel::class)->insert(array_merge([
            'designation_name' => 'Designation ' . random_int(1, 9999),
            'is_active'        => 1,
        ], $overrides), true);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-' . random_int(1000, 9999),
            'first_name'        => 'Reference',
            'last_name'         => 'Employee',
            'joining_date'      => '2024-01-01',
            'employment_status' => EmployeeModel::STATUS_ACTIVE,
        ], $overrides), true);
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
