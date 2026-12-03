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
final class AuthTest extends CIUnitTestCase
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

    public function testLoginPageLoads(): void
    {
        $result = $this->get('login');

        $result->assertOK();
        $result->assertSee('Welcome back');
        $result->assertSee('Sign in');
    }

    public function testGuestIsRedirectedFromDashboard(): void
    {
        $result = $this->get('dashboard');

        $result->assertRedirectTo(site_url('login'));
    }

    public function testInvalidLoginShowsGenericError(): void
    {
        $result = $this->post('login', [
            'login'    => 'admin',
            'password' => 'definitely-wrong',
        ]);

        $result->assertRedirectTo(site_url('login'));
        $result->assertSessionHas('error', 'Invalid username/email or password.');
    }

    public function testValidLoginRegistersSessionAndAuditLog(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $result = $this->post('login', [
            'login'    => 'admin',
            'password' => 'Admin@123456',
        ]);

        $result->assertRedirectTo(site_url('dashboard'));
        $result->assertSessionHas('auth_user_id', (int) $admin['id']);

        $this->seeInDatabase('audit_logs', [
            'event_code' => 'auth.login',
            'target_id'  => (int) $admin['id'],
        ]);
    }

    public function testInactiveUserCannotSignIn(): void
    {
        $model = model(UserModel::class);
        $hr    = $model->where('username', 'hr')->first();
        $model->update((int) $hr['id'], ['is_active' => 0]);

        $result = $this->post('login', [
            'login'    => 'hr',
            'password' => 'Hr@12345678',
        ]);

        $result->assertRedirectTo(site_url('login'));
        $result->assertSessionHas('error', 'Invalid username/email or password.');
    }

    public function testRepeatedFailedLoginsAreThrottled(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('login', ['login' => 'admin', 'password' => 'wrong']);
        }

        $result = $this->post('login', ['login' => 'admin', 'password' => 'wrong']);

        $result->assertSessionHas('error', 'Too many sign-in attempts. Please wait a minute and try again.');
    }

    public function testAuthenticatedUserCanOpenDashboard(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->get('dashboard');

        $result->assertOK();
        $result->assertSee('Active employees');
    }

    public function testProfilePageShowsAccountAndPermissions(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->get('profile');

        $result->assertOK();
        $result->assertSee('My profile');
        $result->assertSee('Change password');
        $result->assertSee('audit.view');
    }

    public function testDeactivatedUserIsSignedOut(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();
        model(UserModel::class)->update((int) $admin['id'], ['is_active' => 0]);

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->get('dashboard');

        $result->assertRedirectTo(site_url('login'));
    }

    public function testLogoutClearsSession(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('logout');

        $result->assertRedirectTo(site_url('login'));
        $this->assertArrayNotHasKey('auth_user_id', $_SESSION);
    }

    public function testUserCanChangeOwnPassword(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('profile/password', [
            'current_password' => 'Admin@123456',
            'new_password'     => 'NewAdmin@123456',
            'confirm_password' => 'NewAdmin@123456',
        ]);

        $result->assertRedirectTo(site_url('profile'));
        $result->assertSessionHas('success', 'Your password has been updated.');

        $updated = model(UserModel::class)->find((int) $admin['id']);

        $this->assertTrue(password_verify('NewAdmin@123456', (string) $updated['password_hash']));
        $this->seeInDatabase('audit_logs', [
            'event_code' => 'user.password_changed',
            'target_id'  => (int) $admin['id'],
        ]);
    }

    public function testPasswordChangeRequiresCorrectCurrentPassword(): void
    {
        $admin = model(UserModel::class)->where('username', 'admin')->first();

        $result = $this->withSession(['auth_user_id' => (int) $admin['id']])->post('profile/password', [
            'current_password' => 'not-the-password',
            'new_password'     => 'NewAdmin@123456',
            'confirm_password' => 'NewAdmin@123456',
        ]);

        $result->assertRedirectTo(site_url('profile'));
        $result->assertSessionHas('error', 'Your current password is incorrect.');
    }
}
