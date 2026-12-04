<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use CodeIgniter\Pager\Pager;

/**
 * Monthly payroll periods.
 *
 * A period defines the calculation window and attendance cutoff. Periods stay
 * open until a run is finalized, at which point the period is closed.
 */
class PayrollPeriodModel extends Model
{
    public const STATUS_OPEN   = 'open';
    public const STATUS_CLOSED = 'closed';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_CLOSED,
    ];

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_OPEN   => 'Open',
        self::STATUS_CLOSED => 'Closed',
    ];

    protected $table            = 'payroll_periods';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'period_code',
        'period_start',
        'period_end',
        'attendance_cutoff_date',
        'status',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst($status);
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_OPEN   => 'text-bg-success',
            self::STATUS_CLOSED => 'text-bg-secondary',
            default             => 'text-bg-light',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::STATUS_LABELS;
    }

    public function codeExists(string $code, ?int $ignoreId = null): bool
    {
        $builder = $this->where('period_code', $code);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function openPeriods(): array
    {
        return $this->where('status', self::STATUS_OPEN)
            ->orderBy('period_start', 'DESC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->orderBy('period_start', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    public function overlaps(string $start, string $end, ?int $ignoreId = null): bool
    {
        $builder = $this->where('period_start <=', $end)
            ->where('period_end >=', $start);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * @param array{q: string, status: string|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, pager: Pager}
     */
    public function search(array $filters, int $perPage = 20): array
    {
        $this->select(
            "payroll_periods.*, u.full_name AS creator_name,
            (SELECT COUNT(*) FROM payroll_runs pr WHERE pr.payroll_period_id = payroll_periods.id) AS run_count,
            (SELECT COUNT(*) FROM payroll_runs pr
                WHERE pr.payroll_period_id = payroll_periods.id
                  AND pr.status IN ('finalized', 'published')) AS finalized_run_count,
            (SELECT pr.id FROM payroll_runs pr
                WHERE pr.payroll_period_id = payroll_periods.id
                  AND pr.status != 'reversed'
                ORDER BY pr.run_number DESC LIMIT 1) AS latest_run_id,
            (SELECT pr.status FROM payroll_runs pr
                WHERE pr.payroll_period_id = payroll_periods.id
                  AND pr.status != 'reversed'
                ORDER BY pr.run_number DESC LIMIT 1) AS latest_run_status",
        )
            ->join('users u', 'u.id = payroll_periods.created_by', 'left');

        if ($filters['q'] !== '') {
            $this->like('payroll_periods.period_code', $filters['q']);
        }

        if ($filters['status'] !== null) {
            $this->where('payroll_periods.status', $filters['status']);
        }

        $this->orderBy('payroll_periods.period_start', 'DESC')
            ->orderBy('payroll_periods.id', 'DESC');

        $items = $this->paginate($perPage);

        return [
            'items' => is_array($items) ? $items : [],
            'pager' => $this->pager,
        ];
    }
}
