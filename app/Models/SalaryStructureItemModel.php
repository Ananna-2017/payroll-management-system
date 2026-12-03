<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Component lines attached to an employee salary structure.
 */
class SalaryStructureItemModel extends Model
{
    protected $table            = 'employee_salary_structure_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'salary_structure_id',
        'salary_component_id',
        'amount',
        'percentage',
        'calculation_base',
        'taxable_override',
    ];

    protected $useTimestamps = false;

    /**
     * @return list<array<string, mixed>>
     */
    public function forStructure(int $structureId): array
    {
        return $this->select(
            'employee_salary_structure_items.*,
            c.component_code, c.component_name, c.component_type,
            c.calculation_type, c.taxable, c.display_order',
        )
            ->join('salary_components c', 'c.id = employee_salary_structure_items.salary_component_id')
            ->where('salary_structure_id', $structureId)
            ->orderBy('c.display_order', 'ASC')
            ->orderBy('c.component_name', 'ASC')
            ->findAll();
    }

    /**
     * @param list<int> $structureIds
     *
     * @return array<int, list<array<string, mixed>>> Keyed by structure id.
     */
    public function forStructures(array $structureIds): array
    {
        if ($structureIds === []) {
            return [];
        }

        $rows = $this->select(
            'employee_salary_structure_items.*,
            c.component_code, c.component_name, c.component_type,
            c.calculation_type, c.taxable, c.display_order',
        )
            ->join('salary_components c', 'c.id = employee_salary_structure_items.salary_component_id')
            ->whereIn('salary_structure_id', $structureIds)
            ->orderBy('c.display_order', 'ASC')
            ->orderBy('c.component_name', 'ASC')
            ->findAll();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row['salary_structure_id']][] = $row;
        }

        return $grouped;
    }

    public function deleteForStructure(int $structureId): void
    {
        $this->where('salary_structure_id', $structureId)->delete();
    }
}
