<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Seeds login accounts.
 *
 * Development/testing demo accounts use documented passwords and are
 * re-hashed on every seed run so the documented credentials keep working.
 * Production never resets an existing password and requires
 * SEED_ADMIN_PASSWORD for the initial administrator.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $now          = date('Y-m-d H:i:s');
        $isProduction = ENVIRONMENT === 'production';

        $demoUsers = [
            [
                'username'  => 'admin',
                'email'     => 'admin@payroll.local',
                'full_name' => 'System Administrator',
                'role'      => 'super_admin',
                'password'  => (string) (env('SEED_ADMIN_PASSWORD') ?: 'Admin@123456'),
            ],
            [
                'username'  => 'hr',
                'email'     => 'hr@payroll.local',
                'full_name' => 'HR Manager (Demo)',
                'role'      => 'hr_manager',
                'password'  => 'Hr@12345678',
            ],
            [
                'username'  => 'payroll',
                'email'     => 'payroll@payroll.local',
                'full_name' => 'Payroll Officer (Demo)',
                'role'      => 'payroll_officer',
                'password'  => 'Payroll@123456',
            ],
        ];

        foreach ($demoUsers as $demo) {
            if ($isProduction && $demo['username'] !== 'admin') {
                continue;
            }

            if ($isProduction && $demo['username'] === 'admin' && env('SEED_ADMIN_PASSWORD') === null) {
                log_message('warning', 'UserSeeder: SEED_ADMIN_PASSWORD is not set; skipping administrator creation in production.');

                continue;
            }

            $role = $this->db->table('roles')->where('name', $demo['role'])->get()->getRowArray();

            if ($role === null) {
                continue;
            }

            $user = $this->db->table('users')->where('username', $demo['username'])->get()->getRowArray();

            if ($user === null) {
                $this->db->table('users')->insert([
                    'username'      => $demo['username'],
                    'email'         => $demo['email'],
                    'full_name'     => $demo['full_name'],
                    'password_hash' => password_hash($demo['password'], PASSWORD_DEFAULT),
                    'is_active'     => 1,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);

                $userId = (int) $this->db->insertID();
            } else {
                $userId = (int) $user['id'];

                $update = [
                    'full_name'  => $demo['full_name'],
                    'is_active'  => 1,
                    'updated_at' => $now,
                ];

                // In non-production, reset the password to the documented demo
                // value so local/test logins remain predictable.
                if (! $isProduction) {
                    $update['password_hash'] = password_hash($demo['password'], PASSWORD_DEFAULT);
                }

                $this->db->table('users')->where('id', $userId)->update($update);
            }

            $linkExists = $this->db->table('user_roles')
                ->where('user_id', $userId)
                ->where('role_id', $role['id'])
                ->countAllResults();

            if ($linkExists === 0) {
                $this->db->table('user_roles')->insert([
                    'user_id' => $userId,
                    'role_id' => $role['id'],
                ]);
            }
        }
    }
}
