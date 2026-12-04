<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the payroll tax snapshot and tax override audit fields used by Phase 6.
 *
 * tax_override_reason already exists on payroll_items from the baseline
 * payroll migration; the remaining fields let the application prove which tax
 * rule set produced a snapshot and who overrode an item tax, and why.
 */
class AddTaxSnapshotsAndOverrides extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('payroll_items', [
            'tax_snapshot_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
                'after' => 'tax_override_reason',
            ],
            'tax_override_amount' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'null'       => true,
                'after'      => 'tax_snapshot_json',
            ],
            'tax_override_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'tax_override_amount',
            ],
            'tax_override_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'tax_override_by',
            ],
        ]);

        $forge = \Config\Database::forge();
        $forge->addKey('tax_override_by', false, false, 'fk_payroll_items_tax_override_by');
        $forge->addForeignKey(
            'tax_override_by',
            'users',
            'id',
            'SET NULL',
            'CASCADE',
            'fk_payroll_items_tax_override_by'
        );
        $forge->processIndexes('payroll_items');
    }

    public function down(): void
    {
        $forge = \Config\Database::forge();
        $forge->dropForeignKey('payroll_items', 'fk_payroll_items_tax_override_by');
        $forge->dropColumn('payroll_items', [
            'tax_snapshot_json',
            'tax_override_amount',
            'tax_override_by',
            'tax_override_at',
        ]);
    }
}
