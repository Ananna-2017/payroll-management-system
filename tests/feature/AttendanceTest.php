<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class AttendanceTest extends CIUnitTestCase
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

    public function testGuestIsRedirectedFromAttendance(): void
    {
        $this->get('attendance')->assertRedirectTo(site_url('login'));
    }

    public function testEmployeeRoleCannotViewAttendance(): void
    {
        $employee = $this->userWithRole('employee', 'attendance_employee');

        $result = $this->withSession(['auth_user_id' => (int) $employee['id']])->get('attendance');

        $result->assertStatus(403);
        $result->assertSee('Access restricted');
    }

    public function testPayrollOfficerCanViewButCannotUpdateOrImport(): void
    {
        $payroll = $this->user('payroll');
        $this->createEmployee();

        $list = $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('attendance');
        $list->assertOK();
        $list->assertSee('Attendance');

        $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->get('attendance/import')
            ->assertStatus(403);

        $this->withSession(['auth_user_id' => (int) $payroll['id']])
            ->post('attendance/save', [
                'attendance_date' => '2024-01-02',
                'entries'         => [],
            ])
            ->assertStatus(403);
    }

    public function testHrManagerCanSaveAttendanceAndExistingRecordIsUpdated(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        $first = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('attendance/save', [
                'attendance_date' => '2024-01-02',
                'entries'         => [
                    $employee => [
                        'status'       => 'present',
                        'minutes_late' => '',
                        'remarks'      => 'On time',
                    ],
                ],
            ]);

        $first->assertRedirect();
        $first->assertSessionHas('success');

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'remarks'         => 'On time',
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code' => 'attendance.saved',
            'target_type' => 'attendance',
            'user_id'    => (int) $hr['id'],
        ]);

        $second = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('attendance/save', [
                'attendance_date' => '2024-01-02',
                'entries'         => [
                    $employee => [
                        'status'       => 'late',
                        'minutes_late' => '15',
                        'remarks'      => 'Traffic delay',
                    ],
                ],
            ]);

        $second->assertRedirect();
        $second->assertSessionHas('success');

        $this->assertSame(1, model(AttendanceRecordModel::class)
            ->where('employee_id', $employee)
            ->where('attendance_date', '2024-01-02')
            ->countAllResults());

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
            'status'          => AttendanceRecordModel::STATUS_LATE,
            'minutes_late'    => 15,
            'remarks'         => 'Traffic delay',
        ]);
    }

    public function testEmptyStatusDoesNotClearAnExistingRecord(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $hr['id'],
        ]);

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('attendance/save', [
                'attendance_date' => '2024-01-02',
                'entries'         => [
                    $employee => [
                        'status'       => '',
                        'minutes_late' => '',
                        'remarks'      => '',
                    ],
                ],
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('errors');

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
        ]);
    }

    public function testSaveRejectsInvalidStatusAndMinutes(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('attendance/save', [
                'attendance_date' => '2024-01-02',
                'entries'         => [
                    $employee => [
                        'status'       => 'unknown',
                        'minutes_late' => '2000',
                    ],
                ],
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('entries.' . $employee . '.status', $errors);
        $this->assertArrayHasKey('entries.' . $employee . '.minutes_late', $errors);

        $this->dontSeeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
        ]);
    }

    public function testSaveRejectsAnInvalidAttendanceDate(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->post('attendance/save', [
                'attendance_date' => '2024-02-31',
                'entries'         => [
                    $employee => [
                        'status'       => 'present',
                        'minutes_late' => '',
                        'remarks'      => '',
                    ],
                ],
            ]);

        $result->assertRedirect();
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('attendance_date', $errors);

        $this->dontSeeInDatabase('attendance_records', [
            'employee_id' => $employee,
        ]);
    }

    public function testMonthViewShowsMissingAttendance(): void
    {
        $employee = $this->createEmployee(['first_name' => 'Missing']);
        $hr       = $this->user('hr');

        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-01',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $hr['id'],
        ]);

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->get('attendance?view=month&month=2024-01');

        $result->assertOK();
        $result->assertSee('Missing');
        $result->assertSee('Missing Employee');
        $result->assertSee('Show only missing');
    }

    public function testEmployeeAttendanceTabLinksToAttendance(): void
    {
        $employee = $this->createEmployee();
        $hr       = $this->user('hr');

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])
            ->get('employees/' . $employee);

        $result->assertOK();
        $result->assertSee('employee_id=' . $employee);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-' . random_int(1000, 9999),
            'first_name'        => 'Attendance',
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
