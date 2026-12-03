<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class PermissionFilterTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = 'App\Database\Seeds\DatabaseSeeder';
    protected $seedOnce    = false;

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->resetServices();
    }

    public function testUserWithoutPermissionGets403(): void
    {
        $userId = $this->createUserWithoutRoles();

        $result = $this->withSession(['auth_user_id' => $userId])->get('dashboard');

        $result->assertStatus(403);
        $result->assertSee('Access restricted');
    }

    public function testRoutePermissionIsEnforcedForHrManager(): void
    {
        $this->withRoutes([
            ['GET', 'test/finalize', static fn (): string => 'finalize-allowed', ['filter' => 'permission:payroll.finalize']],
        ]);

        $hr = model(UserModel::class)->where('username', 'hr')->first();

        $result = $this->withSession(['auth_user_id' => (int) $hr['id']])->get('test/finalize');

        $result->assertStatus(403);
        $result->assertSee('Access restricted');
    }

    public function testRoutePermissionIsAllowedForPayrollOfficer(): void
    {
        $this->withRoutes([
            ['GET', 'test/finalize', static fn (): string => 'finalize-allowed', ['filter' => 'permission:payroll.finalize']],
        ]);

        $payroll = model(UserModel::class)->where('username', 'payroll')->first();

        $result = $this->withSession(['auth_user_id' => (int) $payroll['id']])->get('test/finalize');

        $result->assertOK();
        $result->assertSee('finalize-allowed');
    }

    public function testAjaxPermissionDenialReturnsJson403(): void
    {
        $this->withRoutes([
            ['GET', 'test/finalize', static fn (): string => 'finalize-allowed', ['filter' => 'permission:payroll.finalize']],
        ]);

        $hr = model(UserModel::class)->where('username', 'hr')->first();

        $result = $this
            ->withSession(['auth_user_id' => (int) $hr['id']])
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('test/finalize');

        $result->assertStatus(403);
        $result->assertJSONFragment(['success' => false]);
    }

    private function createUserWithoutRoles(): int
    {
        return (int) model(UserModel::class)->insert([
            'username'      => 'norole',
            'email'         => 'norole@payroll.local',
            'full_name'     => 'No Role User',
            'password_hash' => password_hash('NoRole@12345', PASSWORD_DEFAULT),
            'is_active'     => 1,
        ], true);
    }
}
