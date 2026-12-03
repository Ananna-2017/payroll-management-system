<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Append-only audit log. Application code must never update or delete rows.
 */
class AuditLogModel extends Model
{
    protected $table            = 'audit_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'user_id',
        'event_code',
        'target_type',
        'target_id',
        'description',
        'before_data',
        'after_data',
        'reason',
        'ip_address',
        'created_at',
    ];

    protected $useTimestamps = false;

    public function record(array $data): int
    {
        return (int) $this->insert($data, true);
    }
}
