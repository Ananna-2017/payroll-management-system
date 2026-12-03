<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Security\Security;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Security as SecurityConfig;

/**
 * Verifies the framework CSRF verifier used by the global CSRF filter.
 *
 * @internal
 */
final class CsrfProtectionTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $_POST = [];
        service('superglobals')->setPostArray([]);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        service('superglobals')->setPostArray([]);

        parent::tearDown();
        $this->resetServices();
    }

    public function testMissingTokenIsRejected(): void
    {
        $security = new Security(config(SecurityConfig::class));
        $security->generateHash();

        $this->expectException(SecurityException::class);

        $security->verify($this->postRequest());
    }

    public function testValidTokenIsAccepted(): void
    {
        $security = new Security(config(SecurityConfig::class));
        $hash     = $security->generateHash();

        service('superglobals')->setPost($security->getTokenName(), $hash);

        $security->verify($this->postRequest());

        $this->addToAssertionCount(1);
    }

    private function postRequest(): IncomingRequest
    {
        $config  = config(App::class);
        $request = new IncomingRequest($config, new SiteURI($config, 'login'), null, new UserAgent());
        $request->setMethod('POST');

        return $request;
    }
}
