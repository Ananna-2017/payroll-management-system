<?php

declare(strict_types=1);

if (! function_exists('auth_user')) {
    /**
     * @return array<string, mixed>|null
     */
    function auth_user(): ?array
    {
        return service('auth')->user();
    }
}

if (! function_exists('auth_check')) {
    function auth_check(): bool
    {
        return service('auth')->check();
    }
}

if (! function_exists('auth_id')) {
    function auth_id(): ?int
    {
        return service('auth')->id();
    }
}

if (! function_exists('auth_can')) {
    function auth_can(string $permission): bool
    {
        return service('auth')->can($permission);
    }
}

if (! function_exists('auth_has_role')) {
    function auth_has_role(string $role): bool
    {
        return service('auth')->hasRole($role);
    }
}

if (! function_exists('auth_permissions')) {
    /**
     * @return list<string>
     */
    function auth_permissions(): array
    {
        return service('auth')->permissions();
    }
}
