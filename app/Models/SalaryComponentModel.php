<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Configurable earning and deduction components.
 */
class SalaryComponentModel extends Model
{
    public const TYPE_EARNING   = 'earning';
    public const TYPE_DEDUCTION = 'deduction';

    public const TYPES = [
        self::TYPE_EARNING,
        self::TYPE_DEDUCTION,
    ];

    public const CALC_FIXED      = 'fixed';
    public const CALC_PERCENTAGE = 'percentage';

    public const CALCULATIONS = [
        self::CALC_FIXED,
        self::CALC_PERCENTAGE,
    ];

    protected $table            = 'salary_components';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'component_code',
        'component_name',
        'component_type',
        'calculation_type',
        'taxable',
        'is_recurring',
        'is_active',
        'display_order',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @return list<array<string, mixed>>
     */
    public function listWithUsage(): array
    {
        return $this->select(
            "salary_components.*,
            (
                SELECT COUNT(DISTINCT ess.id)
                FROM employee_salary_structure_items i
                JOIN employee_salary_structures ess ON ess.id = i.salary_structure_id
                WHERE i.salary_component_id = salary_components.id
                  AND ess.status IN ('draft', 'active')
            ) AS in_use_count",
        )
            ->orderBy('display_order', 'ASC')
            ->orderBy('component_name', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ordered(): array
    {
        return $this->orderBy('display_order', 'ASC')
            ->orderBy('component_name', 'ASC')
            ->findAll();
    }

    /**
     * Active components plus any inactive components already used by a draft
     * or active structure so existing drafts stay editable.
     *
     * @param list<int> $includeIds
     *
     * @return list<array<string, mixed>>
     */
    public function forEditor(array $includeIds = []): array
    {
        $this->groupStart()->where('is_active', 1);

        if ($includeIds !== []) {
            $this->orWhereIn('id', $includeIds);
        }

        return $this->groupEnd()
            ->orderBy('display_order', 'ASC')
            ->orderBy('component_name', 'ASC')
            ->findAll();
    }

    public function codeExists(string $code, ?int $ignoreId = null): bool
    {
        $builder = $this->where('component_code', $code);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function usedByAnyStructure(int $componentId): bool
    {
        return $this->db->table('employee_salary_structure_items')
            ->where('salary_component_id', $componentId)
            ->countAllResults() > 0;
    }

    /**
     * Used by a draft or active structure. Superseded history does not block
     * deactivation because payroll snapshots will preserve historic labels.
     */
    public function usedByNonSupersededStructure(int $componentId): bool
    {
        return $this->db->table('employee_salary_structure_items i')
            ->join('employee_salary_structures s', 's.id = i.salary_structure_id')
            ->where('i.salary_component_id', $componentId)
            ->whereIn('s.status', [
                SalaryStructureModel::STATUS_DRAFT,
                SalaryStructureModel::STATUS_ACTIVE,
            ])
            ->countAllResults() > 0;
    }
}
