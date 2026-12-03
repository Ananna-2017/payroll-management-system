<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Baseline migration: versioned tax rule sets, slabs and exemptions.
 */
class CreateTaxRuleTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'country_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
                'default'    => 'BD',
            ],
            'tax_year' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'effective_from' => [
                'type' => 'DATE',
            ],
            'effective_to' => [
                'type' => 'DATE',
                'null' => true,
            ],
            'version_label' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'draft',
            ],
            'is_placeholder' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'notes' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
            ],
            'approved_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'approved_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'created_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('approved_by');
        $this->forge->addKey('created_by');
        $this->forge->addKey(['country_code', 'status', 'effective_from']);
        $this->forge->addForeignKey('approved_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tax_rule_sets', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'tax_rule_set_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'lower_limit' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
            ],
            'upper_limit' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'null'       => true,
            ],
            'rate_percent' => [
                'type'       => 'DECIMAL',
                'constraint' => '7,4',
            ],
            'display_order' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 1,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tax_rule_set_id', 'display_order']);
        $this->forge->addForeignKey('tax_rule_set_id', 'tax_rule_sets', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tax_slabs', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'tax_rule_set_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'rule_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
            ],
            'description' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'rule_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'amount' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'null'       => true,
            ],
            'percentage' => [
                'type'       => 'DECIMAL',
                'constraint' => '7,4',
                'null'       => true,
            ],
            'limit_amount' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
                'null'       => true,
            ],
            'rule_config' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tax_rule_set_id', 'rule_code'], 'uniq_tax_rule_code');
        $this->forge->addForeignKey('tax_rule_set_id', 'tax_rule_sets', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tax_exemptions', true);

        // payroll_runs.tax_rule_set_id references tax_rule_sets, created above.
        $forge = \Config\Database::forge();
        $forge->addForeignKey(
            'tax_rule_set_id',
            'tax_rule_sets',
            'id',
            'CASCADE',
            'SET NULL',
            'fk_payroll_runs_tax_rule_set'
        );
        $forge->processIndexes('payroll_runs');
    }

    public function down(): void
    {
        $forge = \Config\Database::forge();
        $forge->dropForeignKey('payroll_runs', 'fk_payroll_runs_tax_rule_set');
        $this->forge->dropTable('tax_exemptions', true);
        $this->forge->dropTable('tax_slabs', true);
        $this->forge->dropTable('tax_rule_sets', true);
    }
}
