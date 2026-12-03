<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Services\Audit\AuditLogService;
use DateTimeImmutable;
use Throwable;

/**
 * Attendance grid queries and bulk daily updates.
 *
 * Attendance is stored per employee and date. Saving a day updates existing
 * rows, so the unique employee/date constraint is never violated.
 */
final class AttendanceService
{
    private AttendanceRecordModel $records;
    private EmployeeModel $employees;
    private AuditLogService $audit;

    public function __construct(
        ?AttendanceRecordModel $records = null,
        ?EmployeeModel $employees = null,
        ?AuditLogService $audit = null,
    ) {
        $this->records   = $records ?? model(AttendanceRecordModel::class);
        $this->employees = $employees ?? model(EmployeeModel::class);
        $this->audit     = $audit ?? new AuditLogService();
    }

    public static function normalizeMonth(?string $value): string
    {
        $value = trim((string) $value);

        if (preg_match('/^(\d{4})-(\d{2})$/', $value, $matches) === 1) {
            $year  = (int) $matches[1];
            $month = (int) $matches[2];

            if ($year >= 2000 && $year <= 2100 && checkdate($month, 1, $year)) {
                return $value;
            }
        }

        return date('Y-m');
    }

    public static function normalizeDate(?string $value): string
    {
        $value = trim((string) $value);

        return self::isValidDate($value) ? $value : date('Y-m-d');
    }

    public static function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * @param array{q: string, department_id: int|null, employee_id: int|null} $filters
     *
     * @return array<string, mixed>
     */
    public function dayView(string $date, array $filters): array
    {
        $employees = $this->employees->activeForAttendance($filters);
        $employeeIds = array_map(static fn (array $row): int => (int) $row['id'], $employees);

        $records = $employeeIds === [] ? [] : $this->records->forDate($date, $employeeIds);
        $byEmployee = [];

        foreach ($records as $record) {
            $byEmployee[(int) $record['employee_id']] = $record;
        }

        $rows = [];
        $summary = [
            'employees' => count($employees),
            'recorded'  => 0,
            'missing'   => 0,
            'present'   => 0,
            'absent'    => 0,
            'late'      => 0,
            'half_day'  => 0,
            'holiday'   => 0,
            'weekly_off' => 0,
            'leave'     => 0,
        ];

        foreach ($employees as $employee) {
            $record = $byEmployee[(int) $employee['id']] ?? null;

            if ($record === null) {
                $summary['missing']++;
            } else {
                $summary['recorded']++;

                if (isset($summary[$record['status']])) {
                    $summary[$record['status']]++;
                }
            }

            $rows[] = [
                'employee' => $employee,
                'record'   => $record,
                'missing'  => $record === null,
            ];
        }

        return [
            'date'      => $date,
            'employees' => $employees,
            'rows'      => $rows,
            'summary'   => $summary,
        ];
    }

