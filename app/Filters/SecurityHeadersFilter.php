<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\SecureHeaders;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Baseline security headers plus a restrictive permissions policy.
 *
 * The framework filter already sets X-Frame-Options, X-Content-Type-Options,
 * Referrer-Policy and related headers. These additional headers reduce the
 * browser features available to payroll pages and block cross-origin windows
 * and resource embedding.
 */
final class SecurityHeadersFilter extends SecureHeaders
{
    /**
     * @param list<string>|null $arguments
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response = parent::after($request, $response, $arguments);

        $response->setHeader(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        );
        $response->setHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->setHeader('Cross-Origin-Resource-Policy', 'same-origin');

        return $response;
    }
}
