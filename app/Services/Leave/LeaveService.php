<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\LeaveRecordModel;
use App\Models\LeaveTypeModel;
use App\Services\Audit\AuditLogService;
use DateTimeImmutable;
use Throwable;

/**
 * Leave request lifecycle, type configuration and payroll-facing summaries.
 *
 * Balances are derived from leave types and approved records. The
 * leave_balances table is intentionally not written: a single computed source
 * avoids drift when requests are rejected or cancelled.
 *
 * Approval also projects each leave day into attendance as the "leave"
 * status, but never overwrites an existing holiday or weekly-off row. Payroll
 * must treat approved leave records as the source of truth for unpaid leave so
 * an absence is never deducted twice. Cancellation removes attendance rows
 * linked to the approval (source "leave") and leaves manually recorded rows
 * untouched.
 */
final class LeaveService
{
    private const MAX_LEAVE_DAYS = 366;

    private LeaveRecordModel $records;
    private LeaveTypeModel $types;
    private EmployeeModel $employees;
    private AttendanceRecordModel $attendance;
    private AuditLogService $audit;

    public function __construct(
        ?LeaveRecordModel $records = null,
        ?LeaveTypeModel $types = null,
        ?EmployeeModel $employees = null,
        ?AttendanceRecordModel $attendance = null,
        ?AuditLogService $audit = null,
    ) {
        $this->records    = $records ?? model(LeaveRecordModel::class);
        $this->types      = $types ?? model(LeaveTypeModel::class);
        $this->employees  = $employees ?? model(EmployeeModel::class);
        $this->attendance = $attendance ?? model(AttendanceRecordModel::class);
        $this->audit      = $audit ?? new AuditLogService();
    }

