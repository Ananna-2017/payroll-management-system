<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Services\Audit\AuditLogService;
use RuntimeException;
use Throwable;

/**
 * Safe CSV preview, commit and export for attendance.
 *
 * Uploads are parsed in memory and never stored. Preview data is kept in the
 * session until the user confirms the commit. Commits are all-or-nothing and
 * run in a database transaction.
 */
final class AttendanceCsvService
{
    public const MAX_ROWS       = 2000;
    public const MAX_FILE_BYTES = 2_000_000;

    private const REQUIRED_HEADERS = ['employee_code', 'attendance_date', 'status'];
    private const OPTIONAL_HEADERS = ['minutes_late', 'remarks'];

    private const ALLOWED_MIME_TYPES = [
        'text/csv',
        'text/plain',
        'application/csv',
        'application/vnd.ms-excel',
        'application/octet-stream',
    ];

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

    public static function allowedMimeTypes(): array
    {
        return self::ALLOWED_MIME_TYPES;
    }

    /**
     * Parse and validate a CSV file without writing attendance.
     *
     * @return array{ok: bool, errors: list<string>, preview: array<string, mixed>|null}
     */
    public function previewFromPath(string $path, string $originalFilename): array
    {
        if (! is_readable($path)) {
            return $this->failure('The uploaded CSV file could not be read.');
        }

        $size = filesize($path);

        if ($size === false || $size === 0) {
            return $this->failure('The uploaded CSV file is empty.');
        }

        if ($size > self::MAX_FILE_BYTES) {
            return $this->failure('The CSV file exceeds the 2 MB upload limit.');
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return $this->failure('The uploaded CSV file could not be opened.');
        }

        try {
            $parsed = $this->parse($handle);
        } finally {
            fclose($handle);
        }

        if (! $parsed['ok']) {
            return $this->failure($parsed['error']);
        }

        return [
            'ok'      => true,
            'errors'  => [],
            'preview' => $this->buildPreview(
                $parsed['rows'],
                $parsed['file_warnings'],
                $originalFilename,
            ),
        ];
    }

    /**
     * Commit a previously validated preview.
     *
     * @param array<string, mixed> $preview
     *
     * @return array{ok: bool, errors: list<string>, created: int, updated: int, rows: int, month: string}
     */
    public function commit(array $preview, int $actorId): array
    {
        $result = [
            'ok'      => false,
            'errors'  => [],
            'created' => 0,
            'updated' => 0,
            'rows'    => 0,
            'month'   => date('Y-m'),
        ];

        $rows = $preview['rows'] ?? null;

        if (! is_array($rows) || $rows === []) {
            $result['errors'][] = 'There is no attendance preview to import. Upload a CSV file again.';

            return $result;
        }

        if ((int) ($preview['summary']['error_rows'] ?? 0) > 0) {
            $result['errors'][] = 'Resolve every CSV error before committing the import. Nothing was imported.';

            return $result;
        }

        $validated = [];
        $seenKeys  = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ($row['errors'] ?? []) !== []) {
                $result['errors'][] = 'The preview contains invalid rows. Nothing was imported.';

                return $result;
            }

            $employeeId = (int) ($row['employee_id'] ?? 0);
            $date       = trim((string) ($row['attendance_date'] ?? ''));
            $status     = trim((string) ($row['status'] ?? ''));
            $minutes    = $this->normalizeMinutes($row['minutes_late'] ?? null);
            $remarks    = trim((string) ($row['remarks'] ?? ''));

            if ($employeeId <= 0
                || ! AttendanceService::isValidDate($date)
                || ! in_array($status, AttendanceRecordModel::STATUSES, true)
                || $minutes === false
                || mb_strlen($remarks) > 255
            ) {
                $result['errors'][] = 'The preview contains invalid data. Nothing was imported.';

                return $result;
            }

            $key = $employeeId . '|' . $date;

            if (isset($seenKeys[$key])) {
                $result['errors'][] = 'The preview contains duplicate employee/date rows. Nothing was imported.';

                return $result;
            }

