<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Baseline migration: reference data and employees.
 */
class CreateReferenceAndEmployeeTables extends Migration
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
            'department_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'department_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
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
        $this->forge->addUniqueKey('department_name');
        $this->forge->addUniqueKey('department_code');
        $this->forge->addKey('is_active');
        $this->forge->createTable('departments', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'designation_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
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
        $this->forge->addUniqueKey('designation_name');
        $this->forge->addKey('is_active');
        $this->forge->createTable('designations', true);

        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'employee_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'first_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
            ],
            'last_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
                'null'       => true,
            ],
            'email' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
            'phone' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
            ],
            'address' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'department_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'designation_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'joining_date' => [
                'type' => 'DATE',
            ],
            'employment_status' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'active',
            ],
            'exit_date' => [
                'type' => 'DATE',
                'null' => true,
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
        $this->forge->addUniqueKey('employee_code');
        $this->forge->addUniqueKey('email');
        $this->forge->addKey('department_id');
        $this->forge->addKey('designation_id');
        $this->forge->addKey('employment_status');
        $this->forge->addKey(['first_name', 'last_name']);
        $this->forge->addForeignKey('department_id', 'departments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('designation_id', 'designations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('employees', true);

        // users.employee_id references employees, which only exists now.
        $forge = \Config\Database::forge();
        $forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL', 'fk_users_employee_id');
        $forge->processIndexes('users');
    }

    public function down(): void
    {
        $forge = \Config\Database::forge();
        $forge->dropForeignKey('users', 'fk_users_employee_id');
        $this->forge->dropTable('employees', true);
        $this->forge->dropTable('designations', true);
        $this->forge->dropTable('departments', true);
    }
}