    public static function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public static function calendarDays(string $start, string $end): int
    {
        if (! self::isValidDate($start) || ! self::isValidDate($end) || $end < $start) {
            return 0;
        }

        $first = new DateTimeImmutable($start);
        $last  = new DateTimeImmutable($end);

        return (int) $first->diff($last)->days + 1;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function create(array $input, int $actorId, ?int $forcedEmployeeId = null): array
    {
        $errors = [];
        $employeeId = $forcedEmployeeId ?? $this->positiveInt($input['employee_id'] ?? null);

        $employee = $employeeId === null ? null : $this->employees->find($employeeId);

        if ($employee === null) {
            $errors['employee_id'] = 'Select a valid employee.';
        } elseif ((string) $employee['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            $errors['employee_id'] = 'Leave can only be requested for active employees.';
        }

        $leaveTypeId = $this->positiveInt($input['leave_type_id'] ?? null);
        $leaveType   = $leaveTypeId === null ? null : $this->types->find($leaveTypeId);

        if ($leaveType === null) {
            $errors['leave_type_id'] = 'Select a valid leave type.';
        } elseif ((int) $leaveType['is_active'] !== 1) {
            $errors['leave_type_id'] = 'This leave type is inactive.';
        }

        $start = trim((string) ($input['start_date'] ?? ''));
        $end   = trim((string) ($input['end_date'] ?? ''));
        $days  = 0;

        if (! self::isValidDate($start)) {
            $errors['start_date'] = 'Enter a valid start date (YYYY-MM-DD).';
        }

        if (! self::isValidDate($end)) {
            $errors['end_date'] = 'Enter a valid end date (YYYY-MM-DD).';
        }

        if ($errors === []) {
            if ($end < $start) {
                $errors['end_date'] = 'The end date cannot be before the start date.';
            } else {
                $days = self::calendarDays($start, $end);

                if ($days > self::MAX_LEAVE_DAYS) {
                    $errors['end_date'] = 'A single leave request cannot exceed ' . self::MAX_LEAVE_DAYS . ' calendar days.';
                }
            }
        }

        if ($errors === [] && $employee !== null) {
            if ($start < (string) $employee['joining_date']) {
                $errors['start_date'] = 'Leave cannot start before the employee joining date.';
            }

            if ($employee['exit_date'] !== null && $end > (string) $employee['exit_date']) {
                $errors['end_date'] = 'Leave cannot extend past the employee exit date.';
            }
        }

        $reason = trim((string) ($input['reason'] ?? ''));

        if (mb_strlen($reason) > 500) {
            $errors['reason'] = 'The reason must be 500 characters or fewer.';
        }

        if ($errors === [] && $employeeId !== null) {
            $overlaps = $this->records->overlappingForEmployee($employeeId, $start, $end);

            if ($overlaps !== []) {
                $first = $overlaps[0];
                $errors['_form'] = sprintf(
                    'This request overlaps an existing %s leave record from %s to %s.',
                    (string) $first['status'],
                    $first['start_date'],
                    $first['end_date'],
                );
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'id' => null, 'errors' => $errors];
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $id = (int) $this->records->insert([
                'employee_id'    => $employeeId,
                'leave_type_id'  => $leaveTypeId,
                'start_date'     => $start,
                'end_date'       => $end,
                'days_requested' => $this->formatDays($days),
                'status'         => LeaveRecordModel::STATUS_PENDING,
                'reason'         => $reason === '' ? null : $reason,
                'created_by'     => $actorId,
            ], true);

            if (! $db->transStatus()) {
                throw new \RuntimeException('Leave create transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Leave request create failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'The leave request could not be created. Please try again.']];
        }

        $record = $this->records->find($id);

        $this->audit->log(
            'leave.created',
            'leave',
            $id,
            sprintf(
                'Leave request #%d for %s created: %s to %s (%s days, %s).',
                $id,
                (string) $employee['employee_code'],
                $start,
                $end,
                $this->formatDays($days),
                (string) $leaveType['name'],
            ),
            null,
            $record === null ? null : $this->payload($record, $employee, (string) $leaveType['name']),
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>, attendance_applied: int, attendance_skipped: int}
     */
    public function approve(int $id, string $notes, int $actorId): array
    {
        $result = ['ok' => false, 'errors' => [], 'attendance_applied' => 0, 'attendance_skipped' => 0];

        $record = $this->records->find($id);

        if ($record === null) {
            $result['errors']['_form'] = 'Leave record not found.';

            return $result;
        }

        if ((string) $record['status'] !== LeaveRecordModel::STATUS_PENDING) {
            $result['errors']['_form'] = 'Only pending leave requests can be approved.';

            return $result;
        }

        $notes = trim($notes);

        if (mb_strlen($notes) > 255) {
            $result['errors']['review_notes'] = 'Review notes must be 255 characters or fewer.';

            return $result;
        }

        $employee = $this->employees->find((int) $record['employee_id']);
        $leaveType = $this->types->find((int) $record['leave_type_id']);

        if ($employee === null || $leaveType === null) {
            $result['errors']['_form'] = 'The employee or leave type no longer exists.';

            return $result;
        }

        $start = (string) $record['start_date'];
        $end   = (string) $record['end_date'];

        if (! self::isValidDate($start) || ! self::isValidDate($end) || $end < $start) {
            $result['errors']['_form'] = 'This leave record has invalid dates and cannot be approved.';

            return $result;
        }

        $existing = [];

        foreach ($this->attendance->forRange($start, $end, [(int) $record['employee_id']]) as $row) {
            $existing[(string) $row['attendance_date']] = $row;
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $this->records->update($id, [
                'status'       => LeaveRecordModel::STATUS_APPROVED,
                'review_notes' => $notes === '' ? null : $notes,
                'reviewed_by'  => $actorId,
                'reviewed_at'  => date('Y-m-d H:i:s'),
            ]);

            foreach ($this->datesBetween($start, $end) as $date) {
                $row = $existing[$date] ?? null;

                if ($row !== null && in_array((string) $row['status'], [
                    AttendanceRecordModel::STATUS_HOLIDAY,
                    AttendanceRecordModel::STATUS_WEEKLY_OFF,
                ], true)) {
                    $result['attendance_skipped']++;

                    continue;
                }

                if ($row !== null && (string) $row['status'] === AttendanceRecordModel::STATUS_LEAVE) {
                    $result['attendance_skipped']++;

                    continue;
                }

                $data = [
                    'status'       => AttendanceRecordModel::STATUS_LEAVE,
                    'minutes_late' => null,
                    'remarks'      => 'Leave: ' . (string) $leaveType['name'],
                    'source'       => AttendanceRecordModel::SOURCE_LEAVE,
                ];

                if ($row === null) {
                    $this->attendance->insert(array_merge($data, [
                        'employee_id'     => (int) $record['employee_id'],
                        'attendance_date' => $date,
                        'created_by'      => $actorId,
                    ]));
                } else {
                    $this->attendance->update((int) $row['id'], $data);
                }

                $result['attendance_applied']++;
            }

            if (! $db->transStatus()) {
                throw new \RuntimeException('Leave approval transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Leave approval failed for #{id}: {message}', [
                'id'      => $id,
                'message' => $e->getMessage(),
            ]);

            return [
                'ok'                => false,
                'errors'            => ['_form' => 'The leave request could not be approved. Please try again.'],
                'attendance_applied' => 0,
                'attendance_skipped' => 0,
            ];
        }

        $updated = $this->records->find($id);

        $this->audit->log(
            'leave.approved',
            'leave',
            $id,
            sprintf(
                'Leave request #%d for %s approved; %d attendance day(s) marked as leave, %d skipped.',
                $id,
                (string) $employee['employee_code'],
                $result['attendance_applied'],
                $result['attendance_skipped'],
            ),
            $this->payload($record, $employee, (string) $leaveType['name']),
            $updated === null ? null : $this->payload($updated, $employee, (string) $leaveType['name']),
            $notes === '' ? null : $notes,
            $actorId,
        );

        $result['ok'] = true;

        return $result;
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function reject(int $id, string $notes, int $actorId): array
    {
        $result = ['ok' => false, 'errors' => []];

        $record = $this->records->find($id);

        if ($record === null) {
            $result['errors']['_form'] = 'Leave record not found.';

            return $result;
        }

        if ((string) $record['status'] !== LeaveRecordModel::STATUS_PENDING) {
            $result['errors']['_form'] = 'Only pending leave requests can be rejected.';

            return $result;
        }

        $notes = trim($notes);

        if (mb_strlen($notes) > 255) {
            $result['errors']['review_notes'] = 'Review notes must be 255 characters or fewer.';

            return $result;
        }

        $this->records->update($id, [
            'status'       => LeaveRecordModel::STATUS_REJECTED,
            'review_notes' => $notes === '' ? null : $notes,
            'reviewed_by'  => $actorId,
            'reviewed_at'  => date('Y-m-d H:i:s'),
        ]);

        $updated  = $this->records->find($id);
        $employee = $this->employees->find((int) $record['employee_id']);

        $this->audit->log(
            'leave.rejected',
            'leave',
            $id,
            sprintf('Leave request #%d for %s rejected.', $id, (string) ($employee['employee_code'] ?? 'unknown')),
            $employee === null ? null : $this->payload($record, $employee),
            $employee === null || $updated === null ? null : $this->payload($updated, $employee),
            $notes === '' ? null : $notes,
            $actorId,
        );

        $result['ok'] = true;

        return $result;
    }

    /**
     * @return array{ok: bool, errors: array<string, string>, attendance_removed: int}
     */
    public function cancel(int $id, int $actorId, bool $canManage, ?int $ownEmployeeId = null): array
    {
        $result = ['ok' => false, 'errors' => [], 'attendance_removed' => 0];

        $record = $this->records->find($id);

        if ($record === null) {
            $result['errors']['_form'] = 'Leave record not found.';

            return $result;
        }

        $isOwner = $ownEmployeeId !== null && (int) $record['employee_id'] === $ownEmployeeId;

        if (! $canManage && ! $isOwner && (int) $record['created_by'] !== $actorId) {
            $result['errors']['_form'] = 'You can only cancel your own leave requests.';

            return $result;
        }

        if (! in_array((string) $record['status'], [
            LeaveRecordModel::STATUS_PENDING,
            LeaveRecordModel::STATUS_APPROVED,
        ], true)) {
            $result['errors']['_form'] = 'Only pending or approved leave requests can be cancelled.';

            return $result;
        }

        $start = (string) $record['start_date'];
        $end   = (string) $record['end_date'];

        $db = db_connect();
        $db->transBegin();

        try {
            $this->records->update($id, [
                'status'       => LeaveRecordModel::STATUS_CANCELLED,
                'review_notes' => $record['review_notes'],
                'reviewed_by'  => $record['reviewed_by'],
                'reviewed_at'  => $record['reviewed_at'],
            ]);

            if ((string) $record['status'] === LeaveRecordModel::STATUS_APPROVED) {
                $linked = $this->attendance
                    ->select('id')
                    ->where('employee_id', (int) $record['employee_id'])
                    ->where('attendance_date >=', $start)
                    ->where('attendance_date <=', $end)
                    ->where('status', AttendanceRecordModel::STATUS_LEAVE)
                    ->where('source', AttendanceRecordModel::SOURCE_LEAVE)
                    ->findAll();

                $result['attendance_removed'] = count($linked);

                if ($linked !== []) {
                    $this->attendance
                        ->whereIn('id', array_map(static fn (array $row): int => (int) $row['id'], $linked))
                        ->delete(null, true);
                }
            }

            if (! $db->transStatus()) {
                throw new \RuntimeException('Leave cancellation transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Leave cancellation failed for #{id}: {message}', [
                'id'      => $id,
                'message' => $e->getMessage(),
            ]);

            return [
                'ok'                 => false,
                'errors'             => ['_form' => 'The leave request could not be cancelled. Please try again.'],
                'attendance_removed' => 0,
            ];
        }

        $updated  = $this->records->find($id);
        $employee = $this->employees->find((int) $record['employee_id']);

        $this->audit->log(
            'leave.cancelled',
            'leave',
            $id,
            sprintf(
                'Leave request #%d for %s cancelled; %d linked attendance row(s) removed.',
                $id,
                (string) ($employee['employee_code'] ?? 'unknown'),
                $result['attendance_removed'],
            ),
            $employee === null ? null : $this->payload($record, $employee),
            $employee === null || $updated === null ? null : $this->payload($updated, $employee),
            null,
            $actorId,
        );

        $result['ok'] = true;

        return $result;
    }

    /**
     * Derived balance view for active employees and active leave types.
     *
     * @param array{q: string, department_id: int|null, employee_id: int|null} $filters
     *
     * @return array<string, mixed>
     */
    public function balances(int $year, array $filters): array
    {
        $employees = $this->employees->activeForAttendance($filters);
        $employeeIds = array_map(static fn (array $row): int => (int) $row['id'], $employees);
        $types = $this->types->activeOptions();
        $used  = $employeeIds === [] ? [] : $this->records->approvedUsedByTypeForYear($year, $employeeIds);

        $rows = [];
        $totals = ['entitlement' => 0.0, 'used' => 0.0, 'remaining' => 0.0];

        foreach ($employees as $employee) {
            $employeeId = (int) $employee['id'];
            $typeRows   = [];

            foreach ($types as $type) {
                $typeId     = (int) $type['id'];
                $entitlement = $type['annual_entitlement_days'] === null
                    ? null
                    : (float) $type['annual_entitlement_days'];
                $typeUsed = (float) ($used[$employeeId][$typeId] ?? 0.0);
                $remaining = $entitlement === null ? null : round($entitlement - $typeUsed, 2);

                if ($entitlement !== null) {
                    $totals['entitlement'] += $entitlement;
                    $totals['remaining']   += $remaining;
                }

                $totals['used'] += $typeUsed;

                $typeRows[] = [
                    'type'        => $type,
                    'entitlement' => $entitlement,
                    'used'        => $typeUsed,
                    'remaining'   => $remaining,
                ];
            }

            $rows[] = [
                'employee' => $employee,
                'types'    => $typeRows,
            ];
        }

        return [
            'year'      => $year,
            'employees' => $employees,
            'types'     => $types,
            'rows'      => $rows,
            'totals'    => $totals,
        ];
    }

    /**
     * Approved leave that intersects a payroll-style period.
     *
     * @param list<int> $employeeIds
     *
     * @return array{employees: array<int, array{paid_days: float, unpaid_days: float, total_days: float}>, totals: array{paid_days: float, unpaid_days: float, total_days: float}}
     */
    public function approvedSummaryForPeriod(string $start, string $end, array $employeeIds = []): array
    {
        $records = $this->records->approvedOverlapping($start, $end, $employeeIds);
        $byEmployee = [];
        $totals = ['paid_days' => 0.0, 'unpaid_days' => 0.0, 'total_days' => 0.0];

        foreach ($records as $record) {
            $overlapStart = max($start, (string) $record['start_date']);
            $overlapEnd   = min($end, (string) $record['end_date']);
            $days         = self::calendarDays($overlapStart, $overlapEnd);

            if ($days === 0) {
                continue;
            }

            $employeeId = (int) $record['employee_id'];

            $byEmployee[$employeeId] ??= [
                'paid_days'   => 0.0,
                'unpaid_days' => 0.0,
                'total_days'  => 0.0,
            ];

            if ((int) $record['is_paid'] === 1) {
                $byEmployee[$employeeId]['paid_days'] += $days;
                $totals['paid_days'] += $days;
            } else {
                $byEmployee[$employeeId]['unpaid_days'] += $days;
                $totals['unpaid_days'] += $days;
            }

            $byEmployee[$employeeId]['total_days'] += $days;
            $totals['total_days'] += $days;
        }

        return ['employees' => $byEmployee, 'totals' => $totals];
    }

    /**
     * Approved leave days keyed by employee and date for payroll calculation.
     *
     * A leave record is the source of truth for a leave day. Returning a
     * day map lets payroll deduct unpaid leave exactly once even when the
     * attendance projection is missing or still shows an older status.
     *
     * @param list<int> $employeeIds
     *
     * @return array<int, array<string, array{is_paid: bool, name: string}>>
     */
    public function approvedDailyMapForPeriod(string $start, string $end, array $employeeIds = []): array
    {
        $records = $this->records->approvedOverlapping($start, $end, $employeeIds);
        $map     = [];

        foreach ($records as $record) {
            $overlapStart = max($start, (string) $record['start_date']);
            $overlapEnd   = min($end, (string) $record['end_date']);

            if ($overlapStart > $overlapEnd) {
                continue;
            }

            $employeeId = (int) $record['employee_id'];
            $isPaid     = (int) $record['is_paid'] === 1;
            $name       = (string) ($record['leave_type_name'] ?? 'Leave');

            foreach ($this->datesBetween($overlapStart, $overlapEnd) as $date) {
                $map[$employeeId][$date] = [
                    'is_paid' => $isPaid,
                    'name'    => $name,
                ];
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function saveType(?int $id, array $input, int $actorId): array
    {
        $existing = $id === null ? null : $this->types->find($id);

        if ($id !== null && $existing === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Leave type not found.']];
        }

        $errors = [];
        $name   = trim((string) ($input['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Enter a leave type name of 80 characters or fewer.';
        } elseif ($this->types->nameExists($name, $id)) {
            $errors['name'] = 'A leave type with this name already exists.';
        }

        $isPaid = (string) ($input['is_paid'] ?? '1');

        if (! in_array($isPaid, ['0', '1'], true)) {
            $errors['is_paid'] = 'Choose whether this leave type is paid or unpaid.';
        }

        $entitlement = $this->parseEntitlement($input['annual_entitlement_days'] ?? '');

        if ($entitlement === false) {
            $errors['annual_entitlement_days'] = 'Enter entitlement days between 0 and 999.99, or leave it blank.';
        }

        if ($errors === []) {
            $usage = $id === null ? 0 : $this->records->where('leave_type_id', $id)->countAllResults();

            if ($existing !== null && $usage > 0 && (int) $existing['is_paid'] !== (int) $isPaid) {
                $errors['is_paid'] = 'Paid/unpaid cannot change after leave records use this type.';
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'id' => $id, 'errors' => $errors];
        }

        $data = [
            'name'                    => $name,
            'is_paid'                 => (int) $isPaid,
            'annual_entitlement_days' => $entitlement === null ? null : $this->formatDays((float) $entitlement),
        ];

        if ($existing === null) {
            $data['is_active'] = 1;
            $id = (int) $this->types->insert($data, true);
            $event = 'leave_type.created';
            $description = 'Leave type "' . $name . '" created.';
            $before = null;
        } else {
            $this->types->update($id, $data);
            $event = 'leave_type.updated';
            $description = 'Leave type "' . $name . '" updated.';
            $before = $existing;
        }

        $this->audit->log(
            $event,
            'leave_type',
            $id,
            $description,
            $before === null ? null : $this->typePayload($before),
            $this->typePayload($this->types->find($id) ?? $data),
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function setTypeActive(int $id, bool $active, int $actorId): array
    {
        $type = $this->types->find($id);

        if ($type === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Leave type not found.']];
        }

        if (! $active) {
            $pending = $this->records
                ->where('leave_type_id', $id)
                ->where('status', LeaveRecordModel::STATUS_PENDING)
                ->countAllResults();

            if ($pending > 0) {
                return ['ok' => false, 'errors' => ['_form' => 'Pending leave requests use this type. Resolve them before deactivating it.']];
            }
        }

        $this->types->update($id, ['is_active' => $active ? 1 : 0]);

        $this->audit->log(
            $active ? 'leave_type.activated' : 'leave_type.deactivated',
            'leave_type',
            $id,
            'Leave type "' . (string) $type['name'] . '" ' . ($active ? 'activated' : 'deactivated') . '.',
            $this->typePayload($type),
            $this->typePayload($this->types->find($id) ?? $type),
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $employee
     *
     * @return array<string, mixed>
     */
    private function payload(array $record, array $employee, ?string $typeName = null): array
    {
        return [
            'employee_id'   => $record['employee_id'] ?? null,
            'employee_code' => $employee['employee_code'] ?? null,
            'leave_type'    => $typeName ?? $record['leave_type_name'] ?? null,
            'start_date'    => $record['start_date'] ?? null,
            'end_date'      => $record['end_date'] ?? null,
            'days'          => $record['days_requested'] ?? null,
            'status'        => $record['status'] ?? null,
            'review_notes'  => $record['review_notes'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    private function typePayload(array $type): array
    {
        return [
            'name'           => $type['name'] ?? null,
            'is_paid'        => isset($type['is_paid']) ? (int) $type['is_paid'] : null,
            'entitlement'    => $type['annual_entitlement_days'] ?? null,
            'is_active'      => isset($type['is_active']) ? (int) $type['is_active'] : null,
        ];
    }

    /**
     * @return list<string>
     */
    private function datesBetween(string $start, string $end): array
    {
        $dates  = [];
        $cursor = new DateTimeImmutable($start);
        $last   = new DateTimeImmutable($end);

        while ($cursor <= $last) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        return $dates;
    }

    /**
     * @return float|null|false Null for blank, false for invalid.
     */
    private function parseEntitlement(mixed $value): float|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = trim((string) $value);

        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) !== 1) {
            return false;
        }

        $days = (float) $value;

        return $days <= 999.99 ? $days : false;
    }

    private function formatDays(float|int $days): string
    {
        return number_format((float) $days, 2, '.', '');
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }
}
