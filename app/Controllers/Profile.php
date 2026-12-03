<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * The signed-in user's own profile and password.
 */
class Profile extends BaseController
{
    public function index(): string
    {
        $user = auth_user();

        return view('profile/index', [
            'title'       => 'My Profile',
            'user'        => $user,
            'permissions' => auth_permissions(),
        ]);
    }

    public function updatePassword(): RedirectResponse
    {
        $rules = [
            'current_password' => 'required|max_length[255]',
            'new_password'     => 'required|min_length[12]|max_length[255]|regex_match[/[A-Za-z]/]|regex_match[/[0-9]/]',
            'confirm_password' => 'required|matches[new_password]',
        ];

        $messages = [
            'new_password' => [
                'min_length'   => 'The new password must be at least 12 characters.',
                'regex_match'  => 'The new password must contain at least one letter and one number.',
            ],
            'confirm_password' => [
                'matches' => 'The password confirmation does not match.',
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()
                ->to(site_url('profile'))
                ->with('errors', $this->validator->getErrors())
                ->with('error', 'Your password was not changed. Please correct the highlighted fields.');
        }

        $userId = auth_id();

        if ($userId === null) {
            return redirect()->to(site_url('login'));
        }

        $model = model(UserModel::class);
        $user  = $model->find($userId);

        if ($user === null || ! password_verify((string) $this->request->getPost('current_password'), (string) $user['password_hash'])) {
            return redirect()
                ->to(site_url('profile'))
                ->with('error', 'Your current password is incorrect.');
        }

        $model->update($userId, [
            'password_hash' => password_hash((string) $this->request->getPost('new_password'), PASSWORD_DEFAULT),
        ]);

        service('audit')->log(
            'user.password_changed',
            'user',
            $userId,
            'User changed their own password',
        );

        session()->regenerate(true);

        return redirect()
            ->to(site_url('profile'))
            ->with('success', 'Your password has been updated.');
    }
}
