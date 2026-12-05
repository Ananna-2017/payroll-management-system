<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Models\CompanySettingModel;
use App\Services\Audit\AuditLogService;
use Throwable;

/**
 * Single-tenant company profile and payroll display settings.
 *
 * Company branding and contact details are printed on payslips, so every
 * change is validated and written to the append-only audit log.
 */
final class CompanySettingsService
{
    public const POLICY_CALENDAR = 'calendar_days';

    /**
     * @var array<string, string>
     */
    public const PAYROLL_POLICIES = [
        self::POLICY_CALENDAR => 'Calendar days (inclusive period dates)',
    ];

    /**
     * @var array<string, string>
     */
    public const CURRENCIES = [
        'BDT' => 'BDT - Bangladeshi Taka',
    ];

    private AuditLogService $audit;

    public function __construct(?AuditLogService $audit = null)
    {
        $this->audit = $audit ?? new AuditLogService();
    }

    /**
     * @return array<string, mixed>
     */
    public function current(): array
    {
        $row = model(CompanySettingModel::class)->orderBy('id', 'ASC')->first();

        return array_merge([
            'company_name'       => 'Payroll Management',
            'address'            => null,
            'phone'              => null,
            'email'              => null,
            'logo_path'          => null,
            'currency_code'      => 'BDT',
            'timezone'           => 'Asia/Dhaka',
            'payroll_day_policy' => self::POLICY_CALENDAR,
        ], $row ?? []);
    }

    /**
     * @return list<string>
     */
    public function timezones(): array
    {
        $timezones = timezone_identifiers_list();
        sort($timezones);

        return $timezones;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function update(array $input, int $actorId): array
    {
        $before = $this->current();

        $companyName = trim((string) ($input['company_name'] ?? ''));
        $address     = trim((string) ($input['address'] ?? ''));
        $phone       = trim((string) ($input['phone'] ?? ''));
        $email       = trim((string) ($input['email'] ?? ''));
        $currency    = strtoupper(trim((string) ($input['currency_code'] ?? 'BDT')));
        $timezone    = trim((string) ($input['timezone'] ?? 'Asia/Dhaka'));
        $policy      = trim((string) ($input['payroll_day_policy'] ?? self::POLICY_CALENDAR));

        $errors = [];

        if ($companyName === '') {
            $errors['company_name'] = 'Enter the company name printed on payslips.';
        } elseif (mb_strlen($companyName) < 2 || mb_strlen($companyName) > 150) {
            $errors['company_name'] = 'The company name must be between 2 and 150 characters.';
        }

        if ($address !== '' && mb_strlen($address) > 2000) {
            $errors['address'] = 'The address must not exceed 2,000 characters.';
        }

        if ($phone !== '' && preg_match('/^[0-9+\-().\s]{3,40}$/', $phone) !== 1) {
            $errors['phone'] = 'Enter a valid phone number (digits, spaces, +, -, parentheses).';
        }

        if ($email !== '') {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors['email'] = 'Enter a valid email address.';
            } elseif (mb_strlen($email) > 150) {
                $errors['email'] = 'The email address must not exceed 150 characters.';
            }
        }

        if (! array_key_exists($currency, self::CURRENCIES)) {
            $errors['currency_code'] = 'Choose a supported currency. The MVP supports BDT only.';
        }

        if (! in_array($timezone, $this->timezones(), true)) {
            $errors['timezone'] = 'Choose a valid timezone.';
        }

        if (! array_key_exists($policy, self::PAYROLL_POLICIES)) {
            $errors['payroll_day_policy'] = 'Choose a supported payroll day policy.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $after = [
            'company_name'       => $companyName,
            'address'            => $address === '' ? null : $address,
            'phone'              => $phone === '' ? null : $phone,
            'email'              => $email === '' ? null : $email,
            'currency_code'      => $currency,
            'timezone'           => $timezone,
            'payroll_day_policy' => $policy,
        ];

        $model = model(CompanySettingModel::class);
        $row   = $model->orderBy('id', 'ASC')->first();

        try {
            if ($row === null) {
                $model->insert($after, true);
            } else {
                $model->update((int) $row['id'], $after);
            }
        } catch (Throwable $e) {
            log_message('error', 'Company settings update failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'errors' => ['_form' => 'The company settings could not be saved.']];
        }

        $this->audit->log(
            'company_settings.updated',
            'company_settings',
            $row === null ? null : (int) $row['id'],
            sprintf('Company settings updated for "%s".', $companyName),
            $before,
            $after,
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }
}
