<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLogModel;
use Throwable;

/**
 * Writes append-only audit events. Sensitive values are redacted.
 */
final class AuditLogService
{
    private const REDACTED = '[redacted]';

    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'password_confirm',
        'current_password',
        'new_password',
        'confirm_password',
        'token',
        'csrf_token',
        'secret',
        'remember_token',
    ];

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function log(
        string $eventCode,
        string $targetType,
        ?int $targetId,
        string $description,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?int $actorId = null,
    ): void {
        try {
            $data = [
                'user_id'     => $actorId ?? service('auth')->id(),
                'event_code'  => $eventCode,
                'target_type' => $targetType,
                'target_id'   => $targetId,
                'description' => $description,
                'before_data' => $before === null ? null : $this->encode($before),
                'after_data'  => $after === null ? null : $this->encode($after),
                'reason'      => $reason,
                'ip_address'  => $this->clientIp(),
                'created_at'  => date('Y-m-d H:i:s'),
            ];

            model(AuditLogModel::class)->record($data);
        } catch (Throwable $e) {
            // Never leak payloads or credentials into the log message.
            log_message('error', 'Audit log write failed for event {event}: {message}', [
                'event'   => $eventCode,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encode(array $data): string
    {
        return (string) json_encode(
            $this->redact($data),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array(mb_strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $data[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    private function clientIp(): ?string
    {
        if (PHP_SAPI === 'cli') {
            return null;
        }

        return service('request')->getIPAddress() ?: null;
    }
}
