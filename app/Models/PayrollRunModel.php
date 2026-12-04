<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use CodeIgniter\Pager\Pager;

/**
 * Payroll run headers.
 *
 * Runs move draft -> calculated -> reviewed -> finalized -> published. Once a
 * run is finalized its items and lines are snapshots and must not change.
 */
class PayrollRunModel extends Model
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_CALCULATED = 'calculated';
    public const STATUS_REVIEWED  = 'reviewed';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REVERSED  = 'reversed';

    public const TYPE_REGULAR    = 'regular';
    public const TYPE_ADJUSTMENT = 'adjustment';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_CALCULATED,
        self::STATUS_REVIEWED,
        self::STATUS_FINALIZED,
        self::STATUS_PUBLISHED,
        self::STATUS_REVERSED,
    ];

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT      => 'Draft',
        self::STATUS_CALCULATED => 'Calculated',
        self::STATUS_REVIEWED   => 'Reviewed',
        self::STATUS_FINALIZED  => 'Finalized',
        self::STATUS_PUBLISHED  => 'Published',
        self::STATUS_REVERSED   => 'Reversed',
    ];

    /**
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        self::TYPE_REGULAR    => 'Regular',
        self::TYPE_ADJUSTMENT => 'Adjustment',
    ];

    /**
     * Statuses whose snapshot is final and must not be recalculated.
     *
     * @var list<string>
     */
    public const LOCKED_STATUSES = [
        self::STATUS_FINALIZED,
        self::STATUS_PUBLISHED,
        self::STATUS_REVERSED,
    ];

    protected $table            = 'payroll_runs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'payroll_period_id',
        'run_number',
        'run_type',
        'status',
        'tax_rule_set_id',
        'calculated_at',
        'reviewed_by',
        'reviewed_at',
        'finalized_by',
        'finalized_at',
        'published_at',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
        'warnings_json',
        'notes',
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

    public static function typeLabel(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? ucfirst($type);
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_DRAFT      => 'text-bg-secondary',
            self::STATUS_CALCULATED => 'text-bg-info',
            self::STATUS_REVIEWED   => 'text-bg-primary',
            self::STATUS_FINALIZED  => 'text-bg-success',
            self::STATUS_PUBLISHED  => 'text-bg-dark',
            self::STATUS_REVERSED   => 'text-bg-danger',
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

    public function findWithPeriod(int $id): ?array
    {
        return $this->select(
            'payroll_runs.*, pp.period_code, pp.period_start, pp.period_end,
            pp.attendance_cutoff_date, pp.status AS period_status,
            cu.full_name AS creator_name, ru.full_name AS reviewer_name,
            fu.full_name AS finalizer_name, xu.full_name AS reverser_name,
            trs.version_label AS tax_rule_version, trs.tax_year AS tax_rule_year,
            trs.status AS tax_rule_status, trs.is_placeholder AS tax_rule_placeholder',
        )
            ->join('payroll_periods pp', 'pp.id = payroll_runs.payroll_period_id')
            ->join('users cu', 'cu.id = payroll_runs.created_by', 'left')
            ->join('users ru', 'ru.id = payroll_runs.reviewed_by', 'left')
            ->join('users fu', 'fu.id = payroll_runs.finalized_by', 'left')
            ->join('users xu', 'xu.id = payroll_runs.reversed_by', 'left')
            ->join('tax_rule_sets trs', 'trs.id = payroll_runs.tax_rule_set_id', 'left')
            ->where('payroll_runs.id', $id)
            ->first();
    }

    public function existingForPeriod(int $periodId): ?array
    {
        return $this->where('payroll_period_id', $periodId)
            ->where('status !=', self::STATUS_REVERSED)
            ->orderBy('run_number', 'DESC')
            ->first();
    }

    /**
     * @param array{q: string, status: string|null, period_id: int|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, pager: Pager}
     */
    public function search(array $filters, int $perPage = 20): array
    {
        $this->select(
            "payroll_runs.*, pp.period_code, pp.period_start, pp.period_end,
            u.full_name AS creator_name, f.full_name AS finalizer_name,
            (SELECT COUNT(*) FROM payroll_items pi WHERE pi.payroll_run_id = payroll_runs.id) AS item_count,
            (SELECT COALESCE(SUM(pi.gross_earnings), 0) FROM payroll_items pi
                WHERE pi.payroll_run_id = payroll_runs.id) AS gross_total,
            (SELECT COALESCE(SUM(pi.total_deductions), 0) FROM payroll_items pi
                WHERE pi.payroll_run_id = payroll_runs.id) AS deduction_total,
            (SELECT COALESCE(SUM(pi.income_tax), 0) FROM payroll_items pi
                WHERE pi.payroll_run_id = payroll_runs.id) AS tax_total,
            (SELECT COALESCE(SUM(pi.net_salary), 0) FROM payroll_items pi
                WHERE pi.payroll_run_id = payroll_runs.id) AS net_total",
        )
            ->join('payroll_periods pp', 'pp.id = payroll_runs.payroll_period_id')
            ->join('users u', 'u.id = payroll_runs.created_by', 'left')
            ->join('users f', 'f.id = payroll_runs.finalized_by', 'left');

        if ($filters['q'] !== '') {
            $this->like('pp.period_code', $filters['q']);
        }

        if ($filters['status'] !== null) {
            $this->where('payroll_runs.status', $filters['status']);
        }

        if ($filters['period_id'] !== null) {
            $this->where('payroll_runs.payroll_period_id', $filters['period_id']);
        }

        $this->orderBy('pp.period_start', 'DESC')
            ->orderBy('payroll_runs.run_number', 'DESC');

        $items = $this->paginate($perPage);

        return [
            'items' => is_array($items) ? $items : [],
            'pager' => $this->pager,
        ];
    }

    /**
     * @return array{item_count: int, employee_count: int, gross_total: string, deduction_total: string, tax_total: string, net_total: string}
     */
    public function totals(int $runId): array
    {
        $row = $this->db->table('payroll_items')
            ->select('COUNT(*) AS item_count, COUNT(DISTINCT employee_id) AS employee_count,
                COALESCE(SUM(gross_earnings), 0) AS gross_total,
                COALESCE(SUM(total_deductions), 0) AS deduction_total,
                COALESCE(SUM(income_tax), 0) AS tax_total,
                COALESCE(SUM(net_salary), 0) AS net_total')
            ->where('payroll_run_id', $runId)
            ->get()
            ->getRowArray();

        return [
            'item_count'      => (int) ($row['item_count'] ?? 0),
            'employee_count'  => (int) ($row['employee_count'] ?? 0),
            'gross_total'     => (string) ($row['gross_total'] ?? '0.00'),
            'deduction_total' => (string) ($row['deduction_total'] ?? '0.00'),
            'tax_total'       => (string) ($row['tax_total'] ?? '0.00'),
            'net_total'       => (string) ($row['net_total'] ?? '0.00'),
        ];
    }
}
