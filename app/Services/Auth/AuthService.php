<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\UserModel;
use CodeIgniter\I18n\Time;

/**
 * Session authentication and permission checks.
 *
 * Controllers and filters must use this service; UI checks are never a
 * substitute for server-side authorization.
 */
final class AuthService
{
    private const SESSION_KEY = 'auth_user_id';

    /**
     * Valid bcrypt hash used to equalize password-check timing when an
     * account does not exist. Never matches a real password.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$10$g0jrRPCFpIKoz9/zmftb5ek1DSEcBEYIIJWcQIBYgQgCd4FaVIb5u';

    /** @var array<string, mixed>|null */
    private ?array $user = null;

    private bool $userLoaded = false;

    /** @var list<string>|null */
    private ?array $permissions = null;

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): ?int
    {
        $user = $this->user();

        return $user === null ? null : (int) $user['id'];
    }

    /**
     * Current authenticated user with roles and permissions.
     *
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        if ($this->userLoaded) {
            return $this->user;
        }

        $this->userLoaded = true;

        $session = session();
        $userId  = $session->get(self::SESSION_KEY);

        if ($userId === null || $userId === '' || ! is_numeric($userId)) {
            return null;
        }

        $model = model(UserModel::class);
        $user  = $model->find((int) $userId);

        if ($user === null || (int) $user['is_active'] !== 1) {
            $session->remove(self::SESSION_KEY);

            return null;
        }

        unset($user['password_hash']);
        $user['roles']       = $model->getRoleNames((int) $user['id']);
        $user['permissions'] = $model->getPermissionCodes((int) $user['id']);
        $this->permissions   = $user['permissions'];
        $this->user          = $user;

        return $this->user;
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        $this->user();

        return $this->permissions ?? [];
    }

    public function can(string $permission): bool
    {
        if ($permission === '') {
            return false;
        }

        if ($this->hasRole('super_admin')) {
            return true;
        }

        return in_array($permission, $this->permissions(), true);
    }

    public function hasRole(string $role): bool
    {
        $user = $this->user();

        return $user !== null && in_array($role, $user['roles'] ?? [], true);
    }

    /**
     * Attempt a username/email + password sign-in.
     *
     * @return array{success: bool, message: string}
     */
    public function attempt(string $login, string $password): array
    {
        $login = trim($login);

        if ($login === '' || $password === '') {
            return ['success' => false, 'message' => 'Enter your username/email and password.'];
        }

        $throttler = service('throttler');
        $throttleKey = 'login_' . md5(mb_strtolower($login) . '|' . $this->clientIp());

        if (! $throttler->check($throttleKey, 5, MINUTE)) {
            return [
                'success' => false,
                'message' => 'Too many sign-in attempts. Please wait a minute and try again.',
            ];
        }

        $model = model(UserModel::class);
        $user  = $model->findActiveByLogin($login);

        if ($user === null) {
            // Verify against a dummy hash so a missing account takes the
            // same time as a wrong password.
            password_verify($password, self::DUMMY_PASSWORD_HASH);

            return ['success' => false, 'message' => 'Invalid username/email or password.'];
        }

        if (! password_verify($password, (string) $user['password_hash'])) {
            // Generic message: never reveal whether the account exists.
            return ['success' => false, 'message' => 'Invalid username/email or password.'];
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $model->update((int) $user['id'], [
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        }

        $model->update((int) $user['id'], [
            'last_login_at' => Time::now()->format('Y-m-d H:i:s'),
        ]);

        $throttler->remove($throttleKey);

        $session = session();
        $session->regenerate(true);
        $session->set([
            self::SESSION_KEY      => (int) $user['id'],
            'auth_login_at'        => Time::now()->getTimestamp(),
        ]);

        $this->userLoaded = false;
        $this->user       = null;
        $this->permissions = null;

        service('audit')->log(
            'auth.login',
            'user',
            (int) $user['id'],
            'User signed in',
            null,
            null,
            null,
            (int) $user['id'],
        );

        return ['success' => true, 'message' => 'Signed in successfully.'];
    }

    public function logout(): void
    {
        $userId = $this->id();

        if ($userId !== null) {
            service('audit')->log(
                'auth.logout',
                'user',
                $userId,
                'User signed out',
                null,
                null,
                null,
                $userId,
            );
        }

        $session = session();
        $session->remove([self::SESSION_KEY, 'auth_login_at', 'redirect_url']);
        $session->destroy();

        $this->userLoaded  = true;
        $this->user        = null;
        $this->permissions = null;
    }

    private function clientIp(): string
    {
        if (PHP_SAPI === 'cli') {
            return 'cli';
        }

        return service('request')->getIPAddress() ?: 'unknown';
    }
}
