<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\LeaveRecordModel;
use App\Models\LeaveTypeModel;
use App\Models\PayrollItemLineModel;
use App\Models\PayrollItemModel;
use App\Models\PayrollPeriodModel;
use App\Models\PayrollRunModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use App\Models\UserModel;
use App\Services\Leave\LeaveService;
use App\Services\Payroll\PayrollService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class PayrollTest extends CIUnitTestCase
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

    public function testGuestIsRedirectedFromPayroll(): void
    {
        $this->get('payroll/periods')->assertRedirectTo(site_url('login'));
        $this->get('payroll/runs')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeRoleCannotAccessPayroll(): void
    {
        $employeeUser = $this->userWithRole('employee', 'payroll_employee');
        $session      = ['auth_user_id' => (int) $employeeUser['id']];

        $this->withSession($session)->get('payroll/periods')->assertStatus(403);
        $this->withSession($session)->get('payroll/runs')->assertStatus(403);
        $this->withSession($session)->post('payroll/periods')->assertStatus(403);
    }

    public function testHrCanPrepareAndReviewButCannotFinalizePayroll(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-PAY-HR']);
        $this->createStructure($employee);
        $hr = $this->user('hr');

        $periodPost = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('payroll/periods', [
                'period_code'            => 'HR-2024-04',
                'period_start'           => '2024-04-01',
                'period_end'             => '2024-04-30',
                'attendance_cutoff_date' => '2024-04-30',
            ]);

        $periodPost->assertRedirect();
        $periodPost->assertSessionHas('success');

        $period = model(PayrollPeriodModel::class)->where('period_code', 'HR-2024-04')->first();
        $this->assertNotNull($period);
        $periodId = (int) $period['id'];

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_period.created',
            'target_type' => 'payroll_period',
            'user_id'     => (int) $hr['id'],
        ]);

        $runPost = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('payroll/runs/create', ['payroll_period_id' => $periodId]);

        $runPost->assertRedirect();
        $runPost->assertSessionHas('success');

        $run = model(PayrollRunModel::class)->where('payroll_period_id', $periodId)->first();
        $this->assertNotNull($run);
        $runId = (int) $run['id'];
        $this->assertSame(PayrollRunModel::STATUS_DRAFT, $run['status']);

        $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('payroll/runs/' . $runId . '/calculate')
            ->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_CALCULATED,
        ]);

        $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('payroll/runs/' . $runId . '/mark-reviewed')
            ->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_REVIEWED,
        ]);

        $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('payroll/runs/' . $runId . '/finalize', ['confirm' => '1'])
            ->assertStatus(403);

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_REVIEWED,
        ]);
    }

    public function testFullWorkflowCalculatesLocksSnapshotPublishesAndReverses(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-PAY-FULL']);
        $structureId = $this->createStructure($employee, '30000.00', [
            ['code' => 'HRA', 'name' => 'House Rent Allowance', 'type' => 'earning', 'amount' => '3000.00', 'taxable' => 1, 'order' => 10],
            ['code' => 'PF', 'name' => 'Provident Fund', 'type' => 'deduction', 'amount' => '500.00', 'taxable' => 0, 'order' => 20],
        ]);

        $this->insertAttendance($employee, '2024-04-10', AttendanceRecordModel::STATUS_ABSENT);
        $admin = $this->user('admin');

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/periods', [
                'period_code'            => 'FULL-2024-04',
                'period_start'           => '2024-04-01',
                'period_end'             => '2024-04-30',
                'attendance_cutoff_date' => '2024-04-30',
            ])
            ->assertSessionHas('success');

        $periodId = (int) model(PayrollPeriodModel::class)
            ->where('period_code', 'FULL-2024-04')
            ->first()['id'];

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/create', ['payroll_period_id' => $periodId])
            ->assertSessionHas('success');

        $runId = (int) model(PayrollRunModel::class)
            ->where('payroll_period_id', $periodId)
            ->first()['id'];

        $calculate = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/calculate');

        $calculate->assertRedirectTo(site_url('payroll/runs/' . $runId));
        $calculate->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_CALCULATED,
        ]);

        $item = model(PayrollItemModel::class)->where('payroll_run_id', $runId)->first();
        $this->assertNotNull($item);
        $itemId = (int) $item['id'];

        // Basic 30000 + HRA 3000 = gross 33000. PF 500 + one absent day at the
        // 1100 daily rate = 1600 deductions, leaving 31400 net.
        $this->assertSame('33000.00', $item['gross_earnings']);
        $this->assertSame('1600.00', $item['total_deductions']);
        $this->assertSame('0.00', $item['income_tax']);
        $this->assertSame('31400.00', $item['net_salary']);
        $this->assertSame('1.00', $item['unpaid_days']);
        $this->assertSame('EMP-PAY-FULL', $item['employee_code_snapshot']);

        $lines = model(PayrollItemLineModel::class)->forItem($itemId);
        $this->assertCount(4, $lines);

        $amounts = [];
        foreach ($lines as $line) {
            $amounts[(string) $line['component_code_snapshot']] = (string) $line['amount'];
        }

        $this->assertSame('30000.00', $amounts['BASIC']);
        $this->assertSame('3000.00', $amounts['HRA']);
        $this->assertSame('500.00', $amounts['PF']);
        $this->assertSame('1100.00', $amounts['UNPAID_ABSENCE']);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_run.calculated',
            'target_type' => 'payroll_run',
            'target_id'   => $runId,
            'user_id'     => (int) $admin['id'],
        ]);

        $show = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->get('payroll/runs/' . $runId);

        $show->assertOK();
        $show->assertSee('EMP-PAY-FULL');
        $show->assertSee('31,400.00');
        $show->assertSee('Mark reviewed');

        $runList = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->get('payroll/runs');
        $runList->assertOK();
        $runList->assertSee('FULL-2024-04');

        $periodList = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->get('payroll/periods');
        $periodList->assertOK();
        $periodList->assertSee('FULL-2024-04');

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/mark-reviewed')
            ->assertSessionHas('success');

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_run.reviewed',
            'target_type' => 'payroll_run',
            'target_id'   => $runId,
        ]);

        $unconfirmed = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/finalize');

        $unconfirmed->assertRedirect();
        $unconfirmed->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_REVIEWED,
        ]);

        $finalize = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/finalize', ['confirm' => '1']);

        $finalize->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_FINALIZED,
            'finalized_by' => (int) $admin['id'],
        ]);
        $this->seeInDatabase('payroll_periods', [
            'id'     => $periodId,
            'status' => PayrollPeriodModel::STATUS_CLOSED,
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_run.finalized',
            'target_type' => 'payroll_run',
            'target_id'   => $runId,
            'user_id'     => (int) $admin['id'],
        ]);

        // Later edits to live records must not change the locked snapshot.
        model(EmployeeModel::class)->update($employee, [
            'first_name' => 'Renamed',
            'last_name'  => 'Employee',
        ]);
        model(SalaryStructureModel::class)->update($structureId, ['basic_salary' => '99000.00']);

        $lockedItem = model(PayrollItemModel::class)->find($itemId);
        $this->assertNotNull($lockedItem);
        $this->assertSame('EMP-PAY-FULL', $lockedItem['employee_code_snapshot']);
        $this->assertSame('30000.00', $lockedItem['basic_salary_snapshot']);
        $this->assertSame('31400.00', $lockedItem['net_salary']);

        $recalculate = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/calculate');

        $recalculate->assertSessionHas('errors');
        $this->assertSame('33000.00', model(PayrollItemModel::class)->find($itemId)['gross_earnings']);

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/publish')
            ->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_PUBLISHED,
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_run.published',
            'target_type' => 'payroll_run',
            'target_id'   => $runId,
        ]);

        $missingReason = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/reverse', ['reversal_reason' => 'no']);

        $missingReason->assertSessionHas('errors');
        $this->assertArrayHasKey('reversal_reason', session('errors'));

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_PUBLISHED,
        ]);

        $reason = 'Bank file was rejected and the April run must be corrected.';
        $reverse = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/reverse', ['reversal_reason' => $reason]);

        $reverse->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'              => $runId,
            'status'          => PayrollRunModel::STATUS_REVERSED,
            'reversed_by'     => (int) $admin['id'],
            'reversal_reason' => $reason,
        ]);
        $this->seeInDatabase('payroll_periods', [
            'id'     => $periodId,
            'status' => PayrollPeriodModel::STATUS_OPEN,
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_run.reversed',
            'target_type' => 'payroll_run',
            'target_id'   => $runId,
            'reason'      => $reason,
        ]);

        // The snapshot survives reversal for audit purposes.
        $this->assertSame('31400.00', model(PayrollItemModel::class)->find($itemId)['net_salary']);
    }

    public function testDuplicateRunAndPeriodValidation(): void
    {
        $admin = $this->user('admin');
        $session = ['auth_user_id' => (int) $admin['id']];

        $this->withSession($session)->post('payroll/periods', [
            'period_code'            => 'VALID-2024-07',
            'period_start'           => '2024-07-01',
            'period_end'             => '2024-07-31',
            'attendance_cutoff_date' => '2024-07-31',
        ])->assertSessionHas('success');

        $periodId = (int) model(PayrollPeriodModel::class)
            ->where('period_code', 'VALID-2024-07')
            ->first()['id'];

        $duplicate = $this->withSession($session)->post('payroll/periods', [
            'period_code'            => 'VALID-2024-07',
            'period_start'           => '2024-08-01',
            'period_end'             => '2024-08-31',
            'attendance_cutoff_date' => '2024-08-31',
        ]);
        $duplicate->assertSessionHas('errors');
        $this->assertArrayHasKey('period_code', session('errors'));

        $overlap = $this->withSession($session)->post('payroll/periods', [
            'period_code'            => 'OVERLAP-2024-07',
            'period_start'           => '2024-07-15',
            'period_end'             => '2024-08-15',
            'attendance_cutoff_date' => '2024-08-15',
        ]);
        $overlap->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));

        $backwards = $this->withSession($session)->post('payroll/periods', [
            'period_code'  => 'BAD-RANGE',
            'period_start' => '2024-09-20',
            'period_end'   => '2024-09-01',
        ]);
        $backwards->assertSessionHas('errors');
        $this->assertArrayHasKey('period_end', session('errors'));

        $cutoff = $this->withSession($session)->post('payroll/periods', [
            'period_code'            => 'BAD-CUTOFF',
            'period_start'           => '2024-10-01',
            'period_end'             => '2024-10-31',
            'attendance_cutoff_date' => '2024-11-05',
        ]);
        $cutoff->assertSessionHas('errors');
        $this->assertArrayHasKey('attendance_cutoff_date', session('errors'));

        $this->withSession($session)
            ->post('payroll/runs/create', ['payroll_period_id' => $periodId])
            ->assertSessionHas('success');

        $secondRun = $this->withSession($session)
            ->post('payroll/runs/create', ['payroll_period_id' => $periodId]);

        $secondRun->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));
        $this->assertSame(1, model(PayrollRunModel::class)
            ->where('payroll_period_id', $periodId)
            ->countAllResults());
    }

    public function testMissingSalaryStructureIsExcludedWithRunWarning(): void
    {
        $included = $this->createEmployee(['employee_code' => 'EMP-PAY-IN']);
        $missing  = $this->createEmployee(['employee_code' => 'EMP-PAY-OUT', 'first_name' => 'NoStructure']);
        $this->createStructure($included);
        $admin = $this->user('admin');

        $periodId = $this->createPeriod('WARN-2024-04', '2024-04-01', '2024-04-30');
        $runId    = $this->createRun($periodId, (int) $admin['id']);

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/calculate')
            ->assertSessionHas('success');

        $items = model(PayrollItemModel::class)->forRun($runId);
        $this->assertCount(1, $items);
        $this->assertSame('EMP-PAY-IN', $items[0]['employee_code_snapshot']);

        $run = model(PayrollRunModel::class)->find($runId);
        $this->assertNotNull($run);
        $warnings = json_decode((string) $run['warnings_json'], true);

        $codes = array_column($warnings, 'code');
        $this->assertContains('missing_salary_structure', $codes);
        $this->assertContains('missing_attendance', $codes);

        $show = $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->get('payroll/runs/' . $runId);

        $show->assertOK();
        $show->assertSee('EMP-PAY-OUT');
        $show->assertSee('no effective salary structure');
    }

    public function testUnpaidApprovedLeaveIsDeductedInPayroll(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-PAY-LWP']);
        $this->createStructure($employee, '30000.00');
        $admin = $this->user('admin');
        $type  = $this->typeId('Leave Without Pay (LWP)');

        $leaveId = (int) model(LeaveRecordModel::class)->insert([
            'employee_id'    => $employee,
            'leave_type_id'  => $type,
            'start_date'     => '2024-06-10',
            'end_date'       => '2024-06-11',
            'days_requested' => '2.00',
            'status'         => LeaveRecordModel::STATUS_APPROVED,
            'reason'         => 'Approved unpaid leave',
            'created_by'     => (int) $admin['id'],
            'reviewed_by'    => (int) $admin['id'],
            'reviewed_at'    => date('Y-m-d H:i:s'),
        ], true);

        $this->assertGreaterThan(0, $leaveId);

        foreach (['2024-06-10', '2024-06-11'] as $date) {
            $this->insertAttendance($employee, $date, AttendanceRecordModel::STATUS_LEAVE);
        }

        $periodId = $this->createPeriod('LWP-2024-06', '2024-06-01', '2024-06-30');
        $runId    = $this->createRun($periodId, (int) $admin['id']);

        $this->withSession(['auth_user_id' => (int) $admin['id']])
            ->post('payroll/runs/' . $runId . '/calculate')
            ->assertSessionHas('success');

        $item = model(PayrollItemModel::class)->where('payroll_run_id', $runId)->first();
        $this->assertNotNull($item);
        $this->assertSame('2.00', $item['attendance_days']);
        $this->assertSame('2.00', $item['unpaid_days']);
        $this->assertSame('30000.00', $item['gross_earnings']);
        $this->assertSame('2000.00', $item['total_deductions']);
        $this->assertSame('0.00', $item['income_tax']);
        $this->assertSame('28000.00', $item['net_salary']);

        $dailyMap = (new LeaveService())->approvedDailyMapForPeriod('2024-06-01', '2024-06-30', [$employee]);
        $this->assertFalse($dailyMap[$employee]['2024-06-10']['is_paid']);
        $this->assertArrayNotHasKey('2024-06-12', $dailyMap[$employee]);
    }

    public function testPayrollOfficerCanFinalizeButCannotReverse(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-PAY-OFF']);
        $this->createStructure($employee);
        $payroll  = $this->user('payroll');
        $periodId = $this->createPeriod('OFF-2024-04', '2024-04-01', '2024-04-30');
        $runId    = $this->createRun($periodId, (int) $payroll['id']);

        $service = new PayrollService();
        $this->assertTrue($service->calculateRun($runId, (int) $payroll['id'])['ok']);
        $this->assertTrue($service->markReviewed($runId, (int) $payroll['id'])['ok']);

        $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->post('payroll/runs/' . $runId . '/finalize', ['confirm' => '1'])
            ->assertSessionHas('success');

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_FINALIZED,
        ]);

        $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->post('payroll/runs/' . $runId . '/reverse', ['reversal_reason' => 'Trying to reverse payroll'])
            ->assertStatus(403);

        $this->seeInDatabase('payroll_runs', [
            'id'     => $runId,
            'status' => PayrollRunModel::STATUS_FINALIZED,
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-PAY-' . random_int(1000, 9999),
            'first_name'        => 'Payroll',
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
            'employee_id'   => $employeeId,
            'effective_from' => '2024-01-01',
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

    private function typeId(string $name): int
    {
        $type = model(LeaveTypeModel::class)->where('name', $name)->first();

        $this->assertNotNull($type, 'Leave type ' . $name . ' was not seeded.');

        return (int) $type['id'];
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
