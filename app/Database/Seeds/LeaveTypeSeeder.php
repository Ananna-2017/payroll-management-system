<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeds baseline leave types.
 *
 * Existing rows are never overwritten so locally configured names,
 * paid/unpaid flags and entitlements survive repeated seeding.
 */
class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $types = [
            ['name' => 'Casual Leave', 'is_paid' => 1, 'annual_entitlement_days' => '10.00'],
            ['name' => 'Sick Leave', 'is_paid' => 1, 'annual_entitlement_days' => '14.00'],
            ['name' => 'Annual Leave', 'is_paid' => 1, 'annual_entitlement_days' => '18.00'],
            ['name' => 'Leave Without Pay (LWP)', 'is_paid' => 0, 'annual_entitlement_days' => null],
        ];

        foreach ($types as $type) {
            $exists = $this->db->table('leave_types')->where('name', $type['name'])->countAllResults();

            if ($exists > 0) {
                continue;
            }

            $this->db->table('leave_types')->insert([
                'name'                    => $type['name'],
                'is_paid'                 => $type['is_paid'],
                'annual_entitlement_days' => $type['annual_entitlement_days'],
                'is_active'               => 1,
                'created_at'              => $now,
                'updated_at'              => $now,
            ]);
        }
    }
}
