<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Creates the single company_settings row if it does not exist.
 * Existing settings are never overwritten by a seed run.
 */
class CompanySettingsSeeder extends Seeder
{
    public function run(): void
    {
        $existing = $this->db->table('company_settings')->limit(1)->get()->getRowArray();

        if ($existing !== null) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        $this->db->table('company_settings')->insert([
            'company_name'       => 'Demo Payroll Company',
            'address'            => 'Dhaka, Bangladesh',
            'phone'              => null,
            'email'              => null,
            'logo_path'          => null,
            'currency_code'      => 'BDT',
            'timezone'           => 'Asia/Dhaka',
            'payroll_day_policy' => 'calendar_days',
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);
    }
}
