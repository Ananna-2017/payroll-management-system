<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Designation reference data.
 */
class DesignationModel extends Model
{
    protected $table            = 'designations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'designation_name',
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
        return $this->select('id, designation_name')
            ->where('is_active', 1)
            ->orderBy('designation_name', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listWithEmployeeCounts(): array
    {
        return $this->select('designations.*, COUNT(e.id) AS active_employee_count')
            ->join('employees e', "e.designation_id = designations.id AND e.employment_status = 'active'", 'left')
            ->groupBy('designations.id')
            ->orderBy('designations.designation_name', 'ASC')
            ->findAll();
    }

    public function nameExists(string $name, ?int $ignoreId = null): bool
    {
        $builder = $this->where('designation_name', $name);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function activeEmployeeCount(int $designationId): int
    {
        return $this->db->table('employees')
            ->where('designation_id', $designationId)
            ->where('employment_status', 'active')
            ->countAllResults();
    }
}
