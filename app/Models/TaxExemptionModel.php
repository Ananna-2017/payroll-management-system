<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Configurable exemption, threshold, rebate and cap rules.
 *
 * This is a generic rule engine: no legal Bangladesh tax values are stored in
 * code. The meanings of the supported rule types are documented on the tax
 * rule set screen and enforced by App\Services\Tax\TaxCalculator.
 */
class TaxExemptionModel extends Model
{
    public const TYPE_EXEMPTION = 'exemption';
    public const TYPE_REBATE    = 'rebate';
    public const TYPE_THRESHOLD = 'threshold';
    public const TYPE_CAP       = 'cap';

    public const TYPES = [
        self::TYPE_EXEMPTION,
        self::TYPE_REBATE,
        self::TYPE_THRESHOLD,
        self::TYPE_CAP,
    ];

    /**
     * @var array<string, string>
     */
    public const TYPE_LABELS = [
        self::TYPE_EXEMPTION => 'Exemption (reduces taxable income)',
        self::TYPE_REBATE    => 'Rebate (reduces calculated tax)',
        self::TYPE_THRESHOLD => 'Threshold (fixed tax-free amount)',
        self::TYPE_CAP       => 'Cap (maximum tax amount)',
    ];

    protected $table            = 'tax_exemptions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'tax_rule_set_id',
        'rule_code',
        'description',
        'rule_type',
        'amount',
        'percentage',
        'limit_amount',
        'rule_config',
    ];

    protected $useTimestamps = false;

    public static function typeLabel(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? ucfirst($type);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forSet(int $ruleSetId): array
    {
        return $this->where('tax_rule_set_id', $ruleSetId)
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    public function codeExists(int $ruleSetId, string $ruleCode, ?int $ignoreId = null): bool
    {
        $builder = $this->where('tax_rule_set_id', $ruleSetId)
            ->where('rule_code', $ruleCode);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function deleteForSet(int $ruleSetId): void
    {
        $this->where('tax_rule_set_id', $ruleSetId)->delete();
    }
}
