<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Leave type reference data.
 *
 * Types are deactivated rather than deleted so historical leave records keep
 * a valid label. Paid/unpaid is captured here and drives unpaid-leave
 * calculations in payroll.
 */
class LeaveTypeModel extends Model
{
    protected $table            = 'leave_types';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'name',
        'is_paid',
        'annual_entitlement_days',
        'is_active',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @return list<array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->orderBy('is_active', 'DESC')
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWithUsage(): array
    {
        return $this->select('leave_types.*, COUNT(lr.id) AS leave_record_count')
            ->join('leave_records lr', 'lr.leave_type_id = leave_types.id', 'left')
            ->groupBy('leave_types.id')
            ->orderBy('leave_types.is_active', 'DESC')
            ->orderBy('leave_types.name', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activeOptions(): array
    {
        return $this->select('id, name, is_paid, annual_entitlement_days')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    public function nameExists(string $name, ?int $ignoreId = null): bool
    {
        $builder = $this->where('name', $name);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }
}
