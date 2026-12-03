<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EmployeeModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class SalaryStructureTest extends CIUnitTestCase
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

    public function testGuestIsRedirectedFromSalaryStructures(): void
    {
        $this->get('salary-structures')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeRoleCannotViewSalaryStructures(): void
    {
        $employee = $this->userWithRole('employee', 'salary_employee');

        $result = $this->withSession(['auth_user_id' => (int) $employee['id']])->get('salary-structures');

        $result->assertStatus(403);
        $result->assertSee('Access restricted');
    }

    public function testPayrollOfficerCanViewButCannotManageStructures(): void
    {
        $employeeId = $this->createEmployee();
        $payroll    = $this->user('payroll');

        $list = $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('salary-structures');
        $list->assertOK();
        $list->assertSee('Salary structures');

        $history = $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->get('employees/' . $employeeId . '/salary-structures');
        $history->assertOK();
        $history->assertSee('Salary history');

        $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->get('employees/' . $employeeId . '/salary-structures/create')
            ->assertStatus(403);
    }

    public function testComponentIsCreatedWithAuditEvent(): void
    {
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('salary-components', [
            'component_code'   => 'HRA',
            'component_name'   => 'House Rent Allowance',
            'component_type'   => 'earning',
            'calculation_type' => 'fixed',
            'display_order'    => 20,
            'taxable'          => '1',
            'is_recurring'     => '1',
        ]);

        $result->assertRedirectTo(site_url('salary-components'));
        $result->assertSessionHas('success', 'Salary component created.');

        $component = model(SalaryComponentModel::class)->where('component_code', 'HRA')->first();

        $this->assertNotNull($component);
        $this->assertSame(1, (int) $component['is_active']);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'salary_component.created',
            'target_type' => 'salary_component',
            'target_id'   => (int) $component['id'],
            'user_id'     => (int) $admin['id'],
        ]);
    }

    public function testDuplicateComponentCodeIsRejected(): void
    {
        $this->createComponent(['component_code' => 'HRA']);
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('salary-components', [
            'component_code'   => 'HRA',
            'component_name'   => 'Duplicate rent',
            'component_type'   => 'earning',
            'calculation_type' => 'fixed',
        ]);

        $result->assertRedirectTo(site_url('salary-components'));
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('component_code', $errors);
        $this->assertSame(1, model(SalaryComponentModel::class)->where('component_code', 'HRA')->countAllResults());
    }

    public function testCreateStructurePersistsItemsAndAuditEvent(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2023-01-01']);
        $hra        = $this->createComponent([
            'component_code'   => 'HRA',
            'component_name'   => 'House Rent',
            'component_type'   => 'earning',
            'calculation_type' => 'fixed',
            'taxable'          => 1,
        ]);
        $tax = $this->createComponent([
            'component_code'   => 'TAX',
            'component_name'   => 'Tax deduction',
            'component_type'   => 'deduction',
            'calculation_type' => 'percentage',
            'taxable'          => 0,
        ]);
        $admin = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('employees/' . $employeeId . '/salary-structures/create', [
                'effective_from' => '2024-01-01',
                'basic_salary'   => '50000.00',
                'items'          => [
                    $hra => ['included' => '1', 'amount' => '10000.00'],
                    $tax => ['included' => '1', 'percentage' => '5.0000'],
                ],
            ]);

        $structure = model(SalaryStructureModel::class)
            ->where('employee_id', $employeeId)
            ->orderBy('id', 'DESC')
            ->first();

        $this->assertNotNull($structure);
        $result->assertRedirectTo(site_url('salary-structures/' . $structure['id']));
        $result->assertSessionHas('success', 'Draft salary structure created. Review it, then activate it.');

        $this->assertSame(SalaryStructureModel::STATUS_DRAFT, $structure['status']);
        $this->assertSame('50000.00', $structure['basic_salary']);

        $items = model(SalaryStructureItemModel::class)->forStructure((int) $structure['id']);

        $this->assertCount(2, $items);
        $this->seeInDatabase('employee_salary_structure_items', [
            'salary_structure_id' => (int) $structure['id'],
            'salary_component_id' => $hra,
            'amount'              => '10000.00',
        ]);
        $this->seeInDatabase('employee_salary_structure_items', [
            'salary_structure_id' => (int) $structure['id'],
            'salary_component_id' => $tax,
            'percentage'          => '5.0000',
            'calculation_base'    => 'basic',
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'salary_structure.created',
            'target_type' => 'salary_structure',
            'target_id'   => (int) $structure['id'],
        ]);

        $show = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->get('salary-structures/' . $structure['id']);
        $show->assertOK();
        $show->assertSee('BDT 57,500.00');
    }

    public function testStructureCannotStartBeforeEmployeeJoiningDate(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2024-01-01']);
        $admin      = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('employees/' . $employeeId . '/salary-structures/create', [
                'effective_from' => '2023-12-31',
                'basic_salary'   => '50000.00',
            ]);

        $result->assertRedirectTo(site_url('employees/' . $employeeId . '/salary-structures/create'));
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('effective_from', $errors);

        $this->dontSeeInDatabase('employee_salary_structures', ['employee_id' => $employeeId]);
    }

    public function testPercentageAboveOneHundredIsRejected(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2023-01-01']);
        $component  = $this->createComponent(['calculation_type' => 'percentage']);
        $admin      = $this->user('admin');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('employees/' . $employeeId . '/salary-structures/create', [
                'effective_from' => '2024-01-01',
                'basic_salary'   => '50000.00',
                'items'          => [
                    $component => ['included' => '1', 'percentage' => '150.0000'],
                ],
            ]);

        $result->assertSessionHas('errors');
        $this->assertArrayHasKey('items.' . $component . '.percentage', session('errors'));

        $this->dontSeeInDatabase('employee_salary_structures', ['employee_id' => $employeeId]);
    }

    public function testActivationSupersedesPreviousStructureAndPreservesHistory(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2023-01-01']);
        $hra        = $this->createComponent(['component_code' => 'HRA', 'calculation_type' => 'fixed']);
        $admin      = $this->user('admin');

        $firstId  = $this->createStructure($admin, $employeeId, '2024-01-01', '50000.00', $hra, '10000.00');
        $secondId = $this->createStructure($admin, $employeeId, '2024-07-01', '60000.00', $hra, '12000.00');

        $activateFirst = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-structures/' . $firstId . '/activate');
        $activateFirst->assertRedirectTo(site_url('salary-structures/' . $firstId));
        $activateFirst->assertSessionHas('success');

        $this->seeInDatabase('employee_salary_structures', [
            'id'     => $firstId,
            'status' => SalaryStructureModel::STATUS_ACTIVE,
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'salary_structure.activated',
            'target_id'  => $firstId,
        ]);

        $activateSecond = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-structures/' . $secondId . '/activate');
        $activateSecond->assertRedirectTo(site_url('salary-structures/' . $secondId));
        $activateSecond->assertSessionHas('success');

        $this->seeInDatabase('employee_salary_structures', [
            'id'           => $firstId,
            'status'       => SalaryStructureModel::STATUS_SUPERSEDED,
            'effective_to' => '2024-06-30',
        ]);
        $this->seeInDatabase('employee_salary_structures', [
            'id'     => $secondId,
            'status' => SalaryStructureModel::STATUS_ACTIVE,
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'salary_structure.superseded',
            'target_id'  => $firstId,
        ]);

        // The superseded structure keeps its original captured lines.
        $this->assertSame(1, model(SalaryStructureItemModel::class)
            ->where('salary_structure_id', $firstId)
            ->where('amount', '10000.00')
            ->countAllResults());
        $this->assertSame(1, model(SalaryStructureModel::class)
            ->where('employee_id', $employeeId)
            ->where('status', SalaryStructureModel::STATUS_ACTIVE)
            ->countAllResults());
    }

    public function testActivationRejectsBackdatedStructureThatWouldOverlap(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2023-01-01']);
        $admin      = $this->user('admin');

        $activeId  = $this->createStructure($admin, $employeeId, '2024-07-01', '60000.00');
        $backdated = $this->createStructure($admin, $employeeId, '2024-06-01', '55000.00');

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-structures/' . $activeId . '/activate')
            ->assertSessionHas('success');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-structures/' . $backdated . '/activate');

        $result->assertRedirectTo(site_url('salary-structures/' . $backdated));
        $result->assertSessionHas('errors');

        $this->seeInDatabase('employee_salary_structures', [
            'id'     => $activeId,
            'status' => SalaryStructureModel::STATUS_ACTIVE,
        ]);
        $this->seeInDatabase('employee_salary_structures', [
            'id'     => $backdated,
            'status' => SalaryStructureModel::STATUS_DRAFT,
        ]);
    }

    public function testActiveStructureCannotBeEdited(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2023-01-01']);
        $admin      = $this->user('admin');
        $structureId = $this->createStructure($admin, $employeeId, '2024-01-01', '50000.00');

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-structures/' . $structureId . '/activate')
            ->assertSessionHas('success');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-structures/' . $structureId . '/update', [
                'effective_from' => '2024-01-01',
                'basic_salary'   => '99999.00',
            ]);

        $result->assertRedirectTo(site_url('salary-structures/' . $structureId . '/edit'));
        $result->assertSessionHas('error', 'The salary structure was not updated.');

        $this->seeInDatabase('employee_salary_structures', [
            'id'           => $structureId,
            'status'       => SalaryStructureModel::STATUS_ACTIVE,
            'basic_salary' => '50000.00',
        ]);
    }

    public function testComponentUsedByDraftStructureCannotBeDeactivated(): void
    {
        $employeeId = $this->createEmployee(['joining_date' => '2023-01-01']);
        $component  = $this->createComponent(['component_code' => 'HRA']);
        $admin      = $this->user('admin');

        $this->createStructure($admin, $employeeId, '2024-01-01', '50000.00', $component, '10000.00');

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('salary-components/' . $component . '/deactivate');

        $result->assertRedirectTo(site_url('salary-components'));
        $result->assertSessionHas('errors');

        $this->seeInDatabase('salary_components', [
            'id'        => $component,
            'is_active' => 1,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-' . random_int(1000, 9999),
            'first_name'        => 'Salary',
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

    /**
     * @param array<string, mixed> $overrides
     */
    private function createComponent(array $overrides = []): int
    {
        $suffix = (string) random_int(1000, 9999);

        return (int) model(SalaryComponentModel::class)->insert(array_merge([
            'component_code'   => 'CMP' . $suffix,
            'component_name'   => 'Component ' . $suffix,
            'component_type'   => 'earning',
            'calculation_type' => 'fixed',
            'taxable'          => 1,
            'is_recurring'     => 1,
            'is_active'        => 1,
            'display_order'    => 10,
        ], $overrides), true);
    }

    /**
     * @param array<string, mixed> $admin
     */
    private function createStructure(
        array $admin,
        int $employeeId,
        string $from,
        string $basic,
        ?int $componentId = null,
        ?string $amount = null,
    ): int {
        $payload = [
            'effective_from' => $from,
            'basic_salary'   => $basic,
        ];

        if ($componentId !== null) {
            $payload['items'] = [
                $componentId => [
                    'included' => '1',
                    'amount'   => $amount ?? '0.01',
                ],
            ];
        }

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('employees/' . $employeeId . '/salary-structures/create', $payload)
            ->assertSessionHas('success');

        $structure = model(SalaryStructureModel::class)
            ->where('employee_id', $employeeId)
            ->orderBy('id', 'DESC')
            ->first();

        $this->assertNotNull($structure);

        return (int) $structure['id'];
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

    /**
     * Create an active user attached to a seeded role that has no demo account.
     *
     * @return array<string, mixed>
     */
    private function userWithRole(string $role, string $username): array
    {
        $roleRow = db_connect()->table('roles')->where('name', $role)->get()->getRowArray();

        $this->assertNotNull($roleRow, 'Role ' . $role . ' was not found.');

        $userId = (int) model(UserModel::class)->insert([
            'username'      => $username,
            'email'         => $username . '@example.com',
            'full_name'     => 'Limited User',
            'password_hash' => password_hash('Limited@123456', PASSWORD_DEFAULT),
            'is_active'     => 1,
        ], true);

        db_connect()->table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => (int) $roleRow['id'],
        ]);

        return model(UserModel::class)->find($userId) ?? [];
    }
}
