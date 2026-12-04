<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Effective-dated employee salary structures.
 *
 * Drafts may be edited. Active structures are immutable; activating a newer
 * structure supersedes the previous one so history stays intact.
 */
class SalaryStructureModel extends Model
{
    public const STATUS_DRAFT      = 'draft';
    public const STATUS_ACTIVE     = 'active';
    public const STATUS_SUPERSEDED = 'superseded';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ACTIVE,
        self::STATUS_SUPERSEDED,
    ];

    protected $table            = 'employee_salary_structures';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'employee_id',
        'effective_from',
        'effective_to',
        'basic_salary',
        'status',
        'notes',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @return list<array<string, mixed>>
     */
    public function forEmployee(int $employeeId): array
    {
        return $this->where('employee_id', $employeeId)
            ->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findWithEmployee(int $id): ?array
    {
        return $this->select(
            'employee_salary_structures.*,
            e.employee_code, e.first_name, e.last_name, e.employment_status,
            d.department_name, g.designation_name',
        )
            ->join('employees e', 'e.id = employee_salary_structures.employee_id')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->join('designations g', 'g.id = e.designation_id', 'left')
            ->where('employee_salary_structures.id', $id)
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function nonDraftForEmployee(int $employeeId, ?int $excludeId = null): array
    {
        $builder = $this->where('employee_id', $employeeId)
            ->whereIn('status', [self::STATUS_ACTIVE, self::STATUS_SUPERSEDED]);

        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        return $builder->orderBy('effective_from', 'ASC')->findAll();
    }

    /**
     * @param list<int> $employeeIds
     *
     * @return list<array<string, mixed>>
     */
    public function activeForEmployees(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return $this->whereIn('employee_id', $employeeIds)
            ->where('status', self::STATUS_ACTIVE)
            ->orderBy('employee_id', 'ASC')
            ->findAll();
    }

    /**
     * Structures in force during a payroll period, including superseded
     * history. Drafts are excluded because they are not approved terms.
     *
     * @param list<int> $employeeIds
     *
     * @return list<array<string, mixed>>
     */
    public function effectiveForPeriod(string $start, string $end, array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        return $this->whereIn('employee_id', $employeeIds)
            ->whereIn('status', [self::STATUS_ACTIVE, self::STATUS_SUPERSEDED])
            ->where('effective_from <=', $end)
            ->groupStart()
                ->where('effective_to', null)
                ->orWhere('effective_to >=', $start)
            ->groupEnd()
            ->orderBy('employee_id', 'ASC')
            ->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }
}