    /**
     * Monthly grid with per-employee totals and missing-record counts for
     * elapsed days only.
     *
     * @param array{q: string, department_id: int|null, employee_id: int|null, missing: bool} $filters
     *
     * @return array<string, mixed>
     */
    public function monthView(string $month, array $filters): array
    {
        $start        = $month . '-01';
        $daysInMonth  = (int) date('t', strtotime($start));
        $end          = $month . '-' . str_pad((string) $daysInMonth, 2, '0', STR_PAD_LEFT);
        $today        = date('Y-m-d');
        $isPast       = $end < $today;
        $isCurrent    = $start <= $today && $today <= $end;
        $elapsedDays  = $isPast ? $daysInMonth : ($isCurrent ? (int) date('j') : 0);

        $employees   = $this->employees->activeForAttendance($filters);
        $employeeIds = array_map(static fn (array $row): int => (int) $row['id'], $employees);
        $records     = $employeeIds === [] ? [] : $this->records->forRange($start, $end, $employeeIds);

        $byEmployee = [];

        foreach ($records as $record) {
            $byEmployee[(int) $record['employee_id']][(string) $record['attendance_date']] = $record;
        }

        $rows = [];
        $totals = [
            'employees' => count($employees),
            'expected'  => 0,
            'recorded'  => 0,
            'missing'   => 0,
            'late'      => 0,
            'absent'    => 0,
        ];

        foreach ($employees as $employee) {
            $employeeId = (int) $employee['id'];
            $days       = [];
            $statuses   = array_fill_keys(AttendanceRecordModel::STATUSES, 0);
            $recorded   = 0;
            $missing    = 0;

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date   = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                $record = $byEmployee[$employeeId][$date] ?? null;
                $days[$day] = $record;

                if ($record !== null) {
                    $recorded++;

                    if (isset($statuses[$record['status']])) {
                        $statuses[$record['status']]++;
                    }
                } elseif ($day <= $elapsedDays) {
                    $missing++;
                }
            }

            if ($filters['missing'] && $missing === 0) {
                continue;
            }

            $totals['expected'] += $elapsedDays;
            $totals['recorded'] += $recorded;
            $totals['missing']  += $missing;
            $totals['late']     += $statuses[AttendanceRecordModel::STATUS_LATE];
            $totals['absent']   += $statuses[AttendanceRecordModel::STATUS_ABSENT];

            $rows[] = [
                'employee' => $employee,
                'days'     => $days,
                'statuses' => $statuses,
                'recorded' => $recorded,
                'missing'  => $missing,
            ];
        }

