<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\UserModel;
use App\Services\Attendance\AttendanceCsvService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class AttendanceCsvTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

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

    public function testPreviewReportsDuplicateUnknownEmployeeAndInvalidStatusRows(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-1001']);
        $csv      = <<<CSV
employee_code,attendance_date,status,minutes_late,remarks
EMP-1001,2024-01-02,present,,
EMP-1001,2024-01-02,absent,,
UNKNOWN,2024-01-03,present,,
EMP-1001,2024-01-04,not_a_status,,
CSV;

        $result = $this->preview($csv, 'attendance.csv');

        $this->assertTrue($result['ok']);
        $this->assertNotNull($result['preview']);
        $this->assertSame(4, $result['preview']['summary']['total']);
        $this->assertSame(1, $result['preview']['summary']['valid']);
        $this->assertSame(3, $result['preview']['summary']['error_rows']);

        $rows = $result['preview']['rows'];
        $this->assertArrayHasKey('attendance_date', $rows[1]['errors']);
        $this->assertArrayHasKey('employee_code', $rows[2]['errors']);
        $this->assertArrayHasKey('status', $rows[3]['errors']);

        $commit = (new AttendanceCsvService())->commit($result['preview'], (int) $this->user('admin')['id']);

        $this->assertFalse($commit['ok']);
        $this->assertSame(0, model(AttendanceRecordModel::class)
            ->where('employee_id', $employee)
            ->countAllResults());
    }

    public function testCommitCreatesThenUpdatesWithoutDuplicates(): void
    {
        $employee = $this->createEmployee(['employee_code' => 'EMP-1002']);
        $admin    = $this->user('admin');
        $service  = new AttendanceCsvService();

        $firstCsv = <<<CSV
employee_code,attendance_date,status,minutes_late,remarks
EMP-1002,2024-01-02,present,,
EMP-1002,2024-01-03,late,10,Traffic
CSV;

        $first = $this->preview($firstCsv, 'first.csv');

        $this->assertTrue($first['ok']);
        $this->assertSame(0, $first['preview']['summary']['error_rows']);
        $this->assertSame(2, $first['preview']['summary']['create']);
        $this->assertSame(0, $first['preview']['summary']['update']);

        $commit = $service->commit($first['preview'], (int) $admin['id']);

        $this->assertTrue($commit['ok']);
        $this->assertSame(2, $commit['created']);
        $this->assertSame(0, $commit['updated']);
        $this->assertSame('2024-01', $commit['month']);

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
            'source'          => AttendanceRecordModel::SOURCE_CSV_IMPORT,
        ]);
        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-03',
            'status'          => AttendanceRecordModel::STATUS_LATE,
            'minutes_late'    => 10,
        ]);
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'attendance.imported',
            'user_id'    => (int) $admin['id'],
        ]);

        $secondCsv = <<<CSV
employee_code,attendance_date,status,minutes_late,remarks
EMP-1002,2024-01-02,absent,,
EMP-1002,2024-01-03,present,,
CSV;

        $second = $this->preview($secondCsv, 'second.csv');

        $this->assertTrue($second['ok']);
        $this->assertSame(0, $second['preview']['summary']['error_rows']);
        $this->assertSame(0, $second['preview']['summary']['create']);
        $this->assertSame(2, $second['preview']['summary']['update']);

        $update = $service->commit($second['preview'], (int) $admin['id']);

        $this->assertTrue($update['ok']);
        $this->assertSame(0, $update['created']);
        $this->assertSame(2, $update['updated']);
        $this->assertSame(2, model(AttendanceRecordModel::class)
            ->where('employee_id', $employee)
            ->countAllResults());

        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-02',
            'status'          => AttendanceRecordModel::STATUS_ABSENT,
        ]);
        $this->seeInDatabase('attendance_records', [
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-03',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
        ]);
    }

    public function testExportNeutralizesSpreadsheetFormulas(): void
    {
        $employee = $this->createEmployee([
            'employee_code' => 'EMP-1003',
            'first_name'    => '+Formula',
            'last_name'     => 'Name',
        ]);
        $admin = $this->user('admin');

        model(AttendanceRecordModel::class)->insert([
            'employee_id'     => $employee,
            'attendance_date' => '2024-01-05',
            'status'          => AttendanceRecordModel::STATUS_PRESENT,
            'remarks'         => '=SUM(1,1)',
            'source'          => AttendanceRecordModel::SOURCE_MANUAL,
            'created_by'      => (int) $admin['id'],
        ]);

        $result = (new AttendanceCsvService())->export('2024-01', null, null, '', (int) $admin['id']);

        $this->assertTrue($result['ok']);
        $this->assertSame('attendance-2024-01.csv', $result['filename']);
        $this->assertSame(1, $result['rows']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $result['content']);
        $this->assertStringContainsString("'=SUM(1,1)", $result['content']);
        $this->assertStringContainsString("'+Formula Name", $result['content']);
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'attendance.exported',
            'user_id'    => (int) $admin['id'],
        ]);
    }

    public function testPreviewRejectsMissingHeadersAndEmptyFiles(): void
    {
        $service = new AttendanceCsvService();

        $missingHeader = $this->preview("employee_code,status\nEMP-1004,present\n", 'missing.csv');

        $this->assertFalse($missingHeader['ok']);
        $this->assertStringContainsString('attendance_date', $missingHeader['errors'][0]);

        $empty = $this->preview("employee_code,attendance_date,status\n", 'empty.csv');

        $this->assertFalse($empty['ok']);
        $this->assertStringContainsString('does not contain any attendance rows', $empty['errors'][0]);
    }

    public function testPreviewReportsInvalidMinutesAndLongRemarks(): void
    {
        $this->createEmployee(['employee_code' => 'EMP-1005']);
        $csv = "employee_code,attendance_date,status,minutes_late,remarks\n"
            . "EMP-1005,2024-01-06,late,2000,"
            . str_repeat('x', 256)
            . "\n";

        $result = $this->preview($csv, 'invalid.csv');

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['preview']['summary']['error_rows']);
        $this->assertArrayHasKey('minutes_late', $result['preview']['rows'][0]['errors']);
        $this->assertArrayHasKey('remarks', $result['preview']['rows'][0]['errors']);
    }

    public function testPreviewSupportsSemicolonDelimitedFilesWithSepDirective(): void
    {
        $this->createEmployee(['employee_code' => 'EMP-1006']);
        $csv = "sep=;\n"
            . "employee_code;attendance_date;status\n"
            . "EMP-1006;2024-01-07;present\n";

        $result = $this->preview($csv, 'semicolon.csv');

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['preview']['summary']['total']);
        $this->assertSame(0, $result['preview']['summary']['error_rows']);
        $this->assertSame(1, $result['preview']['summary']['create']);
    }

    /**
     * @return array{ok: bool, errors: list<string>, preview: array<string, mixed>|null}
     */
    private function preview(string $csv, string $filename): array
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance_');

        $this->assertNotFalse($path);
        file_put_contents($path, $csv);

        try {
            return (new AttendanceCsvService())->previewFromPath($path, $filename);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createEmployee(array $overrides = []): int
    {
        return (int) model(EmployeeModel::class)->insert(array_merge([
            'employee_code'     => 'EMP-' . random_int(1000, 9999),
            'first_name'        => 'CSV',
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
}
