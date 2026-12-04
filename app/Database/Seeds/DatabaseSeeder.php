<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Default seeder: safe baseline data only.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call('App\Database\Seeds\RbacSeeder');
        $this->call('App\Database\Seeds\LeaveTypeSeeder');
        $this->call('App\Database\Seeds\UserSeeder');
        $this->call('App\Database\Seeds\CompanySettingsSeeder');
        $this->call('App\Database\Seeds\TaxRuleSetSeeder');
    }
}
