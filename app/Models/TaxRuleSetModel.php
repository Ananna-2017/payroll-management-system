<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Versioned, effective-dated tax rule sets.
 *
 * Only an active rule set is used by payroll. Draft sets are editable, active
 * sets are immutable snapshots that may only be archived, and archived sets
 * remain available for audit history.
 */
class TaxRuleSetModel extends Model
{
    public const STATUS_DRAFT    = 'draft';
    public const STATUS_ACTIVE   = 'active';
    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ACTIVE,
        self::STATUS_ARCHIVED,
    ];

    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT    => 'Draft',
        self::STATUS_ACTIVE   => 'Active',
        self::STATUS_ARCHIVED => 'Archived',
    ];

    public const COUNTRY_DEFAULT = 'BD';

    protected $table            = 'tax_rule_sets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'country_code',
        'tax_year',
        'effective_from',
        'effective_to',
        'version_label',
        'status',
        'is_placeholder',
        'notes',
        'approved_by',
        'approved_at',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public static function label(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst($status);
    }

    public static function badgeClass(string $status): string
    {
        return match ($status) {
            self::STATUS_DRAFT    => 'text-bg-secondary',
            self::STATUS_ACTIVE   => 'text-bg-success',
            self::STATUS_ARCHIVED => 'text-bg-dark',
            default               => 'text-bg-light',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::STATUS_LABELS;
    }

    /**
     * @param array{q: string, status: string|null} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $filters): array
    {
        $this->select(
            "tax_rule_sets.*, cu.full_name AS creator_name, au.full_name AS approver_name,
            (SELECT COUNT(*) FROM tax_slabs ts WHERE ts.tax_rule_set_id = tax_rule_sets.id) AS slab_count,
            (SELECT COUNT(*) FROM tax_exemptions te WHERE te.tax_rule_set_id = tax_rule_sets.id) AS exemption_count",
        )
            ->join('users cu', 'cu.id = tax_rule_sets.created_by', 'left')
            ->join('users au', 'au.id = tax_rule_sets.approved_by', 'left');

        if ($filters['q'] !== '') {
            $this->groupStart()
                ->like('tax_rule_sets.tax_year', $filters['q'])
                ->orLike('tax_rule_sets.version_label', $filters['q'])
                ->orLike('tax_rule_sets.notes', $filters['q'])
                ->groupEnd();
        }

        if ($filters['status'] !== null) {
            $this->where('tax_rule_sets.status', $filters['status']);
        }

        return $this->orderBy('tax_rule_sets.effective_from', 'DESC')
            ->orderBy('tax_rule_sets.id', 'DESC')
            ->findAll();
    }

    public function findDetailed(int $id): ?array
    {
        return $this->select(
            'tax_rule_sets.*, cu.full_name AS creator_name, au.full_name AS approver_name',
        )
            ->join('users cu', 'cu.id = tax_rule_sets.created_by', 'left')
            ->join('users au', 'au.id = tax_rule_sets.approved_by', 'left')
            ->where('tax_rule_sets.id', $id)
            ->first();
    }

    /**
     * Active rule sets that cover any part of the supplied payroll period.
     *
     * @return list<array<string, mixed>>
     */
    public function activeForPeriod(string $start, string $end): array
    {
        return $this->where('status', self::STATUS_ACTIVE)
            ->where('effective_from <=', $end)
            ->groupStart()
                ->where('effective_to', null)
                ->orWhere('effective_to >=', $start)
            ->groupEnd()
            ->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }

    public function activeOverlaps(string $from, ?string $to, ?int $ignoreId = null): bool
    {
        $builder = $this->where('status', self::STATUS_ACTIVE)
            ->where('effective_from <=', $to ?? '9999-12-31')
            ->groupStart()
                ->where('effective_to', null)
                ->orWhere('effective_to >=', $from)
            ->groupEnd();

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    public function versionExists(string $taxYear, string $versionLabel, ?int $ignoreId = null): bool
    {
        $builder = $this->where('tax_year', $taxYear)
            ->where('version_label', $versionLabel);

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }
}
