<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\LeaveRecordModel;
use App\Models\LeaveTypeModel;
use App\Models\UserModel;
use App\Services\Leave\LeaveService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class LeaveTest extends CIUnitTestCase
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

    public function testGuestIsRedirectedFromLeave(): void
    {
        $this->get('leave')->assertRedirectTo(site_url('login'));
        $this->get('leave/balances')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeRoleSeesOnlyOwnLeaveAndCannotApprove(): void
    {
        $employeeA = $this->createEmployee(['employee_code' => 'EMP-LV-A']);
        $employeeB = $this->createEmployee(['employee_code' => 'EMP-LV-B', 'first_name' => 'Other']);
        $hr        = $this->user('hr');
        $type      = $this->typeId('Casual Leave');

        $this->insertLeave($employeeA, $type, '2024-02-01', '2024-02-01', 'Own reason');
        $otherId = $this->insertLeave($employeeB, $type, '2024-02-02', '2024-02-02', 'Other reason');

        $employeeUser = $this->userWithRole('employee', 'leave_self', $employeeA);

        $result = $this->withSession(['auth_user_id' => (int) $employeeUser['id']])->get('leave');

        $result->assertOK();
        $result->assertSee('EMP-LV-A');
        $result->assertDontSee('EMP-LV-B');

        $this->withSession(['auth_user_id' => (int) $employeeUser['id']])
            ->post('leave/' . $otherId . '/approve')
            ->assertStatus(403);

        $this->seeInDatabase('leave_records', [
            'id'     => $otherId,
            'status' => LeaveRecordModel::STATUS_PENDING,
        ]);
    }

    public function testEmployeeRoleCanCreateOnlyOwnLeave(): void
    {
        $employeeA = $this->createEmployee(['employee_code' => 'EMP-LV-OWN']);
        $employeeB = $this->createEmployee(['employee_code' => 'EMP-LV-OTHER', 'first_name' => 'Other']);
        $type      = $this->typeId('Casual Leave');
        $employeeUser = $this->userWithRole('employee', 'leave_creator', $employeeA);

        $result = $this->withSession(['auth_user_id' => (int) $employeeUser['id']])
            ->post('leave/create', [
                'employee_id'   => $employeeB,
                'leave_type_id' => $type,
                'start_date'    => '2024-04-01',
                'end_date'      => '2024-04-02',
                'reason'        => 'Self request',
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('success');

        $this->seeInDatabase('leave_records', [
            'employee_id'    => $employeeA,
            'leave_type_id'  => $type,
            'start_date'     => '2024-04-01',
            'end_date'       => '2024-04-02',
            'days_requested' => '2.00',
            'status'         => LeaveRecordModel::STATUS_PENDING,
        ]);

        $this->dontSeeInDatabase('leave_records', [
            'employee_id' => $employeeB,
            'start_date'  => '2024-04-01',
        ]);
    }

    public function testPayrollOfficerCanViewLeaveButCannotCreateOrManageTypes(): void
    {
        $payroll = $this->user('payroll');

        $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('leave')->assertOK();
        $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('leave/balances')->assertOK();
        $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('leave/create')->assertStatus(403);
        $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('leave-types')->assertStatus(403);
        $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->post('leave/1/approve')
            ->assertStatus(403);
    }

    public function testHrCreatesPendingLeaveAndWritesAudit(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/create', [
                'employee_id'   => $employee,
                'leave_type_id' => $type,
                'start_date'    => '2024-02-10',
                'end_date'      => '2024-02-12',
                'reason'        => 'Family event',
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('success');

        $this->seeInDatabase('leave_records', [
            'employee_id'    => $employee,
            'leave_type_id'  => $type,
            'start_date'     => '2024-02-10',
            'end_date'       => '2024-02-12',
            'days_requested' => '3.00',
            'status'         => LeaveRecordModel::STATUS_PENDING,
            'created_by'     => (int) $hr['id'],
            'reason'         => 'Family event',
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'leave.created',
            'target_type' => 'leave',
            'user_id'     => (int) $hr['id'],
        ]);
    }

    public function testCreateRejectsEndBeforeStartAndInvalidDates(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/create', [
                'employee_id'   => $employee,
                'leave_type_id' => $type,
                'start_date'    => '2024-02-20',
                'end_date'      => '2024-02-19',
                'reason'        => '',
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('end_date', $errors);

        $this->dontSeeInDatabase('leave_records', ['employee_id' => $employee]);

        $second = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/create', [
                'employee_id'   => $employee,
                'leave_type_id' => $type,
                'start_date'    => '2024-02-31',
                'end_date'      => '2024-03-01',
            ]);

        $second->assertRedirect();
        $second->assertSessionHas('errors');
        $this->assertArrayHasKey('start_date', session('errors'));
    }

    public function testCreateRejectsOverlappingPendingOrApprovedLeave(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');

        $this->insertLeave($employee, $type, '2024-05-10', '2024-05-12', 'Existing');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/create', [
                'employee_id'   => $employee,
                'leave_type_id' => $type,
                'start_date'    => '2024-05-12',
                'end_date'      => '2024-05-13',
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));

        $this->seeInDatabase('leave_records', [
            'employee_id' => $employee,
            'start_date'  => '2024-05-10',
            'status'      => LeaveRecordModel::STATUS_PENDING,
        ]);

        $this->assertSame(1, model(LeaveRecordModel::class)
            ->where('employee_id', $employee)
            ->countAllResults());
    }

    public function testCreateRejectsInactiveEmployeeAndLeaveType(): void
    {
        $employee = $this->createEmployee(['employment_status' => EmployeeModel::STATUS_INACTIVE]);
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/create', [
                'employee_id'   => $employee,
                'leave_type_id' => $type,
                'start_date'    => '2024-06-01',
                'end_date'      => '2024-06-01',
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('errors');
        $this->assertArrayHasKey('employee_id', session('errors'));

        $inactiveType = (int) model(LeaveTypeModel::class)->insert([
            'name'                    => 'Inactive Test Type',
            'is_paid'                 => 1,
            'annual_entitlement_days' => '5.00',
            'is_active'               => 0,
        ], true);

        $active = $this->createEmployee();
        $second = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/create', [
                'employee_id'   => $active,
                'leave_type_id' => $inactiveType,
                'start_date'    => '2024-06-02',
                'end_date'      => '2024-06-02',
            ]);

        $second->assertRedirect();
        $second->assertSessionHas('errors');
        $this->assertArrayHasKey('leave_type_id', session('errors'));
    }

    public function testApprovalMarksLeaveAttendanceWithoutOverwritingHolidayAndWritesAudit(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');
        $leaveId  = $this->insertLeave($employee, $type, '2024-03-04', '2024-03-05');

        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employee,
            'attendance_date' => '2024-03-04',
            'status'          => AttendanceRecordModel::STATUS_ABSENT,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $hr['id'],
        ]);

        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employee,
            'attendance_date' => '2024-03-05',
            'status'          => AttendanceRecordModel::STATUS_WEEKLY_OFF,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $hr['id'],
        ]);

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/approve', ['review_notes' => 'Approved by HR']);

        $result->assertRedirect();
        $result->assertSessionHas('success');

        $this->seeInDatabase('leave_records', [
            'id'           => $leaveId,
            'status'       => LeaveRecordModel::STATUS_APPROVED,
            'reviewed_by'  => (int) $hr['id'],
            'review_notes' => 'Approved by HR',
        ]);

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-03-04',
            'status'          => AttendanceRecordModel::STATUS_LEAVE,
            'source'          => AttendanceRecordModel::SOURCE_LEAVE,
        ]);

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-03-05',
            'status'          => AttendanceRecordModel::STATUS_WEEKLY_OFF,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
        ]);

        $absent = model(AttendanceRecordModel::class)
            ->where('employee_id', $employee)
            ->where('attendance_date >=', '2024-03-04')
            ->where('attendance_date <=', '2024-03-05')
            ->where('status', AttendanceRecordModel::STATUS_ABSENT)
            ->countAllResults();

        $this->assertSame(0, $absent, 'Approved leave must not remain counted as absence.');

        $summary = (new LeaveService())->approvedSummaryForPeriod('2024-03-01', '2024-03-31', [$employee]);
        $this->assertSame(2.0, $summary['employees'][$employee]['paid_days']);
        $this->assertSame(0.0, $summary['employees'][$employee]['unpaid_days']);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'leave.approved',
            'target_type' => 'leave',
            'target_id'   => $leaveId,
            'user_id'     => (int) $hr['id'],
        ]);
    }

    public function testOnlyPendingLeaveCanBeApprovedOrRejected(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');
        $leaveId  = $this->insertLeave($employee, $type, '2024-07-01', '2024-07-01');

        $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/approve')
            ->assertRedirect();

        $second = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/approve');

        $second->assertRedirect();
        $second->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));

        $this->seeInDatabase('leave_records', [
            'id'     => $leaveId,
            'status' => LeaveRecordModel::STATUS_APPROVED,
        ]);

        $rejected = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/reject');

        $rejected->assertRedirect();
        $rejected->assertSessionHas('errors');

        $this->seeInDatabase('leave_records', [
            'id'     => $leaveId,
            'status' => LeaveRecordModel::STATUS_APPROVED,
        ]);
    }

    public function testRejectionSetsReviewFieldsAndDoesNotTouchAttendance(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');
        $leaveId  = $this->insertLeave($employee, $type, '2024-08-01', '2024-08-01');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/reject', ['review_notes' => 'Coverage unavailable']);

        $result->assertRedirect();
        $result->assertSessionHas('success');

        $this->seeInDatabase('leave_records', [
            'id'           => $leaveId,
            'status'       => LeaveRecordModel::STATUS_REJECTED,
            'reviewed_by'  => (int) $hr['id'],
            'review_notes' => 'Coverage unavailable',
        ]);

        $this->dontSeeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-08-01',
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'leave.rejected',
            'target_type' => 'leave',
            'target_id'   => $leaveId,
        ]);
    }

    public function testCancellingApprovedLeaveRemovesOnlyLinkedAttendance(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');
        $leaveId  = $this->insertLeave($employee, $type, '2024-09-02', '2024-09-03');

        $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/approve')
            ->assertRedirect();

        // A manually recorded leave row outside the request must survive.
        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employee,
            'attendance_date' => '2024-09-10',
            'status'          => AttendanceRecordModel::STATUS_LEAVE,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $hr['id'],
        ]);

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave/' . $leaveId . '/cancel');

        $result->assertRedirect();
        $result->assertSessionHas('success');

        $this->seeInDatabase('leave_records', [
            'id'     => $leaveId,
            'status' => LeaveRecordModel::STATUS_CANCELLED,
        ]);

        $this->dontSeeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-09-02',
        ]);
        $this->dontSeeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-09-03',
        ]);

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-09-10',
            'status'          => AttendanceRecordModel::STATUS_LEAVE,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'leave.cancelled',
            'target_type' => 'leave',
            'target_id'   => $leaveId,
        ]);
    }

    public function testEmployeeCannotCancelAnotherEmployeesLeave(): void
    {
        $employeeA = $this->createEmployee(['employee_code' => 'EMP-LV-CA']);
        $employeeB = $this->createEmployee(['employee_code' => 'EMP-LV-CB', 'first_name' => 'Other']);
        $hr        = $this->user('hr');
        $type      = $this->typeId('Casual Leave');
        $leaveId   = $this->insertLeave($employeeB, $type, '2024-10-01', '2024-10-01');

        $employeeUser = $this->userWithRole('employee', 'leave_cancel_other', $employeeA);

        $result = $this->withSession(['auth_user_id' => (int) $employeeUser['id']])
            ->post('leave/' . $leaveId . '/cancel');

        $result->assertRedirect();
        $result->assertSessionHas('errors');

        $this->seeInDatabase('leave_records', [
            'id'     => $leaveId,
            'status' => LeaveRecordModel::STATUS_PENDING,
        ]);
    }

    public function testBalancesAreDerivedFromApprovedLeaveOnly(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-LV-BAL']);
        $hr       = $this->user('hr');
        $type     = $this->typeId('Casual Leave');

        $this->insertLeave($employee, $type, '2024-01-10', '2024-01-11', 'Approved', LeaveRecordModel::STATUS_APPROVED);
        $this->insertLeave($employee, $type, '2024-01-15', '2024-01-16', 'Pending', LeaveRecordModel::STATUS_PENDING);
        $this->insertLeave($employee, $type, '2024-01-20', '2024-01-21', 'Rejected', LeaveRecordModel::STATUS_REJECTED);

        $data = (new LeaveService())->balances(2024, [
            'q'             => 'EMP-LV-BAL',
            'department_id' => null,
            'employee_id'   => null,
        ]);

        $this->assertCount(1, $data['rows']);
        $casual = null;

        foreach ($data['rows'][0]['types'] as $row) {
            if ($row['type']['name'] === 'Casual Leave') {
                $casual = $row;
                break;
            }
        }

        $this->assertNotNull($casual);
        $this->assertSame(10.0, $casual['entitlement']);
        $this->assertSame(2.0, $casual['used']);
        $this->assertSame(8.0, $casual['remaining']);

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->get('leave/balances?year=2024&q=EMP-LV-BAL');

        $result->assertOK();
        $result->assertSee('Casual Leave');
        $result->assertSee('8.00');
    }

    public function testUnpaidSummaryClipsToPeriodAndSeparatesPaidLeave(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-LV-SUM']);
        $paid     = $this->typeId('Casual Leave');
        $unpaid   = $this->typeId('Leave Without Pay (LWP)');

        $this->insertLeave($employee, $paid, '2024-02-05', '2024-02-07', 'Paid', LeaveRecordModel::STATUS_APPROVED);
        $this->insertLeave($employee, $unpaid, '2024-01-30', '2024-02-02', 'Unpaid overlap', LeaveRecordModel::STATUS_APPROVED);
        $this->insertLeave($employee, $unpaid, '2024-02-10', '2024-02-11', 'Rejected', LeaveRecordModel::STATUS_REJECTED);

        $summary = (new LeaveService())->approvedSummaryForPeriod('2024-02-01', '2024-02-29', [$employee]);

        $this->assertSame(3.0, $summary['employees'][$employee]['paid_days']);
        $this->assertSame(2.0, $summary['employees'][$employee]['unpaid_days']);
        $this->assertSame(5.0, $summary['employees'][$employee]['total_days']);
        $this->assertSame(3.0, $summary['totals']['paid_days']);
        $this->assertSame(2.0, $summary['totals']['unpaid_days']);
    }

    public function testLeaveTypeManagementAndDeactivationGuard(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        $create = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave-types', [
                'name'                    => 'Study Leave',
                'is_paid'                 => '0',
                'annual_entitlement_days' => '5.50',
            ]);

        $create->assertRedirect();
        $create->assertSessionHas('success');

        $this->seeInDatabase('leave_types', [
            'name'                    => 'Study Leave',
            'is_paid'                 => 0,
            'annual_entitlement_days' => '5.50',
            'is_active'               => 1,
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'leave_type.created',
            'target_type' => 'leave_type',
            'user_id'     => (int) $hr['id'],
        ]);

        $type = model(LeaveTypeModel::class)->where('name', 'Study Leave')->first();
        $this->assertNotNull($type);
        $typeId = (int) $type['id'];

        $duplicate = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave-types', [
                'name'                    => 'Study Leave',
                'is_paid'                 => '1',
                'annual_entitlement_days' => '',
            ]);

        $duplicate->assertRedirect();
        $duplicate->assertSessionHas('errors');
        $this->assertArrayHasKey('name', session('errors'));

        $this->insertLeave($employee, $typeId, '2024-11-01', '2024-11-02');

        $deactivate = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave-types/' . $typeId . '/deactivate');

        $deactivate->assertRedirect();
        $deactivate->assertSessionHas('errors');
        $this->assertArrayHasKey('_form', session('errors'));

        $this->seeInDatabase('leave_types', [
            'id'        => $typeId,
            'is_active' => 1,
        ]);

        $changePay = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('leave-types/' . $typeId . '/update', [
                'name'                    => 'Study Leave',
                'is_paid'                 => '1',
                'annual_entitlement_days' => '5.50',
            ]);

        $changePay->assertRedirect();
        $changePay->assertSessionHas('errors');
        $this->assertArrayHasKey('is_paid', session('errors'));
    }

    public function testUnlinkedEmployeeAccountSeesNoLeaveAndCannotCreate(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-LV-SECRET']);
        $type     = $this->typeId('Casual Leave');
        $this->insertLeave($employee, $type, '2024-12-01', '2024-12-01', 'Secret reason');

        $unlinked = $this->userWithRole('employee', 'leave_unlinked');
        $session  = ['auth_user_id' => (int) $unlinked['id']];

        $list = $this->withSession($session)->get('leave');
        $list->assertOK();
        $list->assertDontSee('EMP-LV-SECRET');
        $list->assertDontSee('Secret reason');

        $create = $this->withSession($session)->get('leave/create');
        $create->assertRedirectTo(site_url('leave'));
        $create->assertSessionHas('error');

        $this->withSession($session)
            ->post('leave/create', [
                'employee_id'   => $employee,
                'leave_type_id' => $type,
                'start_date'    => '2024-12-05',
                'end_date'      => '2024-12-05',
            ])
            ->assertRedirectTo(site_url('leave'));

        $this->assertSame(1, model(LeaveRecordModel::class)
            ->where('employee_id', $employee)
            ->countAllResults());
    }

    public function testEmployeeDetailLeaveTabLinksToFilteredLeave(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->get('employees/' . $employee);

        $result->assertOK();
        $result->assertSee('leave?employee_id=' . $employee);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-LV-' . random_int(1000, 9999),
            'first_name'        => 'Leave',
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

    private function insertLeave(
        int $employeeId,
        int $typeId,
        string $start,
        string $end,
        string $reason = '',
        string $status = LeaveRecordModel::STATUS_PENDING,
    ): int {
        $hr   = $this->user('hr');
        $days = LeaveService::calendarDays($start, $end);

        return (int) model(LeaveRecordModel::class)->insert([
            'employee_id'    => $employeeId,
            'leave_type_id'  => $typeId,
            'start_date'     => $start,
            'end_date'       => $end,
            'days_requested' => number_format($days, 2, '.', ''),
            'status'         => $status,
            'reason'         => $reason === '' ? null : $reason,
            'created_by'     => (int) $hr['id'],
            'reviewed_by'    => $status === LeaveRecordModel::STATUS_PENDING ? null : (int) $hr['id'],
            'reviewed_at'    => $status === LeaveRecordModel::STATUS_PENDING ? null : date('Y-m-d H:i:s'),
        ], true);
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
    private function userWithRole(string $role, string $username, ?int $employeeId = null): array
    {
        $roleRow = db_connect()->table('roles')->where('name', $role)->get()->getRowArray();

        $this->assertNotNull($roleRow, 'Role ' . $role . ' was not found.');

        $userId = (int) model(UserModel::class)->insert([
            'employee_id'   => $employeeId,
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
