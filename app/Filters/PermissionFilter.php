<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Enforces a named permission server-side.
 *
 * Usage: ['filter' => 'permission:payroll.finalize']
 */
class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = service('auth');

        if (! $auth->check()) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setJSON([
                    'success' => false,
                    'message' => 'Your session has expired. Please sign in again.',
                    'data'    => null,
                    'errors'  => [],
                ]);
            }

            return redirect()->to(site_url('login'))->with('error', 'Please sign in to continue.');
        }

        $permission = $arguments[0] ?? '';

        if ($permission === '') {
            return null;
        }

        if (! $auth->can($permission)) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)->setJSON([
                    'success' => false,
                    'message' => 'You do not have permission to perform this action.',
                    'data'    => null,
                    'errors'  => ['permission' => $permission],
                ]);
            }

            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/permission_denied', ['permission' => $permission]));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
