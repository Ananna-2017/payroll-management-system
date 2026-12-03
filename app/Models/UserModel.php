<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * User accounts. Password hashes are never exposed by the auth service.
 */
class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'employee_id',
        'username',
        'email',
        'full_name',
        'password_hash',
        'is_active',
        'last_login_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'username'  => 'required|min_length[3]|max_length[60]',
        'email'     => 'required|valid_email|max_length[150]',
        'full_name' => 'required|max_length[150]',
        'is_active' => 'permit_empty|in_list[0,1]',
    ];

    protected $validationMessages = [
        'username' => [
            'required' => 'A username is required.',
        ],
        'email' => [
            'valid_email' => 'Enter a valid email address.',
        ],
    ];

    /**
     * Find an active user by username or email.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByLogin(string $login): ?array
    {
        return $this->where('is_active', 1)
            ->groupStart()
            ->where('username', $login)
            ->orWhere('email', $login)
            ->groupEnd()
            ->first();
    }

    /**
     * @return list<string>
     */
    public function getRoleNames(int $userId): array
    {
        $rows = $this->db->table('roles r')
            ->select('r.name')
            ->join('user_roles ur', 'ur.role_id = r.id')
            ->where('ur.user_id', $userId)
            ->orderBy('r.name', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): string => (string) $row['name'], $rows);
    }

    /**
     * @return list<string>
     */
    public function getPermissionCodes(int $userId): array
    {
        $rows = $this->db->table('permissions p')
            ->select('p.code')
            ->distinct()
            ->join('role_permissions rp', 'rp.permission_id = p.id')
            ->join('user_roles ur', 'ur.role_id = rp.role_id')
            ->where('ur.user_id', $userId)
            ->orderBy('p.code', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): string => (string) $row['code'], $rows);
    }
}
