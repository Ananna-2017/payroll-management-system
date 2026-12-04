<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Immutable snapshot lines attached to a payroll item.
 */
class PayrollItemLineModel extends Model
{
    public const TYPE_EARNING     = 'earning';
    public const TYPE_DEDUCTION   = 'deduction';
    public const TYPE_TAX         = 'tax';
    public const TYPE_ATTENDANCE  = 'attendance_deduction';
    public const TYPE_ADJUSTMENT  = 'adjustment';

    /**
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        self::TYPE_EARNING    => 'Earning',
        self::TYPE_DEDUCTION  => 'Deduction',
        self::TYPE_TAX        => 'Tax',
        self::TYPE_ATTENDANCE => 'Attendance deduction',
        self::TYPE_ADJUSTMENT => 'Adjustment',
    ];

    protected $table            = 'payroll_item_lines';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'payroll_item_id',
        'line_type',
        'component_code_snapshot',
        'component_name_snapshot',
        'amount',
        'taxable_snapshot',
        'calculation_details',
        'display_order',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    public static function label(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? ucfirst($type);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forItem(int $itemId): array
    {
        return $this->where('payroll_item_id', $itemId)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * @param list<int> $itemIds
     *
     * @return array<int, list<array<string, mixed>>> Keyed by payroll item id.
     */
    public function forItems(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $rows = $this->whereIn('payroll_item_id', $itemIds)
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row['payroll_item_id']][] = $row;
        }

        return $grouped;
    }
}
