<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class AuditLogTest extends CIUnitTestCase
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

    public function testSensitiveValuesAreRedacted(): void
    {
        service('audit')->log(
            'test.event',
            'user',
            1,
            'Test audit event',
            ['username' => 'admin', 'password' => 'super-secret', 'nested' => ['new_password' => 'another-secret']],
            null,
            null,
            1,
        );

        $row = $this->db->table('audit_logs')->where('event_code', 'test.event')->get()->getRowArray();

        $this->assertNotNull($row);
        $this->assertStringContainsString('[redacted]', (string) $row['before_data']);
        $this->assertStringNotContainsString('super-secret', (string) $row['before_data']);
        $this->assertStringNotContainsString('another-secret', (string) $row['before_data']);
        $this->assertStringContainsString('admin', (string) $row['before_data']);
    }
}
