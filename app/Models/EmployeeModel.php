<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use CodeIgniter\Pager\Pager;

/**
 * Employee master records.
 *
 * Employees are never hard-deleted: employment_status and exit_date preserve
 * history for payroll and reports.
 */
class EmployeeModel extends Model
{
    public const STATUS_ACTIVE   = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_RESIGNED = 'resigned';
    public const STATUS_TERMINATED = 'terminated';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_INACTIVE,
        self::STATUS_RESIGNED,
        self::STATUS_TERMINATED,
    ];

    protected $table            = 'employees';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'employee_code',
        'first_name',
        'last_name',
        'email',
        'phone',
        'address',
        'department_id',
        'designation_id',
        'joining_date',
        'employment_status',
        'exit_date',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @param array{q: string, department_id: int|null, status: string|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, pager: Pager}
     */
    public function search(array $filters, string $sort, string $direction, int $perPage = 15): array
    {
        $this->select('employees.*, d.department_name, d.department_code, g.designation_name')
            ->join('departments d', 'd.id = employees.department_id', 'left')
            ->join('designations g', 'g.id = employees.designation_id', 'left');

        if ($filters['q'] !== '') {
            $this->groupStart()
                ->like('employees.employee_code', $filters['q'])
                ->orLike('employees.first_name', $filters['q'])
                ->orLike('employees.last_name', $filters['q'])
                ->orLike('employees.email', $filters['q'])
                ->groupEnd();
        }

        if ($filters['department_id'] !== null) {
            $this->where('employees.department_id', $filters['department_id']);
        }

        if ($filters['status'] !== null) {
            $this->where('employees.employment_status', $filters['status']);
        }

        $this->orderBy($sort, strtoupper($direction));

        $items = $this->paginate($perPage);

        return [
            'items' => is_array($items) ? $items : [],
            'pager' => $this->pager,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findWithRelations(int $id): ?array
    {
        return $this->select('employees.*, d.department_name, d.department_code, g.designation_name')
            ->join('departments d', 'd.id = employees.department_id', 'left')
            ->join('designations g', 'g.id = employees.designation_id', 'left')
            ->where('employees.id', $id)
            ->first();
    }

    public function codeExists(string $code, ?int $ignoreId = null): bool
    {
        $builder = $this->where('employee_code', $code);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function emailExists(string $email, ?int $ignoreId = null): bool
    {
        $builder = $this->where('email', $email);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function activeCount(): int
    {
        return $this->where('employment_status', self::STATUS_ACTIVE)->countAllResults();
    }
}
