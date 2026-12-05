<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use CodeIgniter\Pager\Pager;

/**
 * Per-employee payroll snapshots for one run.
 *
 * Employee, department, designation and salary values are copied into the item
 * so later edits to live records cannot change a finalized payroll.
 */
class PayrollItemModel extends Model
{
    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PAID   = 'paid';

    /**
     * @var list<string>
     */
    public const PAYMENT_STATUSES = [
        self::PAYMENT_UNPAID,
        self::PAYMENT_PAID,
    ];

    /**
     * @var array<string, string>
     */
    public const PAYMENT_LABELS = [
        self::PAYMENT_UNPAID => 'Unpaid',
        self::PAYMENT_PAID   => 'Paid',
    ];

    protected $table            = 'payroll_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'payroll_run_id',
        'employee_id',
        'salary_structure_id',
        'attendance_days',
        'paid_days',
        'unpaid_days',
        'basic_salary_snapshot',
        'gross_earnings',
        'total_deductions',
        'income_tax',
        'net_salary',
        'employee_code_snapshot',
        'employee_name_snapshot',
        'department_snapshot',
        'designation_snapshot',
        'tax_snapshot_json',
        'tax_override_reason',
        'tax_override_amount',
        'tax_override_by',
        'tax_override_at',
        'warnings_json',
        'payment_status',
        'payment_date',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public static function paymentLabel(string $status): string
    {
        return self::PAYMENT_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function paymentBadgeClass(string $status): string
    {
        return match ($status) {
            self::PAYMENT_PAID   => 'text-bg-success',
            self::PAYMENT_UNPAID => 'text-bg-secondary',
            default              => 'text-bg-light',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function paymentOptions(): array
    {
        return self::PAYMENT_LABELS;
    }

    /**
     * @param array{q: string, department: string|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, pager: Pager}
     */
    public function searchForRun(int $runId, array $filters, int $perPage = 25): array
    {
        $this->where('payroll_run_id', $runId);

        if ($filters['q'] !== '') {
            $this->groupStart()
                ->like('employee_code_snapshot', $filters['q'])
                ->orLike('employee_name_snapshot', $filters['q'])
                ->groupEnd();
        }

        if ($filters['department'] !== null) {
            $this->where('department_snapshot', $filters['department']);
        }

        $this->orderBy('employee_code_snapshot', 'ASC');

        $items = $this->paginate($perPage);

        return [
            'items' => is_array($items) ? $items : [],
            'pager' => $this->pager,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forRun(int $runId): array
    {
        return $this->where('payroll_run_id', $runId)
            ->orderBy('employee_code_snapshot', 'ASC')
            ->findAll();
    }

    /**
     * @return list<string>
     */
    public function departmentsForRun(int $runId): array
    {
        $rows = $this->select('department_snapshot')
            ->where('payroll_run_id', $runId)
            ->where('department_snapshot IS NOT NULL', null, false)
            ->distinct()
            ->orderBy('department_snapshot', 'ASC')
            ->findAll();

        return array_values(array_map(
            static fn (array $row): string => (string) $row['department_snapshot'],
            $rows,
        ));
    }

    public function deleteForRun(int $runId): void
    {
        $this->where('payroll_run_id', $runId)->delete();
    }
}
