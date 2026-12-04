<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeds a single draft placeholder tax rule set.
 *
 * It is deliberately NOT active and contains no slabs or exemptions. No legal
 * Bangladesh tax values are invented here. An authorized reviewer must add and
 * activate a rule set before payroll can apply income tax.
 */
class TaxRuleSetSeeder extends Seeder
{
    private const VERSION_LABEL = 'PLACEHOLDER - NOT FOR PRODUCTION';

    public function run(): void
    {
        $existing = $this->db->table('tax_rule_sets')
            ->where('version_label', self::VERSION_LABEL)
            ->countAllResults();

        if ($existing > 0) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        $this->db->table('tax_rule_sets')->insert([
            'country_code'   => 'BD',
            'tax_year'       => 'Unreviewed',
            'effective_from' => '2000-01-01',
            'effective_to'   => null,
            'version_label'  => self::VERSION_LABEL,
            'status'         => 'draft',
            'is_placeholder' => 1,
            'notes'          => 'Placeholder only. Contains no slabs. Add reviewed rule sets and activate them before payroll tax is calculated.',
            'approved_by'    => null,
            'approved_at'    => null,
            'created_by'     => null,
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
    }
}
