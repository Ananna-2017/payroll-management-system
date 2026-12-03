<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Department reference data.
 */
class DepartmentModel extends Model
{
    protected $table            = 'departments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'department_code',
        'department_name',
        'is_active',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @return list<array<string, mixed>>
     */
    public function activeOptions(): array
    {
        return $this->select('id, department_code, department_name')
            ->where('is_active', 1)
            ->orderBy('department_name', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWithEmployeeCounts(): array
    {
        return $this->select('departments.*, COUNT(e.id) AS active_employee_count')
            ->join('employees e', "e.department_id = departments.id AND e.employment_status = 'active'", 'left')
            ->groupBy('departments.id')
            ->orderBy('departments.department_name', 'ASC')
            ->findAll();
    }

    public function nameExists(string $name, ?int $ignoreId = null): bool
    {
        $builder = $this->where('department_name', $name);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function codeExists(string $code, ?int $ignoreId = null): bool
    {
        $builder = $this->where('department_code', $code);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function activeEmployeeCount(int $departmentId): int
    {
        return $this->db->table('employees')
            ->where('department_id', $departmentId)
            ->where('employment_status', 'active')
            ->countAllResults();
    }
}