        return [
            'month'        => $month,
            'start'        => $start,
            'end'          => $end,
            'days_in_month' => $daysInMonth,
            'elapsed_days' => $elapsedDays,
            'rows'         => $rows,
            'summary'      => $totals,
        ];
    }

    /**
     * Save attendance for one date in a single transaction.
     *
     * Empty statuses are ignored, so an untouched row never clears or
     * duplicates attendance. All submitted rows are validated before any
     * write happens.
     *
     * @param array<mixed> $entries
     *
     * @return array{ok: bool, errors: array<string, string>, created: int, updated: int, skipped: int, date: string}
     */
    public function saveDay(string $date, array $entries, int $actorId): array
    {
        $result = [
            'ok'      => false,
            'errors'  => [],
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'date'    => $date,
        ];

        if (! self::isValidDate($date)) {
            $result['errors']['attendance_date'] = 'Enter a valid attendance date.';

            return $result;
        }

        $submitted = [];

        foreach ($entries as $employeeId => $entry) {
            $employeeId = filter_var($employeeId, FILTER_VALIDATE_INT);

            if ($employeeId === false || $employeeId <= 0) {
                $result['errors']['_form'] = 'One or more employee rows were invalid.';

                continue;
            }

            if (! is_array($entry)) {
                $result['errors']['entries.' . $employeeId] = 'The attendance row was invalid.';

                continue;
            }

            $status = mb_strtolower(trim((string) ($entry['status'] ?? '')));

            if ($status === '') {
                continue;
            }

            $submitted[(int) $employeeId] = [
                'status'       => $status,
                'minutes_late' => $entry['minutes_late'] ?? null,
                'remarks'      => $entry['remarks'] ?? null,
            ];
        }

        if ($submitted === []) {
            $result['errors']['_form'] = 'Select at least one attendance status before saving.';

            return $result;
        }

        $employeeIds = array_keys($submitted);
        $employeeRows = $this->employees->whereIn('id', $employeeIds)->findAll();
        $employeeMap  = [];

        foreach ($employeeRows as $employee) {
            $employeeMap[(int) $employee['id']] = $employee;
        }

        foreach ($submitted as $employeeId => $entry) {
            if (! isset($employeeMap[$employeeId])) {
                $result['errors']['entries.' . $employeeId] = 'The selected employee no longer exists.';

                continue;
            }

            if (! in_array($entry['status'], AttendanceRecordModel::STATUSES, true)) {
                $result['errors']['entries.' . $employeeId . '.status'] = 'Select a valid attendance status.';
            }

            $minutes = $this->normalizeMinutes($entry['minutes_late']);

            if ($minutes === false) {
                $result['errors']['entries.' . $employeeId . '.minutes_late'] = 'Minutes late must be a whole number between 0 and 1440.';
            } else {
                $submitted[$employeeId]['minutes_late'] = $minutes;
            }

            $remarks = trim((string) ($entry['remarks'] ?? ''));

            if (mb_strlen($remarks) > 255) {
                $result['errors']['entries.' . $employeeId . '.remarks'] = 'Remarks cannot exceed 255 characters.';
            }

            $submitted[$employeeId]['remarks'] = $remarks === '' ? null : $remarks;
        }

        if ($result['errors'] !== []) {
            return $result;
        }

        $existing = [];

        foreach ($this->records->forDate($date, $employeeIds) as $record) {
            $existing[(int) $record['employee_id']] = $record;
        }

        $db = db_connect();
        $db->transBegin();

        $before = [];
        $after  = [];

        try {
            foreach ($submitted as $employeeId => $entry) {
                $employee = $employeeMap[$employeeId];
                $record   = $existing[$employeeId] ?? null;
                $key      = (string) $employee['employee_code'] . ' ' . $date;

                if ($record !== null) {
                    $currentMinutes = $record['minutes_late'] === null ? null : (int) $record['minutes_late'];
                    $currentRemarks = $record['remarks'] === null || $record['remarks'] === '' ? null : (string) $record['remarks'];

                    if ($record['status'] === $entry['status']
                        && $currentMinutes === $entry['minutes_late']
                        && $currentRemarks === $entry['remarks']
                    ) {
                        $result['skipped']++;

                        continue;
                    }

                    $before[$key] = [
                        'status'       => $record['status'],
                        'minutes_late' => $currentMinutes,
                        'remarks'      => $currentRemarks,
                    ];

                    $this->records->update((int) $record['id'], [
                        'status'       => $entry['status'],
                        'minutes_late' => $entry['minutes_late'],
                        'remarks'      => $entry['remarks'],
                        'source'       => AttendanceRecordModel::SOURCE_MANUAL,
                    ]);

                    $result['updated']++;
                } else {
                    $this->records->insert([
                        'employee_id'     => $employeeId,
                        'attendance_date' => $date,
                        'status'          => $entry['status'],
                        'minutes_late'    => $entry['minutes_late'],
                        'remarks'         => $entry['remarks'],
                        'source'          => AttendanceRecordModel::SOURCE_MANUAL,
                        'created_by'      => $actorId,
                    ]);

                    $result['created']++;
                }

                $after[$key] = [
                    'status'       => $entry['status'],
                    'minutes_late' => $entry['minutes_late'],
                    'remarks'      => $entry['remarks'],
                ];
            }

            if (! $db->transStatus()) {
                throw new \RuntimeException('Attendance transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Attendance save failed for {date}: {message}', [
                'date'    => $date,
                'message' => $e->getMessage(),
            ]);

            $result['errors']['_form'] = 'Attendance could not be saved. Please try again.';

            return $result;
        }

        if ($result['created'] + $result['updated'] > 0) {
            $this->audit->log(
                'attendance.saved',
                'attendance',
                null,
                sprintf(
                    'Attendance saved for %s: %d created, %d updated.',
                    $date,
                    $result['created'],
                    $result['updated'],
                ),
                $before === [] ? null : $before,
                $after === [] ? null : $after,
                null,
                $actorId,
            );
        }

        $result['ok'] = true;

        return $result;
    }

    /**
     * Dashboard summary for today.
     *
     * @return array<string, int>
     */
    public function todaySummary(): array
    {
        $view = $this->dayView(date('Y-m-d'), [
            'q'             => '',
            'department_id' => null,
            'employee_id'   => null,
        ]);

        return $view['summary'];
    }

    /**
     * @return int|null|false Null for blank, false for invalid.
     */
    private function normalizeMinutes(mixed $value): int|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);

        if (preg_match('/^\d{1,4}$/', $value) !== 1) {
            return false;
        }

        $minutes = (int) $value;

        return $minutes <= 1440 ? $minutes : false;
    }
}
