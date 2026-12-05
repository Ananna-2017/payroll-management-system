<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EmployeeModel;
use App\Models\PayrollItemModel;
use App\Models\PayrollPeriodModel;
use App\Models\PayrollRunModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use App\Models\UserModel;
use App\Services\Payroll\PayrollService;
use App\Services\Payslip\PayslipService;
use App\Services\Reports\ReportService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class PayslipReportTest extends CIUnitTestCase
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

    public function testGuestsAreRedirectedFromPayslipsAndReports(): void
    {
        $this->get('payslips')->assertRedirectTo(site_url('login'));
        $this->get('reports')->assertRedirectTo(site_url('login'));
        $this->get('reports/export/csv?report=payroll-summary')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeCanOpenPayslipsButCannotOpenReports(): void
    {
        $employee = $this->userWithRole('employee', 'payslip_employee');
        $session  = ['auth_user_id' => (int) $employee['id']];

        $this->withSession($session)->get('payslips')->assertStatus(200);
        $this->withSession($session)->get('reports')->assertStatus(403);
        $this->withSession($session)
            ->get('reports/export/csv?report=payroll-summary')
            ->assertStatus(403);
    }

    public function testAdminCanViewAFinalizedPayslipAndFindItInTheList(): void
    {
        [$itemA, $itemB] = $this->finalizedFixture();
        $admin           = $this->user('admin');
        $session         = ['auth_user_id' => (int) $admin['id']];

        $show = $this->withSession($session)->get('payroll/items/' . $itemA['id'] . '/payslip');
        $show->assertOK();
        $show->assertSee('EMP-REPORT-A');
        $show->assertSee('29,500.00');

        $list = $this->withSession($session)->get('payslips');
        $list->assertOK();
        $list->assertSee('EMP-REPORT-A');
        $list->assertSee('EMP-REPORT-B');
    }

    public function testCalculatedRunPayslipIsNotAccessible(): void
    {
        $draftItemId = $this->calculatedOnlyItem();
        $admin       = $this->user('admin');

        $session = ['auth_user_id' => (int) $admin['id']];

        $this->assertNotFound(fn () => $this->withSession($session)
            ->get('payroll/items/' . $draftItemId . '/payslip'));
    }

    public function testEmployeeCanAccessOnlyTheirOwnPayslipAndDownloadThePdf(): void
    {
        [$itemA, $itemB, $employeeA] = $this->finalizedFixture();
        $worker = $this->userWithRole('employee', 'payslip_self', $employeeA);
        $session = ['auth_user_id' => (int) $worker['id']];

        $own = $this->withSession($session)
            ->get('payroll/items/' . $itemA['id'] . '/payslip');
        $own->assertOK();
        $own->assertSee('EMP-REPORT-A');

        // The list is scoped to the linked employee record.
        $list = $this->withSession($session)->get('payslips');
        $list->assertOK();
        $list->assertSee('EMP-REPORT-A');
        $list->assertDontSee('EMP-REPORT-B');

        $download = $this->withSession($session)
            ->get('payroll/items/' . $itemA['id'] . '/payslip/download');

        $download->assertStatus(200);
        $this->assertStringContainsString(
            'application/pdf',
            $download->response()->getHeaderLine('Content-Type'),
        );
        $this->assertStringStartsWith('%PDF', (string) $download->response()->getBody());

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payslip.downloaded',
            'target_type' => 'payroll_item',
            'target_id'   => (int) $itemA['id'],
            'user_id'     => (int) $worker['id'],
        ]);

        // A different item id must not reveal another employee's payslip.
        $this->assertNotFound(fn () => $this->withSession($session)
            ->get('payroll/items/' . $itemB['id'] . '/payslip'));

        $this->assertNotFound(fn () => $this->withSession($session)
            ->get('payroll/items/' . $itemB['id'] . '/payslip/download'));
    }

    public function testEmployeeWithoutALinkedRecordCannotAccessAnyPayslip(): void
    {
        [$itemA] = $this->finalizedFixture();
        $unlinked = $this->userWithRole('employee', 'payslip_unlinked');

        $session = ['auth_user_id' => (int) $unlinked['id']];

        $this->assertNotFound(fn () => $this->withSession($session)
            ->get('payroll/items/' . $itemA['id'] . '/payslip'));
    }

    public function testPayslipServiceReconcilesSnapshotAmounts(): void
    {
        [$itemA] = $this->finalizedFixture();

        $loaded = (new PayslipService())->find((int) $itemA['id']);

        $this->assertNotNull($loaded);
        $this->assertTrue($loaded['reconciles']);
        $this->assertSame('29500.00', $loaded['net_salary']);
        $this->assertSame(PayrollRunModel::STATUS_FINALIZED, $loaded['run_status']);
        $this->assertNotEmpty($loaded['lines']);
    }

    public function testReportsReconcileToSnapshotTotalsAndCsvExportIsSafeAndAudited(): void
    {
        [$runId, $itemA] = $this->finalizedRunFixture();

        $totals  = model(PayrollRunModel::class)->totals($runId);
        $reports = new ReportService();

        $register = $reports->build(ReportService::SALARY_REGISTER, ['run_id' => $runId]);
        $this->assertTrue($register['ok']);
        $this->assertTrue($register['reconciles']);
        $this->assertCount(2, $register['rows']);
        $this->assertSame($totals['net_total'], $register['summary'][3]['value']);

        foreach ([
            ReportService::PAYROLL_SUMMARY,
            ReportService::DEPARTMENT_COST,
            ReportService::EARNINGS_DEDUCTIONS,
            ReportService::TAX_SUMMARY,
            ReportService::PAYMENT_STATUS,
        ] as $key) {
            $report = $reports->build($key, ['run_id' => $runId]);
            $this->assertTrue($report['ok'], $key . ' should build');
            $this->assertTrue($report['reconciles'], $key . ' should reconcile to the run snapshot');
        }

        $admin   = $this->user('admin');
        $session = ['auth_user_id' => (int) $admin['id']];

        $page = $this->withSession($session)->get('reports/salary-register?run_id=' . $runId);
        $page->assertOK();
        $page->assertSee('Reconciled');
        $page->assertSee('EMP-REPORT-A');

        $export = $this->withSession($session)
            ->get('reports/export/csv?report=salary-register&run_id=' . $runId);

        $export->assertStatus(200);
        $this->assertStringContainsString(
            'text/csv',
            $export->response()->getHeaderLine('Content-Type'),
        );

        $body = (string) $export->response()->getBody();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);

        // The employee name starts with "=" and contains a comma. It must be
        // neutralised so spreadsheet software does not execute it.
        $this->assertStringContainsString("\"'=SUM(1,1)", $body);
        $this->assertStringNotContainsString(',=SUM(1,1)', $body);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'report.exported',
            'target_type' => 'report',
            'user_id'     => (int) $admin['id'],
        ]);

        // Filtered reports do not claim to reconcile against whole-run totals.
        $filtered = $reports->build(ReportService::SALARY_REGISTER, [
            'run_id'      => $runId,
            'employee_id' => (int) $itemA['employee_id'],
        ]);
        $this->assertTrue($filtered['ok']);
        $this->assertNull($filtered['reconciles']);
        $this->assertCount(1, $filtered['rows']);
        $this->assertSame('EMP-REPORT-A', $filtered['rows'][0]['employee_code_snapshot']);

        $this->assertNotFound(fn () => $this->withSession($session)->get('reports/not-a-report'));
    }

    public function testPaymentStatusCanBeRecordedOnFinalizedPayrollAndAppearsInReports(): void
    {
        [$runId, $itemA] = $this->finalizedRunFixture();
        $admin           = $this->user('admin');
        $session         = ['auth_user_id' => (int) $admin['id']];

        $this->withSession($session)
            ->post('payroll/runs/' . $runId . '/items/' . $itemA['id'] . '/payment-status', [
                'payment_status' => PayrollItemModel::PAYMENT_PAID,
                'payment_date'   => '2024-04-30',
            ])
            ->assertSessionHas('success');

        $this->seeInDatabase('payroll_items', [
            'id'             => (int) $itemA['id'],
            'payment_status' => PayrollItemModel::PAYMENT_PAID,
            'payment_date'   => '2024-04-30',
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'payroll_item.payment_updated',
            'target_type' => 'payroll_item',
            'target_id'   => (int) $itemA['id'],
        ]);

        $report = (new ReportService())->build(ReportService::PAYMENT_STATUS, ['run_id' => $runId]);
        $this->assertTrue($report['ok']);
        $this->assertSame('1', (string) $report['summary'][0]['value']);
        $this->assertSame('1', (string) $report['summary'][1]['value']);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: int}
     */
    private function finalizedFixture(): array
    {
        $admin = $this->user('admin');

        $employeeA = $this->createEmployee([
            'employee_code' => 'EMP-REPORT-A',
            'first_name'    => '=SUM(1,1)',
            'last_name'     => 'Injected',
        ]);
        $employeeB = $this->createEmployee([
            'employee_code' => 'EMP-REPORT-B',
            'first_name'    => 'Normal',
            'last_name'     => 'Employee',
        ]);

        $this->createStructure($employeeA);
        $this->createStructure($employeeB);

        $periodId = $this->createPeriod('REPORT-2024-04', '2024-04-01', '2024-04-30');
        $runId    = $this->createRun($periodId, (int) $admin['id']);

        $service = new PayrollService();
        $this->assertTrue($service->calculateRun($runId, (int) $admin['id'])['ok']);
        $this->assertTrue($service->markReviewed($runId, (int) $admin['id'])['ok']);
        $this->assertTrue($service->finalizeRun($runId, true, (int) $admin['id'])['ok']);

        $items = model(PayrollItemModel::class)
            ->where('payroll_run_id', $runId)
            ->orderBy('employee_code_snapshot', 'ASC')
            ->findAll();

        $this->assertCount(2, $items);

        return [$items[0], $items[1], $employeeA];
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function finalizedRunFixture(): array
    {
        [$itemA] = $this->finalizedFixture();

        return [(int) $itemA['payroll_run_id'], $itemA];
    }

    private function calculatedOnlyItem(): int
    {
        $admin    = $this->user('admin');
        $employee = $this->createEmployee(['employee_code' => 'EMP-REPORT-DRAFT']);
        $this->createStructure($employee);

        $periodId = $this->createPeriod('REPORT-DRAFT-2024-05', '2024-05-01', '2024-05-31');
        $runId    = $this->createRun($periodId, (int) $admin['id']);

        $this->assertTrue((new PayrollService())->calculateRun($runId, (int) $admin['id'])['ok']);

        $item = model(PayrollItemModel::class)->where('payroll_run_id', $runId)->first();
        $this->assertNotNull($item);

        return (int) $item['id'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-REPORT-' . random_int(1000, 9999),
            'first_name'        => 'Report',
            'last_name'         => 'Employee',
            'email'             => null,
            'phone'             => null,
            'address'           => null,
            'department_id'     => null,
            'designation_id'    => null,
            'joining_date'      => '2019-01-01',
            'employment_status' => EmployeeModel::STATUS_ACTIVE,
            'exit_date'         => null,
        ], $overrides), true);
    }

    private function createStructure(int $employeeId, string $basic = '30000.00'): int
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

        $component = model(SalaryComponentModel::class)->where('component_code', 'PF-REPORT')->first();
        $componentId = $component === null
            ? (int) model(SalaryComponentModel::class)->insert([
                'component_code'   => 'PF-REPORT',
                'component_name'   => 'Provident Fund',
                'component_type'   => 'deduction',
                'calculation_type' => 'fixed',
                'taxable'          => 0,
                'is_recurring'     => 1,
                'is_active'        => 1,
                'display_order'    => 20,
            ], true)
            : (int) $component['id'];

        model(SalaryStructureItemModel::class)->insert([
            'salary_structure_id' => $structureId,
            'salary_component_id' => $componentId,
            'amount'              => '500.00',
            'percentage'          => null,
            'calculation_base'    => null,
            'taxable_override'    => null,
        ]);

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

    private function assertNotFound(callable $call): void
    {
        try {
            $call();
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a not-found response.');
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
    private function userWithRole(string $role, string $username, ?int $employeeId = null): array
    {
        $roleRow = db_connect()->table('roles')->where('name', $role)->get()->getRowArray();

        $this->assertNotNull($roleRow, 'Role ' . $role . ' was not found.');

        $userId = (int) model(UserModel::class)->insert([
            'employee_id'   => $employeeId,
            'username'      => $username,
            'email'         => $username . '@example.com',
            'full_name'     => 'Test ' . ucfirst($role),
            'password_hash' => password_hash('Limited@123456', PASSWORD_DEFAULT),
            'is_active'     => 1,
        ], true);

        db_connect()->table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => (int) $roleRow['id'],
        ]);

        return model(UserModel::class)->find($userId);
    }
}
