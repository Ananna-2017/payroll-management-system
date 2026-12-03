<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Single-row company settings for the MVP.
 */
class CompanySettingModel extends Model
{
    protected $table            = 'company_settings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'company_name',
        'address',
        'phone',
        'email',
        'logo_path',
        'currency_code',
        'timezone',
        'payroll_day_policy',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}
