<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use CodeIgniter\Pager\Pager;

/**
 * Employee leave requests and review workflow.
 *
 * Records move through pending -> approved or rejected, and pending or
 * approved records may be cancelled. Approved records are the source of truth
 * for leave and unpaid-leave calculations; attendance rows are a projection.
 */
class LeaveRecordModel extends Model
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_PENDING   => 'Pending',
        self::STATUS_APPROVED  => 'Approved',
        self::STATUS_REJECTED  => 'Rejected',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    protected $table            = 'leave_records';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'days_requested',
        'status',
        'reason',
        'review_notes',
        'created_by',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_APPROVED  => 'text-bg-success',
            self::STATUS_PENDING   => 'text-bg-warning',
            self::STATUS_REJECTED  => 'text-bg-danger',
            self::STATUS_CANCELLED => 'text-bg-secondary',
            default                => 'text-bg-light',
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
     * @param array{q: string, status: string|null, leave_type_id: int|null, department_id: int|null, employee_id: int|null, from: string|null, to: string|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, pager: Pager}
     */
    public function search(array $filters, int $perPage = 20): array
    {
        $this->select(
            'leave_records.*, '
            . 'e.employee_code, e.first_name, e.last_name, e.employment_status, '
            . 'd.department_name, g.designation_name, '
            . 'lt.name AS leave_type_name, lt.is_paid, '
            . 'ru.full_name AS reviewer_name',
        )
            ->join('employees e', 'e.id = leave_records.employee_id')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->join('designations g', 'g.id = e.designation_id', 'left')
            ->join('leave_types lt', 'lt.id = leave_records.leave_type_id')
            ->join('users ru', 'ru.id = leave_records.reviewed_by', 'left');

        if ($filters['q'] !== '') {
            $this->groupStart()
                ->like('e.employee_code', $filters['q'])
                ->orLike('e.first_name', $filters['q'])
                ->orLike('e.last_name', $filters['q'])
                ->orLike('e.email', $filters['q'])
                ->orLike('lt.name', $filters['q'])
                ->groupEnd();
        }

        if ($filters['status'] !== null) {
            $this->where('leave_records.status', $filters['status']);
        }

        if ($filters['leave_type_id'] !== null) {
            $this->where('leave_records.leave_type_id', $filters['leave_type_id']);
        }

        if ($filters['department_id'] !== null) {
            $this->where('e.department_id', $filters['department_id']);
        }

        if ($filters['employee_id'] !== null) {
            $this->where('leave_records.employee_id', $filters['employee_id']);
        }

        if ($filters['from'] !== null) {
            $this->where('leave_records.end_date >=', $filters['from']);
        }

        if ($filters['to'] !== null) {
            $this->where('leave_records.start_date <=', $filters['to']);
        }

        $this->orderBy('leave_records.start_date', 'DESC')
            ->orderBy('leave_records.id', 'DESC');

        $items = $this->paginate($perPage);

        return [
            'items' => is_array($items) ? $items : [],
            'pager' => $this->pager,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forEmployee(int $employeeId): array
    {
        return $this->select('leave_records.*, lt.name AS leave_type_name, lt.is_paid')
            ->join('leave_types lt', 'lt.id = leave_records.leave_type_id')
            ->where('leave_records.employee_id', $employeeId)
            ->orderBy('leave_records.start_date', 'DESC')
            ->orderBy('leave_records.id', 'DESC')
            ->findAll();
    }

    /**
     * Pending and approved leave that overlaps the supplied range.
     *
     * @return list<array<string, mixed>>
     */
    public function overlappingForEmployee(int $employeeId, string $start, string $end, ?int $ignoreId = null): array
    {
        $builder = $this->where('employee_id', $employeeId)
            ->whereIn('status', [self::STATUS_PENDING, self::STATUS_APPROVED])
            ->where('start_date <=', $end)
            ->where('end_date >=', $start);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->orderBy('start_date', 'ASC')->findAll();
    }

    /**
     * Approved leave overlapping a period, with type paid/unpaid metadata.
     *
     * @param list<int> $employeeIds
     *
     * @return list<array<string, mixed>>
     */
    public function approvedOverlapping(string $start, string $end, array $employeeIds = []): array
    {
        $builder = $this->select('leave_records.*, lt.name AS leave_type_name, lt.is_paid')
            ->join('leave_types lt', 'lt.id = leave_records.leave_type_id')
            ->where('leave_records.status', self::STATUS_APPROVED)
            ->where('leave_records.start_date <=', $end)
            ->where('leave_records.end_date >=', $start);

        if ($employeeIds !== []) {
            $builder->whereIn('leave_records.employee_id', $employeeIds);
        }

        return $builder->orderBy('leave_records.start_date', 'ASC')->findAll();
    }

    /**
     * Approved leave days by employee and type for records that start in a
     * calendar year. Balances are derived, never stored in leave_balances.
     *
     * @param list<int> $employeeIds
     *
     * @return array<int, array<int, float>> employee_id => leave_type_id => used days
     */
    public function approvedUsedByTypeForYear(int $year, array $employeeIds = []): array
    {
        $builder = $this->select('employee_id, leave_type_id, SUM(days_requested) AS used_days')
            ->where('status', self::STATUS_APPROVED)
            ->where('start_date >=', $year . '-01-01')
            ->where('start_date <=', $year . '-12-31')
            ->groupBy(['employee_id', 'leave_type_id']);

        if ($employeeIds !== []) {
            $builder->whereIn('employee_id', $employeeIds);
        }

        $rows = $builder->findAll();
        $used = [];

        foreach ($rows as $row) {
            $used[(int) $row['employee_id']][(int) $row['leave_type_id']] = (float) $row['used_days'];
        }

        return $used;
    }
}
