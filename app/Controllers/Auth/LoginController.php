<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Session sign-in and sign-out.
 */
class LoginController extends BaseController
{
    public function showLogin(): string|RedirectResponse
    {
        if (auth_check()) {
            return redirect()->to(site_url('dashboard'));
        }

        return view('auth/login', [
            'title' => 'Sign in',
        ]);
    }

    public function attemptLogin(): RedirectResponse
    {
        $rules = [
            'login'    => 'required|max_length[150]',
            'password' => 'required|max_length[255]',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->to(site_url('login'))
                ->withInput(['login' => (string) $this->request->getPost('login')])
                ->with('errors', $this->validator->getErrors())
                ->with('error', 'Please correct the highlighted fields.');
        }

        $login    = (string) $this->request->getPost('login');
        $password = (string) $this->request->getPost('password');
        $result   = service('auth')->attempt($login, $password);

        if (! $result['success']) {
            return redirect()
                ->to(site_url('login'))
                ->withInput(['login' => $login])
                ->with('error', $result['message']);
        }

        $redirect = session()->get('redirect_url');
        session()->remove('redirect_url');

        if (! is_string($redirect) || $redirect === '' || ! str_starts_with($redirect, base_url())) {
            $redirect = site_url('dashboard');
        }

        $user = auth_user();

        return redirect()
            ->to($redirect)
            ->with('success', 'Welcome back, ' . ($user['full_name'] ?? 'there') . '.');
    }

    public function logout(): RedirectResponse
    {
        service('auth')->logout();

        return redirect()
            ->to(site_url('login'))
            ->with('success', 'You have been signed out.');
    }
}