            $seenKeys[$key] = true;

            $validated[] = [
                'employee_id'     => $employeeId,
                'attendance_date' => $date,
                'status'          => $status,
                'minutes_late'    => $minutes,
                'remarks'         => $remarks === '' ? null : $remarks,
            ];
        }

        $employeeIds = array_values(array_unique(array_column($validated, 'employee_id')));
        $existingEmployees = $this->employees->whereIn('id', $employeeIds)->findAll();

        if (count($existingEmployees) !== count($employeeIds)) {
            $result['errors'][] = 'One or more employees no longer exist. Upload the CSV file again.';

            return $result;
        }

        $db = db_connect();
        $db->transBegin();

        $dates = [];

        try {
            foreach ($validated as $row) {
                $existing = $this->records->findForEmployeeDate(
                    $row['employee_id'],
                    $row['attendance_date'],
                );

                if ($existing !== null) {
                    $this->records->update((int) $existing['id'], [
                        'status'       => $row['status'],
                        'minutes_late' => $row['minutes_late'],
                        'remarks'      => $row['remarks'],
                        'source'       => AttendanceRecordModel::SOURCE_CSV_IMPORT,
                    ]);

                    $result['updated']++;
                } else {
                    $this->records->insert([
                        'employee_id'     => $row['employee_id'],
                        'attendance_date' => $row['attendance_date'],
                        'status'          => $row['status'],
                        'minutes_late'    => $row['minutes_late'],
                        'remarks'         => $row['remarks'],
                        'source'          => AttendanceRecordModel::SOURCE_CSV_IMPORT,
                        'created_by'      => $actorId,
                    ]);

                    $result['created']++;
                }

                $dates[] = $row['attendance_date'];
            }

            if (! $db->transStatus()) {
                throw new RuntimeException('Attendance import transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Attendance import failed: {message}', ['message' => $e->getMessage()]);

            $result['errors'][] = 'The attendance import could not be completed. Nothing was imported.';

            return $result;
        }

        $result['ok']    = true;
        $result['rows']  = count($validated);
        $result['month'] = $dates === [] ? date('Y-m') : substr((string) min($dates), 0, 7);

        $this->audit->log(
            'attendance.imported',
            'attendance',
            null,
            sprintf(
                'Attendance CSV imported: %d created, %d updated from %s.',
                $result['created'],
                $result['updated'],
                (string) ($preview['filename'] ?? 'uploaded file'),
            ),
            null,
            [
                'filename' => (string) ($preview['filename'] ?? ''),
                'created'  => $result['created'],
                'updated'  => $result['updated'],
                'rows'     => $result['rows'],
                'month'    => $result['month'],
            ],
            null,
            $actorId,
        );

        return $result;
    }

    /**
     * Build a CSV export for a month.
     *
     * @return array{ok: bool, errors: list<string>, filename: string, content: string, rows: int}
     */
    public function export(string $month, ?int $departmentId, ?int $employeeId, string $q, int $actorId): array
    {
        $result = [
            'ok'       => false,
            'errors'   => [],
            'filename' => 'attendance-' . $month . '.csv',
            'content'  => '',
            'rows'     => 0,
        ];

        $start = $month . '-01';
        $end   = date('Y-m-t', strtotime($start));

        try {
            $builder = db_connect()->table('attendance_records ar')
                ->select('e.employee_code, e.first_name, e.last_name, d.department_name, ar.attendance_date, ar.status, ar.minutes_late, ar.remarks, ar.source, u.full_name AS recorded_by')
                ->join('employees e', 'e.id = ar.employee_id')
                ->join('departments d', 'd.id = e.department_id', 'left')
                ->join('users u', 'u.id = ar.created_by', 'left')
                ->where('ar.attendance_date >=', $start)
                ->where('ar.attendance_date <=', $end);

            if ($departmentId !== null) {
                $builder->where('e.department_id', $departmentId);
            }

            if ($employeeId !== null) {
                $builder->where('e.id', $employeeId);
            }

            if ($q !== '') {
                $builder->groupStart()
                    ->like('e.employee_code', $q)
                    ->orLike('e.first_name', $q)
                    ->orLike('e.last_name', $q)
                    ->orLike('e.email', $q)
                    ->groupEnd();
            }

            $records = $builder->orderBy('ar.attendance_date', 'ASC')
                ->orderBy('e.employee_code', 'ASC')
                ->get()
                ->getResultArray();
        } catch (Throwable $e) {
            log_message('error', 'Attendance export failed: {message}', ['message' => $e->getMessage()]);
            $result['errors'][] = 'The attendance export could not be generated.';

            return $result;
        }

        $handle = fopen('php://temp', 'r+b');

        if ($handle === false) {
            $result['errors'][] = 'The attendance export could not be generated.';

            return $result;
        }

        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'Employee code',
            'Employee name',
            'Department',
            'Attendance date',
            'Status',
            'Minutes late',
            'Remarks',
            'Source',
            'Recorded by',
        ], ',', '"', '');

        foreach ($records as $record) {
            $name = trim((string) $record['first_name'] . ' ' . (string) ($record['last_name'] ?? ''));

            fputcsv($handle, [
                $this->sanitizeCell((string) $record['employee_code']),
                $this->sanitizeCell($name),
                $this->sanitizeCell((string) ($record['department_name'] ?? '')),
                $this->sanitizeCell((string) $record['attendance_date']),
                $this->sanitizeCell((string) $record['status']),
                $record['minutes_late'] === null ? '' : (int) $record['minutes_late'],
                $this->sanitizeCell((string) ($record['remarks'] ?? '')),
                $this->sanitizeCell((string) $record['source']),
                $this->sanitizeCell((string) ($record['recorded_by'] ?? '')),
            ], ',', '"', '');
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        $result['ok']      = true;
        $result['content'] = $content === false ? '' : $content;
        $result['rows']    = count($records);

        $this->audit->log(
            'attendance.exported',
            'attendance',
            null,
            sprintf('Attendance CSV exported for %s (%d rows).', $month, $result['rows']),
            null,
            [
                'month'         => $month,
                'department_id' => $departmentId,
                'employee_id'   => $employeeId,
                'search'        => $q,
                'rows'          => $result['rows'],
            ],
            null,
            $actorId,
        );

        return $result;
    }

    /**
     * @return array{ok: bool, error: string, rows: list<array<string, mixed>>, file_warnings: list<string>}
     */
    private function parse($handle): array
    {
        $line       = 0;
        $headersRaw = false;
        $delimiter  = ',';

        while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($this->isBlankRow($values)) {
                continue;
            }

            if ($line === 1 && count($values) === 1) {
                $directive = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $values[0])) ?? '';

                if (preg_match('/^sep=(.+)$/i', $directive, $matches) === 1) {
                    $candidate = $matches[1] === '\\t' ? "\t" : $matches[1];

                    if (in_array($candidate, [',', ';', "\t", '|'], true)) {
                        $delimiter = $candidate;
                    }

                    continue;
                }
            }

            $headersRaw = $values;
            break;
        }

        if ($headersRaw === false) {
            return ['ok' => false, 'error' => 'The CSV file is empty or has no header row.', 'rows' => [], 'file_warnings' => []];
        }

        $headerMap  = [];
        $seenHeader = [];
        $ignored    = [];

        foreach ($headersRaw as $index => $rawHeader) {
            $header = $this->normalizeHeader((string) $rawHeader);

            if ($header === '') {
                continue;
            }

            if (isset($seenHeader[$header])) {
                return ['ok' => false, 'error' => 'The CSV header contains the duplicate column "' . $header . '".', 'rows' => [], 'file_warnings' => []];
            }

            $seenHeader[$header] = true;

            if (! in_array($header, self::REQUIRED_HEADERS, true) && ! in_array($header, self::OPTIONAL_HEADERS, true)) {
                $ignored[] = $rawHeader;

                continue;
            }

            $headerMap[$index] = $header;
        }

        foreach (self::REQUIRED_HEADERS as $required) {
            if (! in_array($required, $headerMap, true)) {
                return ['ok' => false, 'error' => 'The CSV header is missing the required column "' . $required . '".', 'rows' => [], 'file_warnings' => []];
            }
        }

        $employeeMap = [];
        $employeeRows = $this->employees->select('id, employee_code, first_name, last_name, employment_status')->findAll();

        foreach ($employeeRows as $employee) {
            $employeeMap[mb_strtoupper(trim((string) $employee['employee_code']))] = $employee;
        }

        $rows       = [];
        $fileWarnings = [];

        if ($ignored !== []) {
            $fileWarnings[] = 'Ignored unknown column(s): ' . implode(', ', $ignored) . '.';
        }

        $seenRows = [];
        $candidateDates = [];
        $headerCount = count($headersRaw);

        while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($this->isBlankRow($values)) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                return ['ok' => false, 'error' => 'The CSV file exceeds the ' . self::MAX_ROWS . ' data row limit.', 'rows' => [], 'file_warnings' => []];
            }

            $assoc = [];

            foreach ($headerMap as $index => $header) {
                $assoc[$header] = trim((string) ($values[$index] ?? ''));
            }

            $row = $this->validateRow($assoc, $line, $employeeMap, $seenRows);

            if (count($values) > $headerCount) {
                $extra = array_slice($values, $headerCount);

                foreach ($extra as $value) {
                    if (trim((string) $value) !== '') {
                        $row['errors']['_row'] = 'The row has more values than the header allows.';
                        $row['action'] = 'error';
                        break;
                    }
                }
            }

            if ($row['employee_id'] !== null && $row['errors'] === [] && AttendanceService::isValidDate($row['attendance_date'])) {
                $candidateDates[] = $row['attendance_date'];
            }

            $rows[] = $row;
        }

        if ($rows === []) {
            return ['ok' => false, 'error' => 'The CSV file does not contain any attendance rows.', 'rows' => [], 'file_warnings' => []];
        }

        $existing = [];

        if ($candidateDates !== []) {
            $records = $this->records
                ->whereIn('attendance_date', array_values(array_unique($candidateDates)))
                ->findAll();

            foreach ($records as $record) {
                $existing[(int) $record['employee_id'] . '|' . (string) $record['attendance_date']] = (int) $record['id'];
            }
        }

        foreach ($rows as $index => $row) {
            if ($row['employee_id'] === null || ! AttendanceService::isValidDate($row['attendance_date'])) {
                continue;
            }

            $key = $row['employee_id'] . '|' . $row['attendance_date'];

            if (isset($existing[$key])) {
                $rows[$index]['existing_id'] = $existing[$key];
                $rows[$index]['warnings'][]  = 'This will update the existing record.';
                $rows[$index]['action']      = $rows[$index]['errors'] === [] ? 'update' : 'error';
            }
        }

        return ['ok' => true, 'error' => '', 'rows' => $rows, 'file_warnings' => $fileWarnings];
    }

    /**
     * @param array<string, string> $row
     * @param array<string, array<string, mixed>> $employeeMap
     * @param array<string, int> $seenRows
     *
     * @return array<string, mixed>
     */
    private function validateRow(array $row, int $line, array $employeeMap, array &$seenRows): array
    {
        $code   = trim((string) ($row['employee_code'] ?? ''));
        $date   = trim((string) ($row['attendance_date'] ?? ''));
        $status = strtolower(trim((string) ($row['status'] ?? '')));
        $status = preg_replace('/[\s-]+/', '_', $status) ?? $status;
        $remarks = trim((string) ($row['remarks'] ?? ''));

        $result = [
            'row'             => $line,
            'employee_id'     => null,
            'employee_code'   => $code,
            'employee_name'   => '',
            'attendance_date' => $date,
            'status'          => $status,
            'minutes_late'    => null,
            'remarks'         => $remarks === '' ? null : $remarks,
            'errors'          => [],
            'warnings'        => [],
            'existing_id'     => null,
            'action'          => 'create',
        ];

        $employee = $employeeMap[mb_strtoupper($code)] ?? null;

        if ($code === '') {
            $result['errors']['employee_code'] = 'Employee code is required.';
        } elseif ($employee === null) {
            $result['errors']['employee_code'] = 'No employee matches this code.';
        } else {
            $result['employee_id']   = (int) $employee['id'];
            $result['employee_name'] = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));

            if ((string) $employee['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
                $result['warnings'][] = 'The employee is not active.';
            }
        }

        if ($date === '') {
            $result['errors']['attendance_date'] = 'Attendance date is required.';
        } elseif (! AttendanceService::isValidDate($date)) {
            $result['errors']['attendance_date'] = 'Use a valid date in YYYY-MM-DD format.';
        }

        if ($status === '') {
            $result['errors']['status'] = 'Status is required.';
        } elseif (! in_array($status, AttendanceRecordModel::STATUSES, true)) {
            $result['errors']['status'] = 'Unknown status. Use one of: ' . implode(', ', AttendanceRecordModel::STATUSES) . '.';
        }

        $minutes = $this->normalizeMinutes($row['minutes_late'] ?? null);

        if ($minutes === false) {
            $result['errors']['minutes_late'] = 'Minutes late must be a whole number between 0 and 1440.';
        } else {
            $result['minutes_late'] = $minutes;
        }

        if (mb_strlen($remarks) > 255) {
            $result['errors']['remarks'] = 'Remarks cannot exceed 255 characters.';
        }

        if ($result['employee_id'] !== null && $date !== '' && AttendanceService::isValidDate($date)) {
            $key = $result['employee_id'] . '|' . $date;

            if (isset($seenRows[$key])) {
                $result['errors']['attendance_date'] = 'Duplicate employee/date in this file (already on row ' . $seenRows[$key] . ').';
            } else {
                $seenRows[$key] = $line;
            }
        }

        if ($result['errors'] !== []) {
            $result['action'] = 'error';
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $fileWarnings
     *
     * @return array<string, mixed>
     */
    private function buildPreview(array $rows, array $fileWarnings, string $originalFilename): array
    {
        $errorRows   = 0;
        $createRows  = 0;
        $updateRows  = 0;
        $warnings    = 0;

        foreach ($rows as $row) {
            $warnings += count($row['warnings'] ?? []);

            if (($row['errors'] ?? []) !== []) {
                $errorRows++;

                continue;
            }

            if (($row['existing_id'] ?? null) !== null) {
                $updateRows++;
            } else {
                $createRows++;
            }
        }

        $validRows = count($rows) - $errorRows;

        return [
            'filename'     => mb_substr(basename($originalFilename), 0, 255),
            'generated_at' => date('Y-m-d H:i:s'),
            'rows'         => $rows,
            'file_warnings' => $fileWarnings,
            'summary'      => [
                'total'      => count($rows),
                'valid'      => $validRows,
                'error_rows' => $errorRows,
                'warnings'   => $warnings,
                'create'     => $createRows,
                'update'     => $updateRows,
            ],
        ];
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $header = strtolower(trim($header));
        $header = preg_replace('/[^a-z0-9]+/', '_', $header) ?? '';

        return trim($header, '_');
    }

    /**
     * @param array<mixed> $values
     */
    private function isBlankRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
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

    /**
     * Prefix spreadsheet formula starters so exported CSV cannot execute
     * formulas when opened in Excel or similar tools.
     */
    private function sanitizeCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $trimmed = ltrim($value, " \t\r\n");

        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * @return array{ok: false, errors: list<string>, preview: null}
     */
    private function failure(string $message): array
    {
        return ['ok' => false, 'errors' => [$message], 'preview' => null];
    }
}
