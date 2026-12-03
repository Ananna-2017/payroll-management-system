<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\UserModel;
use App\Services\Auth\AuthService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class AuthorizationServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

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

    public function testSeededPasswordIsHashed(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $this->assertNotNull($admin);
        $this->assertNotSame('Admin@123456', $admin['password_hash']);
        $this->assertTrue(password_verify('Admin@123456', (string) $admin['password_hash']));
    }

    public function testHrManagerPermissions(): void
    {
        $hr = model(UserModel::class)->where('username', 'hr')->first();
        $_SESSION['auth_user_id'] = (int) $hr['id'];

        $auth = new AuthService();

        $this->assertTrue($auth->check());
        $this->assertTrue($auth->hasRole('hr_manager'));
        $this->assertTrue($auth->can('employee.view'));
        $this->assertTrue($auth->can('leave.approve'));
        $this->assertFalse($auth->can('payroll.finalize'));
        $this->assertFalse($auth->can('tax.configure'));
    }

    public function testPayrollOfficerPermissions(): void
    {
        $payroll = model(UserModel::class)->where('username', 'payroll')->first();
        $_SESSION['auth_user_id'] = (int) $payroll['id'];

        $auth = new AuthService();

        $this->assertTrue($auth->hasRole('payroll_officer'));
        $this->assertTrue($auth->can('payroll.finalize'));
        $this->assertFalse($auth->can('employee.create'));
        $this->assertFalse($auth->can('tax.configure'));
    }

    public function testSuperAdminHasFullAccess(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();
        $_SESSION['auth_user_id'] = (int) $admin['id'];

        $auth = new AuthService();

        $this->assertTrue($auth->hasRole('super_admin'));
        $this->assertTrue($auth->can('tax.configure'));
        $this->assertTrue($auth->can('users.manage'));
        $this->assertTrue($auth->can('anything.unknown'));
    }

    public function testInactiveUserIsRejected(): void
    {
        $hr = model(UserModel::class)->where('username', 'hr')->first();
        model(UserModel::class)->update((int) $hr['id'], ['is_active' => 0]);

        $_SESSION['auth_user_id'] = (int) $hr['id'];

        $auth = new AuthService();

        $this->assertFalse($auth->check());
        $this->assertNull($auth->id());
    }
}
