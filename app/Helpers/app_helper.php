<?php

declare(strict_types=1);

use App\Models\CompanySettingModel;
use CodeIgniter\I18n\Time;

if (! function_exists('company_setting')) {
    /**
     * Company settings, loaded once per request.
     *
     * @return array<string, mixed>|mixed|null
     */
    function company_setting(?string $key = null)
    {
        static $settings = null;

        if ($settings === null) {
            $defaults = [
                'company_name'      => 'Payroll Management',
                'address'           => null,
                'phone'             => null,
                'email'             => null,
                'logo_path'         => null,
                'currency_code'     => 'BDT',
                'timezone'          => 'Asia/Dhaka',
                'payroll_day_policy' => 'calendar_days',
            ];

            try {
                $row      = model(CompanySettingModel::class)->first();
                $settings = $row === null ? $defaults : array_merge($defaults, $row);
            } catch (Throwable) {
                $settings = $defaults;
            }
        }

        return $key === null ? $settings : ($settings[$key] ?? null);
    }
}

if (! function_exists('bdt')) {
    /**
     * Format an amount for display only. Payroll arithmetic must use
     * decimal-safe values, never this helper.
     */
    function bdt(float|int|string|null $amount): string
    {
        return 'BDT ' . number_format((float) ($amount ?? 0), 2);
    }
}

if (! function_exists('app_date')) {
    function app_date(?string $date, string $format = 'd M Y'): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        $timestamp = strtotime($date);

        return $timestamp === false ? '—' : date($format, $timestamp);
    }
}

if (! function_exists('app_datetime')) {
    function app_datetime(?string $datetime, string $format = 'd M Y, H:i'): string
    {
        if ($datetime === null || $datetime === '') {
            return '—';
        }

        $timestamp = strtotime($datetime);

        return $timestamp === false ? '—' : date($format, $timestamp);
    }
}

if (! function_exists('initials')) {
    function initials(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return '?';
        }

        $parts    = preg_split('/\s+/', $name) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials;
    }
}

if (! function_exists('role_label')) {
    function role_label(string $role): string
    {
        return ucwords(str_replace('_', ' ', $role));
    }
}

if (! function_exists('employment_status_label')) {
    function employment_status_label(string $status): string
    {
        return ucfirst(str_replace('_', ' ', $status));
    }
}

if (! function_exists('employment_status_class')) {
    /**
     * Bootstrap badge class for an employment status.
     */
    function employment_status_class(string $status): string
    {
        return match ($status) {
            'active'     => 'text-bg-success',
            'resigned'   => 'text-bg-warning',
            'terminated' => 'text-bg-danger',
            default      => 'text-bg-secondary',
        };
    }
}

if (! function_exists('attendance_status_label')) {
    function attendance_status_label(string $status): string
    {
        return \App\Models\AttendanceRecordModel::label($status);
    }
}

if (! function_exists('attendance_status_code')) {
    function attendance_status_code(string $status): string
    {
        return \App\Models\AttendanceRecordModel::shortCode($status);
    }
}

if (! function_exists('attendance_status_class')) {
    function attendance_status_class(string $status): string
    {
        return \App\Models\AttendanceRecordModel::badgeClass($status);
    }
}

if (! function_exists('attendance_source_label')) {
    function attendance_source_label(?string $source): string
    {
        return match ($source) {
            \App\Models\AttendanceRecordModel::SOURCE_CSV_IMPORT => 'CSV import',
            \App\Models\AttendanceRecordModel::SOURCE_MANUAL     => 'Manual',
            \App\Models\AttendanceRecordModel::SOURCE_LEAVE      => 'Leave approval',
            default                                              => '—',
        };
    }
}

if (! function_exists('leave_status_label')) {
    function leave_status_label(string $status): string
    {
        return \App\Models\LeaveRecordModel::label($status);
    }
}

if (! function_exists('leave_status_class')) {
    function leave_status_class(string $status): string
    {
        return \App\Models\LeaveRecordModel::badgeClass($status);
    }
}

if (! function_exists('leave_days')) {
    function leave_days(float|int|string|null $days): string
    {
        return number_format((float) ($days ?? 0), 2);
    }
}

if (! function_exists('nav_active')) {
    /**
     * Returns "active" when the current URL starts with the given path.
     */
    function nav_active(string $path): string
    {
        $current = current_url();
        $target  = site_url($path);

        return $current === $target || str_starts_with($current, $target . '/') ? 'active' : '';
    }
}


if (! function_exists('now_local')) {
    function now_local(): Time
    {
        return Time::now(config('App')->appTimezone);
    }
}
