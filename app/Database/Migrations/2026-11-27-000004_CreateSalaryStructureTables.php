<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Baseline migration: salary components and effective-dated structures.
 */
class CreateSalaryStructureTables extends Migration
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
            'component_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'component_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'component_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'calculation_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
            ],
            'taxable' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'is_recurring' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'display_order' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'default'    => 10,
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
        $this->forge->addUniqueKey('component_code');
        $this->forge->addKey(['component_type', 'is_active']);
        $this->forge->addKey('display_order');
        $this->forge->createTable('salary_components', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'employee_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'effective_from' => [
                'type' => 'DATE',
            ],
            'effective_to' => [
                'type' => 'DATE',
                'null' => true,
            ],
            'basic_salary' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'draft',
            ],
            'notes' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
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
        $this->forge->addKey('created_by');
        $this->forge->addKey(['employee_id', 'status']);
        $this->forge->addKey(['employee_id', 'effective_from', 'effective_to']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('employee_salary_structures', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'salary_structure_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'salary_component_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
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
            'calculation_base' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'taxable_override' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['salary_structure_id', 'salary_component_id'], 'uniq_structure_component');
        $this->forge->addKey('salary_component_id');
        $this->forge->addForeignKey('salary_structure_id', 'employee_salary_structures', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('salary_component_id', 'salary_components', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('employee_salary_structure_items', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('employee_salary_structure_items', true);
        $this->forge->dropTable('employee_salary_structures', true);
        $this->forge->dropTable('salary_components', true);
    }
}
