<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\PayrollItemModel;
use App\Models\PayrollPeriodModel;
use App\Models\PayrollRunModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use App\Models\TaxExemptionModel;
use App\Models\TaxRuleSetModel;
use App\Models\UserModel;
use App\Services\Payroll\PayrollService;
use App\Services\Tax\TaxService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class TaxTest extends CIUnitTestCase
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

    public function testGuestIsRedirectedFromTaxConfiguration(): void
    {
        $this->get('tax/rule-sets')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeCannotAccessTaxConfiguration(): void
    {
        $employee = $this->userWithRole('employee', 'tax_employee');

        $this->withSession(['auth_user_id' => (int) $employee['id']])
            ->get('tax/rule-sets')
            ->assertStatus(403);

        $this->withSession(['auth_user_id' => (int) $employee['id']])
            ->post('tax/rule-sets', ['tax_year' => '2030', 'version_label' => 'Forbidden'])
            ->assertStatus(403);
    }

    public function testRuleSetLifecycleValidatesSlabsAndRequiresReviewerConfirmation(): void
    {
        $admin   = $this->user('admin');
        $session = ['auth_user_id' => (int) $admin['id']];

        $created = $this->withSession($session)->post('tax/rule-sets', [
            'tax_year'       => '2030-2031',
            'version_label'  => 'Lifecycle test v1',
            'effective_from' => '2030-07-01',
            'effective_to'   => '2031-06-30',
            'notes'          => 'Synthetic configuration used by tests only.',
            'is_placeholder' => '0',
        ]);

        $created->assertRedirect();
        $created->assertSessionHas('success');

        $ruleSet = model(TaxRuleSetModel::class)
            ->where('version_label', 'Lifecycle test v1')
            ->first();

        $this->assertNotNull($ruleSet);
        $ruleSetId = (int) $ruleSet['id'];
        $this->assertSame(TaxRuleSetModel::STATUS_DRAFT, $ruleSet['status']);

        $show = $this->withSession($session)->get('tax/rule-sets/' . $ruleSetId);
        $show->assertOK();
        $show->assertSee('Lifecycle test v1');

        $invalidSlab = $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/slabs', [
            'lower_limit'  => '10000.00',
            'upper_limit'  => '5000.00',
            'rate_percent' => '10.0000',
        ]);

        $invalidSlab->assertSessionHas('errors');
        $this->assertArrayHasKey('upper_limit', session('errors'));

        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/slabs', [
            'lower_limit'  => '0.00',
            'upper_limit'  => '100000.00',
            'rate_percent' => '0.0000',
        ])->assertSessionHas('success');

        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/slabs', [
            'lower_limit'  => '50000.00',
            'upper_limit'  => '200000.00',
            'rate_percent' => '10.0000',
        ])->assertSessionHas('errors');

        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/slabs', [
            'lower_limit'  => '100000.00',
            'upper_limit'  => null,
            'rate_percent' => '15.0000',
        ])->assertSessionHas('success');

        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/exemptions', [
            'rule_code'   => 'THRESHOLD',
            'description' => 'Synthetic tax-free amount',
            'rule_type'   => TaxExemptionModel::TYPE_THRESHOLD,
            'amount'      => '50000.00',
        ])->assertSessionHas('success');

        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/exemptions', [
            'rule_code'   => 'DOUBLE',
            'description' => 'Invalid both amount and percentage',
            'rule_type'   => TaxExemptionModel::TYPE_EXEMPTION,
            'amount'      => '1000.00',
            'percentage'  => '10.0000',
        ])->assertSessionHas('errors');

        $unreviewed = $this->withSession($session)
            ->post('tax/rule-sets/' . $ruleSetId . '/activate', ['reviewed' => '0']);

        $unreviewed->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));

        $this->withSession($session)
            ->post('tax/rule-sets/' . $ruleSetId . '/activate', ['reviewed' => '1'])
            ->assertSessionHas('success');

        $this->seeInDatabase('tax_rule_sets', [
            'id'             => $ruleSetId,
            'status'         => TaxRuleSetModel::STATUS_ACTIVE,
            'is_placeholder' => 0,
            'approved_by'    => (int) $admin['id'],
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'tax_rule_set.activated',
            'target_type' => 'tax_rule_set',
            'target_id'   => $ruleSetId,
            'user_id'     => (int) $admin['id'],
        ]);

        // Active rule sets are immutable; slabs cannot be added and details
        // cannot be edited.
        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/slabs', [
            'lower_limit'  => '300000.00',
            'upper_limit'  => null,
            'rate_percent' => '20.0000',
        ])->assertSessionHas('errors');

        $this->withSession($session)->post('tax/rule-sets/' . $ruleSetId . '/update', [
            'tax_year'       => '2030-2031',
            'version_label'  => 'Changed after activation',
            'effective_from' => '2030-07-01',
            'effective_to'   => '2031-06-30',
        ])->assertSessionHas('errors');

        $this->seeInDatabase('tax_rule_sets', [
            'id'            => $ruleSetId,
            'version_label' => 'Lifecycle test v1',
        ]);
    }

    public function testOverlappingActiveRuleSetsAreRejected(): void
    {
        $actor = (int) $this->user('admin')['id'];
        $tax   = new TaxService();

        $first = $tax->createRuleSet([
            'tax_year'       => '2032',
            'version_label'  => 'Overlap first',
            'effective_from' => '2032-01-01',
            'effective_to'   => '2032-12-31',
            'is_placeholder' => '0',
        ], $actor);

        $this->assertTrue($first['ok']);
        $this->assertTrue($tax->addSlab((int) $first['id'], [
            'lower_limit' => '0.00',
            'upper_limit' => '100000.00',
            'rate_percent' => '5.0000',
        ], $actor)['ok']);
        $this->assertTrue($tax->activate((int) $first['id'], true, $actor)['ok']);

        $second = $tax->createRuleSet([
            'tax_year'       => '2033',
            'version_label'  => 'Overlap second',
            'effective_from' => '2032-06-01',
            'effective_to'   => '2033-05-31',
            'is_placeholder' => '0',
        ], $actor);

        $this->assertTrue($second['ok']);
        $this->assertTrue($tax->addSlab((int) $second['id'], [
            'lower_limit' => '0.00',
            'upper_limit' => '100000.00',
            'rate_percent' => '6.0000',
        ], $actor)['ok']);

        $result = $tax->activate((int) $second['id'], true, $actor);

        $this->assertFalse($result['ok']);
        $this->assertArrayHasKey('_form', $result['errors']);
        $this->assertStringContainsString('overlaps', $result['errors']['_form']);

        $this->seeInDatabase('tax_rule_sets', [
            'id'     => (int) $second['id'],
            'status' => TaxRuleSetModel::STATUS_DRAFT,
        ]);
    }

    public function testPayrollUsesActiveRulesSnapshotsTaxAndAllowsAuditedOverride(): void
    {
        $admin   = $this->user('admin');
        $actorId = (int) $admin['id'];
        $tax     = new TaxService();

        $created = $tax->createRuleSet([
            'tax_year'       => '2024-2025',
            'version_label'  => 'Synthetic payroll tax v1',
            'effective_from' => '2024-01-01',
            'effective_to'   => '2024-12-31',
            'notes'          => 'Synthetic test-only rule set. Not legal tax advice.',
            'is_placeholder' => '0',
        ], $actorId);

        $this->assertTrue($created['ok']);
        $ruleSetId = (int) $created['id'];

        $this->assertTrue($tax->addSlab($ruleSetId, [
            'lower_limit'  => '0.00',
            'upper_limit'  => '20000.00',
            'rate_percent' => '0.0000',
        ], $actorId)['ok']);

        $this->assertTrue($tax->addSlab($ruleSetId, [
            'lower_limit'  => '20000.00',
            'upper_limit'  => null,
            'rate_percent' => '10.0000',
        ], $actorId)['ok']);

        $this->assertTrue($tax->addExemption($ruleSetId, [
            'rule_code'   => 'THRESHOLD',
            'description' => 'Synthetic fixed threshold',
            'rule_type'   => TaxExemptionModel::TYPE_THRESHOLD,
            'amount'      => '10000.00',
        ], $actorId)['ok']);

        $this->assertTrue($tax->activate($ruleSetId, true, $actorId)['ok']);

        $employee = $this->createEmployee(['employee_code' => 'EMP-TAX-1']);
        $this->createStructure($employee, '30000.00', [
            ['code' => 'HRA', 'name' => 'House Rent Allowance', 'type' => 'earning', 'amount' => '3000.00', 'taxable' => 1, 'order' => 10],
            ['code' => 'PF', 'name' => 'Provident Fund', 'type' => 'deduction', 'amount' => '500.00', 'taxable' => 0, 'order' => 20],
        ]);
        $this->insertAttendance($employee, '2024-04-10', AttendanceRecordModel::STATUS_ABSENT);

        $periodId = $this->createPeriod('TAX-2024-04', '2024-04-01', '2024-04-30');
        $runId    = $this->createRun($periodId, $actorId);

        $this->withSession(['auth_user_id' => $actorId])
            ->post('payroll/runs/' . $runId . '/calculate')
            ->assertSessionHas('success');

        $run = model(PayrollRunModel::class)->find($runId);
        $this->assertNotNull($run);
        $this->assertSame($ruleSetId, (int) $run['tax_rule_set_id']);

        $item = model(PayrollItemModel::class)->where('payroll_run_id', $runId)->first();
        $this->assertNotNull($item);

        // Taxable earnings 33000 - 1100 unpaid absence = 31900.
        // Threshold 10000 leaves 21900. First 20000 is 0%; 1900 at 10% = 190.
        $this->assertSame('190.00', $item['income_tax']);
        $this->assertSame('31210.00', $item['net_salary']);
        $this->assertNotNull($item['tax_snapshot_json']);

        $snapshot = json_decode((string) $item['tax_snapshot_json'], true);
        $this->assertSame($ruleSetId, (int) $snapshot['tax_rule_set_id']);
        $this->assertSame('Synthetic payroll tax v1', $snapshot['version_label']);
        $this->assertSame('190.00', $snapshot['calculation']['tax']);
        $this->assertCount(2, $snapshot['calculation']['slab_breakdown']);

        $show = $this->withSession(['auth_user_id' => $actorId])
            ->get('payroll/runs/' . $runId);
        $show->assertOK();
        $show->assertSee('Synthetic payroll tax v1');
        $show->assertSee('Tax snapshot');
        $show->assertSee('190.00');

        $overridden = $this->withSession(['auth_user_id' => $actorId])
            ->post('payroll/runs/' . $runId . '/items/' . (int) $item['id'] . '/tax-override', [
                'tax_amount'      => '100.00',
                'override_reason' => 'Reviewer-approved correction for a verified prior-period adjustment.',
            ]);

        $overridden->assertRedirect();
        $overridden->assertSessionHas('success');

        $this->seeInDatabase('payroll_items', [
            'id'                  => (int) $item['id'],
            'income_tax'          => '100.00',
            'net_salary'          => '31300.00',
            'tax_override_amount' => '100.00',
            'tax_override_by'     => $actorId,
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_item.tax_overridden',
            'target_type' => 'payroll_item',
            'target_id'   => (int) $item['id'],
            'user_id'     => $actorId,
            'reason'      => 'Reviewer-approved correction for a verified prior-period adjustment.',
        ]);

        $missingReason = $this->withSession(['auth_user_id' => $actorId])
            ->post('payroll/runs/' . $runId . '/items/' . (int) $item['id'] . '/tax-override', [
                'tax_amount'      => '50.00',
                'override_reason' => 'no',
            ]);

        $missingReason->assertSessionHas('errors');
        $this->assertArrayHasKey('override_reason', session('errors'));
        $this->seeInDatabase('payroll_items', [
            'id'         => (int) $item['id'],
            'income_tax' => '100.00',
        ]);
    }

    public function testPayrollWarnsWhenNoActiveTaxRuleSetCoversThePeriod(): void
    {
        $admin    = $this->user('admin');
        $employee = $this->createEmployee([
            'employee_code' => 'EMP-TAX-NONE',
            'joining_date'  => '2019-01-01',
        ]);
        $this->createStructure($employee);
        $periodId = $this->createPeriod('NOTAX-2020-01', '2020-01-01', '2020-01-31');
        $runId    = $this->createRun($periodId, (int) $admin['id']);

        $result = (new PayrollService())->calculateRun($runId, (int) $admin['id']);
        $this->assertTrue($result['ok']);

        $item = model(PayrollItemModel::class)->where('payroll_run_id', $runId)->first();
        $this->assertNotNull($item);
        $this->assertSame('0.00', $item['income_tax']);
        $this->assertNull($item['tax_snapshot_json']);

        $run = model(PayrollRunModel::class)->find($runId);
        $this->assertNotNull($run);
        $warnings = json_decode((string) $run['warnings_json'], true);
        $this->assertContains('tax_rule_set_missing', array_column($warnings, 'code'));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-TAX-' . random_int(1000, 9999),
            'first_name'        => 'Tax',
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
     * @param list<array{code: string, name: string, type: string, amount: string, taxable: int, order: int}> $components
     */
    private function createStructure(int $employeeId, string $basic = '30000.00', array $components = []): int
    {
        $admin = $this->user('admin');

        $structureId = (int) model(SalaryStructureModel::class)->insert([
            'employee_id'    => $employeeId,
            'effective_from' => '2019-01-01',
            'effective_to'   => null,
            'basic_salary'   => $basic,
            'status'         => SalaryStructureModel::STATUS_ACTIVE,
            'created_by'     => (int) $admin['id'],
        ], true);

        $this->assertGreaterThan(0, $structureId);

        foreach ($components as $component) {
            $componentModel = model(SalaryComponentModel::class);
            $existing = $componentModel->where('component_code', $component['code'])->first();
            $componentId = $existing === null
                ? (int) $componentModel->insert([
                    'component_code'   => $component['code'],
                    'component_name'   => $component['name'],
                    'component_type'   => $component['type'],
                    'calculation_type' => 'fixed',
                    'taxable'          => $component['taxable'],
                    'is_recurring'     => 1,
                    'is_active'        => 1,
                    'display_order'    => $component['order'],
                ], true)
                : (int) $existing['id'];

            model(SalaryStructureItemModel::class)->insert([
                'salary_structure_id' => $structureId,
                'salary_component_id' => $componentId,
                'amount'              => $component['amount'],
                'percentage'          => null,
                'calculation_base'    => null,
                'taxable_override'    => null,
            ]);
        }

        return $structureId;
    }

    private function createPeriod(string $code, string $start, string $end): int
    {
        $admin = $this->user('admin');

        return (int) model(PayrollPeriodModel::class)->insert([
            'period_code'            => $code,
            'period_start'           => $start,
            'period_end'             => $end,
            'attendance_cutoff_date' => $end,
            'status'                 => PayrollPeriodModel::STATUS_OPEN,
            'created_by'             => (int) $admin['id'],
        ], true);
    }

    private function createRun(int $periodId, int $actorId): int
    {
        return (int) model(PayrollRunModel::class)->insert([
            'payroll_period_id' => $periodId,
            'run_number'        => 1,
            'run_type'          => PayrollRunModel::TYPE_REGULAR,
            'status'            => PayrollRunModel::STATUS_DRAFT,
            'created_by'        => $actorId,
        ], true);
    }

    private function insertAttendance(int $employeeId, string $date, string $status): void
    {
        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employeeId,
            'attendance_date' => $date,
            'status'          => $status,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $this->user('admin')['id'],
        ]);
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
     * @return array<string, mixed>
     */
    private function userWithRole(string $role, string $username): array
    {
        $roleRow = db_connect()->table('roles')->where('name', $role)->get()->getRowArray();

        $this->assertNotNull($roleRow, 'Role ' . $role . ' was not found.');

        $userId = (int) model(UserModel::class)->insert([
            'employee_id'   => null,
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
