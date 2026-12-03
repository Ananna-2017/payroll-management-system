<?php

declare(strict_types=1);

namespace Config;

use App\Services\Auth\AuthService;
use App\Services\Audit\AuditLogService;
use CodeIgniter\Config\BaseService;

/**
 * Application services.
 */
class Services extends BaseService
{
    /**
     * Authentication and authorization service.
     */
    public static function auth(bool $getShared = true): AuthService
    {
        if ($getShared) {
            return static::getSharedInstance('auth');
        }

        return new AuthService();
    }

    /**
     * Append-only audit logging service.
     */
    public static function audit(bool $getShared = true): AuditLogService
    {
        if ($getShared) {
            return static::getSharedInstance('audit');
        }

        return new AuditLogService();
    }
}
