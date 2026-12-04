<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Progressive tax slabs for a tax rule set.
 */
class TaxSlabModel extends Model
{
    protected $table            = 'tax_slabs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'tax_rule_set_id',
        'lower_limit',
        'upper_limit',
        'rate_percent',
        'display_order',
    ];

    protected $useTimestamps = false;

    /**
     * @return list<array<string, mixed>>
     */
    public function forSet(int $ruleSetId): array
    {
        return $this->where('tax_rule_set_id', $ruleSetId)
            ->orderBy('lower_limit', 'ASC')
            ->orderBy('display_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    public function maxDisplayOrder(int $ruleSetId): int
    {
        $row = $this->selectMax('display_order', 'max_order')
            ->where('tax_rule_set_id', $ruleSetId)
            ->first();

        return (int) ($row['max_order'] ?? 0);
    }

    public function deleteForSet(int $ruleSetId): void
    {
        $this->where('tax_rule_set_id', $ruleSetId)->delete();
    }
}
