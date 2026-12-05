<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class AdministrationTest extends CIUnitTestCase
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

    public function testGuestsAreRedirectedFromAdministrationPages(): void
    {
        $this->get('company-settings')->assertRedirectTo(site_url('login'));
        $this->get('audit-logs')->assertRedirectTo(site_url('login'));
    }

    public function testNonAdministratorsCannotOpenSettingsOrAuditLogs(): void
    {
        $payroll = $this->user('payroll');
        $session = ['auth_user_id' => (int) $payroll['id']];

        $this->withSession($session)->get('company-settings')->assertStatus(403);
        $this->withSession($session)->get('audit-logs')->assertStatus(403);

        $this->withSession($session)
            ->post('company-settings', ['company_name' => 'Injected'])
            ->assertStatus(403);

        // There are deliberately no mutation routes for the audit trail.
        $this->assertNotFound(fn () => $this->withSession($session)->post('audit-logs'));
        $this->assertNotFound(fn () => $this->withSession($session)->post('audit-logs/1/delete'));
    }

    public function testSuperAdminCanViewAndUpdateCompanySettingsWithAudit(): void
    {
        $admin   = $this->user('admin');
        $session = ['auth_user_id' => (int) $admin['id']];

        $this->withSession($session)->get('company-settings')->assertOK();

        $result = $this->withSession($session)
            ->post('company-settings', [
                'company_name'       => 'Harbour Payroll Ltd.',
                'address'            => 'Gulshan, Dhaka',
                'phone'              => '+880 1700 000000',
                'email'              => 'accounts@example.com',
                'currency_code'      => 'BDT',
                'timezone'           => 'Asia/Dhaka',
                'payroll_day_policy' => 'calendar_days',
            ]);

        $result->assertRedirectTo(site_url('company-settings'));
        $result->assertSessionHas('success');

        $this->seeInDatabase('company_settings', [
            'company_name' => 'Harbour Payroll Ltd.',
            'address'      => 'Gulshan, Dhaka',
            'phone'        => '+880 1700 000000',
            'email'        => 'accounts@example.com',
        ]);

        $this->seeInDatabase('audit_logs', [
            'event_code'  => 'company_settings.updated',
            'target_type' => 'company_settings',
            'user_id'     => (int) $admin['id'],
        ]);
    }

    public function testCompanySettingsValidationRejectsBlankNameAndUnsupportedCurrency(): void
    {
        $admin   = $this->user('admin');
        $session = ['auth_user_id' => (int) $admin['id']];

        $result = $this->withSession($session)->post('company-settings', [
            'company_name'       => '   ',
            'currency_code'      => 'USD',
            'timezone'           => 'Asia/Dhaka',
            'payroll_day_policy' => 'calendar_days',
        ]);

        $result->assertRedirectTo(site_url('company-settings'));
        $result->assertSessionHas('errors');

        $errors = session('errors');
        $this->assertArrayHasKey('company_name', $errors);
        $this->assertArrayHasKey('currency_code', $errors);

        $this->dontSeeInDatabase('audit_logs', ['event_code' => 'company_settings.updated']);
    }

    public function testAuditLogIsReadableFilteredAndShowsSnapshots(): void
    {
        $admin   = $this->user('admin');
        $session = ['auth_user_id' => (int) $admin['id']];

        service('audit')->log(
            'test.visible_event',
            'test_target',
            42,
            'Demonstration audit entry',
            ['before' => 'old'],
            ['after' => 'new'],
            null,
            (int) $admin['id'],
        );

        $page = $this->withSession($session)->get('audit-logs?event_code=test.visible_event');
        $page->assertOK();
        $page->assertSee('Demonstration audit entry');
        $page->assertSee('test.visible_event');
        $page->assertSee('test_target');
        $page->assertDontSee('company_settings.updated');

        $empty = $this->withSession($session)
            ->get('audit-logs?event_code=test.visible_event&q=no-match');
        $empty->assertOK();
        $empty->assertSee('No audit entries match these filters');
    }

    public function testSecurityHeadersAreSent(): void
    {
        $result = $this->get('login');

        $result->assertOK();
        $this->assertSame('SAMEORIGIN', $result->response()->getHeaderLine('X-Frame-Options'));
        $this->assertSame('nosniff', $result->response()->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('same-origin', $result->response()->getHeaderLine('Referrer-Policy'));
        $this->assertNotSame('', $result->response()->getHeaderLine('Permissions-Policy'));
        $this->assertSame('same-origin', $result->response()->getHeaderLine('Cross-Origin-Opener-Policy'));
    }

    /**
     * @return array<string, mixed>
     */
    private function user(string $username): array
    {
        $user = model(UserModel::class)->where('username', $username)->first();

        $this->assertNotNull($user, 'Seeded user ' . $username . ' was not found.');

        return $user;
    }

    private function assertNotFound(callable $call): void
    {
        try {
            $call();
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a not-found response.');
    }
}
