<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Daily attendance records.
 *
 * A record is unique per employee and date. Attendance is corrected by
 * updating the existing row, never by inserting a duplicate.
 */
class AttendanceRecordModel extends Model
{
    public const STATUS_PRESENT    = 'present';
    public const STATUS_ABSENT     = 'absent';
    public const STATUS_LATE       = 'late';
    public const STATUS_HALF_DAY   = 'half_day';
    public const STATUS_HOLIDAY    = 'holiday';
    public const STATUS_WEEKLY_OFF = 'weekly_off';
    public const STATUS_LEAVE      = 'leave';

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_PRESENT    => 'Present',
        self::STATUS_ABSENT     => 'Absent',
        self::STATUS_LATE       => 'Late',
        self::STATUS_HALF_DAY   => 'Half day',
        self::STATUS_HOLIDAY    => 'Holiday',
        self::STATUS_WEEKLY_OFF => 'Weekly off',
        self::STATUS_LEAVE      => 'Leave',
    ];

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_PRESENT,
        self::STATUS_ABSENT,
        self::STATUS_LATE,
        self::STATUS_HALF_DAY,
        self::STATUS_HOLIDAY,
        self::STATUS_WEEKLY_OFF,
        self::STATUS_LEAVE,
    ];

    public const SOURCE_MANUAL        = 'manual';
    public const SOURCE_CSV_IMPORT    = 'csv_import';
    public const SOURCE_LEAVE         = 'leave';

    protected $table            = 'attendance_records';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'employee_id',
        'attendance_date',
        'status',
        'minutes_late',
        'remarks',
        'source',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function shortCode(string $status): string
    {
        return match ($status) {
            self::STATUS_PRESENT    => 'P',
            self::STATUS_ABSENT     => 'A',
            self::STATUS_LATE       => 'L',
            self::STATUS_HALF_DAY   => 'HD',
            self::STATUS_HOLIDAY    => 'H',
            self::STATUS_WEEKLY_OFF => 'WO',
            self::STATUS_LEAVE      => 'LV',
            default                 => '?',
        };
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_PRESENT    => 'text-bg-success',
            self::STATUS_ABSENT     => 'text-bg-danger',
            self::STATUS_LATE       => 'text-bg-warning',
            self::STATUS_HALF_DAY   => 'text-bg-info',
            self::STATUS_HOLIDAY    => 'text-bg-primary',
            self::STATUS_WEEKLY_OFF => 'text-bg-secondary',
            self::STATUS_LEAVE      => 'text-bg-dark',
            default                 => 'text-bg-light',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::STATUS_LABELS;
    }

    /**
     * @param list<int> $employeeIds
     *
     * @return list<array<string, mixed>>
     */
    public function forDate(string $date, array $employeeIds = []): array
    {
        $builder = $this->where('attendance_date', $date);

        if ($employeeIds !== []) {
            $builder->whereIn('employee_id', $employeeIds);
        }

        return $builder->orderBy('employee_id', 'ASC')->findAll();
    }

    /**
     * @param list<int> $employeeIds
     *
     * @return list<array<string, mixed>>
     */
    public function forRange(string $start, string $end, array $employeeIds = []): array
    {
        $builder = $this->where('attendance_date >=', $start)
            ->where('attendance_date <=', $end);

        if ($employeeIds !== []) {
            $builder->whereIn('employee_id', $employeeIds);
        }

        return $builder->orderBy('attendance_date', 'ASC')->findAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForEmployeeDate(int $employeeId, string $date): ?array
    {
        return $this->where('employee_id', $employeeId)
            ->where('attendance_date', $date)
            ->first();
    }
}
