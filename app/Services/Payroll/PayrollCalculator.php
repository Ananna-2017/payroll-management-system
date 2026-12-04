<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\AttendanceRecordModel;
use App\Models\PayrollItemLineModel;
use App\Services\Salary\SalaryCalculator;
use App\Services\Tax\TaxCalculator;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Deterministic payroll arithmetic for one employee and one period.
 *
 * Money is handled in paisa (integer cents). Income tax is calculated from the
 * taxable snapshot earnings using the supplied active tax rule set. When no
 * rule set is supplied, tax remains zero and payroll records an explicit
 * configuration warning rather than guessing a rate.
 *
 * MVP day policy (company setting payroll_day_policy = calendar_days):
 * - the period is counted in calendar days;
 * - earnings and recurring deductions are prorated by the employee's
 *   employment days inside the period;
 * - attendance is inspected up to the period's attendance cutoff date;
 * - approved leave is the source of truth for a leave day, with holiday and
 *   weekly-off attendance taking precedence;
 * - absent days and unpaid leave days are deducted once at the daily gross
 *   rate, half days at half rate;
 * - a day with no attendance and no approved leave is treated as paid and
 *   raised as a missing-attendance warning.
 */
final class PayrollCalculator
{
    private const SUPPORTED_DAY_POLICIES = ['calendar_days'];

    private SalaryCalculator $salaryCalculator;
    private TaxCalculator $taxCalculator;

    public function __construct(?SalaryCalculator $salaryCalculator = null, ?TaxCalculator $taxCalculator = null)
    {
        $this->salaryCalculator = $salaryCalculator ?? new SalaryCalculator();
        $this->taxCalculator    = $taxCalculator ?? new TaxCalculator($this->salaryCalculator);
    }

    /**
     * @param list<array<string, mixed>> $structureItems
     * @param array<string, array<string, mixed>> $attendanceByDate
     * @param array<string, array{is_paid: bool, name: string}> $leaveByDate
     *
     * @return array{
     *     period_days: int,
     *     eligible_days: int,
     *     attendance_days: float,
     *     paid_days: float,
     *     unpaid_days: float,
     *     basic_salary_snapshot: string,
     *     gross_earnings: string,
     *     total_deductions: string,
     *     income_tax: string,
     *     net_salary: string,
     *     full_monthly_gross: string,
     *     daily_rate: string,
     *     unpaid_deduction: string,
     *     taxable_income: string,
     *     tax_result: array<string, mixed>|null,
     *     lines: list<array<string, mixed>>,
     *     warnings: list<array{code: string, message: string}>
     * }
     */
    public function calculate(
        string $periodStart,
        string $periodEnd,
        string $attendanceCutoff,
        string $joiningDate,
        ?string $exitDate,
        string $basicSalary,
        array $structureItems,
        array $attendanceByDate,
        array $leaveByDate,
        string $dayPolicy = 'calendar_days',
        ?array $taxRuleSet = null,
    ): array {
        if (! in_array($dayPolicy, self::SUPPORTED_DAY_POLICIES, true)) {
            throw new InvalidArgumentException('Unsupported payroll day policy: ' . $dayPolicy);
        }

        $periodDays = $this->daysBetween($periodStart, $periodEnd);

        if ($periodDays <= 0) {
            throw new InvalidArgumentException('The payroll period has invalid dates.');
        }

        if ($attendanceCutoff < $periodStart || $attendanceCutoff > $periodEnd) {
            throw new InvalidArgumentException('The attendance cutoff must fall inside the payroll period.');
        }

        $eligibleStart = max($periodStart, $joiningDate);
        $eligibleEnd   = $exitDate === null || $exitDate === '' ? $periodEnd : min($periodEnd, $exitDate);
        $eligibleDays  = $this->daysBetween($eligibleStart, $eligibleEnd);

        if ($eligibleDays <= 0) {
            throw new InvalidArgumentException('The employee is not employed during this payroll period.');
        }

        $attendanceDays          = 0;
        $unpaidHalfDays          = 0;
        $missingDates            = [];
        $leaveWithoutProjection  = 0;
        $leaveWithoutRecord      = 0;

        foreach ($this->datesBetween($eligibleStart, $eligibleEnd) as $date) {
            if ($date > $attendanceCutoff) {
                // Attendance after the cutoff is not part of this run. The day
                // remains paid; a later adjustment run can correct it.
                continue;
            }

            $attendance = $attendanceByDate[$date] ?? null;
            $leave      = $leaveByDate[$date] ?? null;

            if ($attendance !== null) {
                $attendanceDays++;
            }

            $status = $attendance === null ? null : (string) ($attendance['status'] ?? '');

            if (in_array($status, [
                AttendanceRecordModel::STATUS_HOLIDAY,
                AttendanceRecordModel::STATUS_WEEKLY_OFF,
            ], true)) {
                continue;
            }

            if ($leave !== null) {
                if (! $leave['is_paid']) {
                    $unpaidHalfDays += 2;
                }

                if ($attendance === null) {
                    $leaveWithoutProjection++;
                }

                continue;
            }

            if ($status === AttendanceRecordModel::STATUS_ABSENT) {
                $unpaidHalfDays += 2;
            } elseif ($status === AttendanceRecordModel::STATUS_HALF_DAY) {
                $unpaidHalfDays += 1;
            } elseif ($status === AttendanceRecordModel::STATUS_LEAVE) {
                $leaveWithoutRecord++;
            } elseif ($status === null) {
                $missingDates[] = $date;
            }
        }

        $full       = $this->salaryCalculator->calculate($basicSalary, $structureItems);
        $basicMinor = $this->prorate($full['basic_minor'], $eligibleDays, $periodDays);

        $grossMinor              = $basicMinor;
        $recurringDeductionMinor = 0;
        $lines                   = [[
            'line_type'               => PayrollItemLineModel::TYPE_EARNING,
            'component_code_snapshot' => 'BASIC',
            'component_name_snapshot' => 'Basic Salary',
            'amount_minor'            => $basicMinor,
            'taxable_snapshot'        => 1,
            'display_order'           => 0,
            'calculation_details'     => [
                'calculation_type'    => 'fixed',
                'full_monthly_amount' => $full['basic'],
                'eligible_days'       => $eligibleDays,
                'period_days'         => $periodDays,
                'day_policy'          => $dayPolicy,
            ],
        ]];

        foreach ($full['lines'] as $line) {
            $amountMinor = $this->prorate((int) $line['amount_minor'], $eligibleDays, $periodDays);
            $isEarning   = (string) $line['component_type'] === 'earning';

            if ($isEarning) {
                $grossMinor += $amountMinor;
            } else {
                $recurringDeductionMinor += $amountMinor;
            }

            $lines[] = [
                'line_type'               => $isEarning ? PayrollItemLineModel::TYPE_EARNING : PayrollItemLineModel::TYPE_DEDUCTION,
                'component_code_snapshot' => (string) $line['component_code'],
                'component_name_snapshot' => (string) $line['component_name'],
                'amount_minor'            => $amountMinor,
                'taxable_snapshot'        => $isEarning && (bool) $line['effective_taxable'] ? 1 : 0,
                'display_order'           => (int) ($line['display_order'] ?? 10),
                'calculation_details'     => [
                    'calculation_type'    => (string) $line['calculation_type'],
                    'full_monthly_amount' => $line['amount_formatted'],
                    'eligible_days'       => $eligibleDays,
                    'period_days'         => $periodDays,
                    'day_policy'          => $dayPolicy,
                ],
            ];
        }

        $taxableEarningsMinor = 0;

        foreach ($lines as $line) {
            if ((string) $line['line_type'] === PayrollItemLineModel::TYPE_EARNING
                && (int) ($line['taxable_snapshot'] ?? 0) === 1) {
                $taxableEarningsMinor += (int) $line['amount_minor'];
            }
        }

        $dailyRateMinor      = $this->roundDiv((int) $full['gross_minor'], $periodDays);
        $unpaidMinor         = $this->roundDiv($dailyRateMinor * $unpaidHalfDays, 2);
        $totalDeductionMinor = $recurringDeductionMinor + $unpaidMinor;

        // Unpaid absence reduces taxable earnings: tax must not be calculated on
        // salary the employee did not actually earn in this period.
        $taxableMinor = max(0, $taxableEarningsMinor - $unpaidMinor);

        $taxResult      = null;
        $incomeTaxMinor = 0;

        if ($taxRuleSet !== null) {
            $taxResult = $this->taxCalculator->calculate(
                $taxableMinor,
                is_array($taxRuleSet['slabs'] ?? null) ? $taxRuleSet['slabs'] : [],
                is_array($taxRuleSet['exemptions'] ?? null) ? $taxRuleSet['exemptions'] : [],
            );
            $incomeTaxMinor = (int) $taxResult['tax_minor'];
        }

        $netMinor = $grossMinor - $totalDeductionMinor - $incomeTaxMinor;

        if ($unpaidHalfDays > 0) {
            $lines[] = [
                'line_type'               => PayrollItemLineModel::TYPE_ATTENDANCE,
                'component_code_snapshot' => 'UNPAID_ABSENCE',
                'component_name_snapshot' => 'Unpaid absence / leave',
                'amount_minor'            => $unpaidMinor,
                'taxable_snapshot'        => 0,
                'display_order'           => 9990,
                'calculation_details'     => [
                    'unpaid_days'         => $this->formatDays($unpaidHalfDays / 2),
                    'daily_rate'          => $this->salaryCalculator->formatMinor($dailyRateMinor),
                    'full_monthly_gross'  => $full['gross'],
                    'period_days'         => $periodDays,
                    'attendance_cutoff'   => $attendanceCutoff,
                    'day_policy'          => $dayPolicy,
                    'missing_attendance'  => count($missingDates),
                ],
            ];
        }

        if ($taxResult !== null) {
            $lines[] = [
                'line_type'               => PayrollItemLineModel::TYPE_TAX,
                'component_code_snapshot' => 'INCOME_TAX',
                'component_name_snapshot' => 'Income tax',
                'amount_minor'            => $incomeTaxMinor,
                'taxable_snapshot'        => 0,
                'display_order'           => 9995,
                'calculation_details'     => [
                    'tax_rule_set'       => (string) ($taxRuleSet['version_label'] ?? ''),
                    'tax_year'           => (string) ($taxRuleSet['tax_year'] ?? ''),
                    'taxable_income'     => $taxResult['taxable_income'],
                    'gross_tax'          => $taxResult['gross_tax'],
                    'exemptions'         => $taxResult['exemption'],
                    'rebates'            => $taxResult['rebate'],
                    'cap'                => $taxResult['cap'] ?? 'none',
                    'income_tax'         => $taxResult['tax'],
                ],
            ];
        }

        $warnings = [];

        if ($missingDates !== []) {
            $warnings[] = [
                'code'    => 'missing_attendance',
                'message' => sprintf(
                    '%d day(s) in this period have no attendance record and were treated as paid.',
                    count($missingDates),
                ),
            ];
        }

        if ($leaveWithoutRecord > 0) {
            $warnings[] = [
                'code'    => 'leave_without_record',
                'message' => sprintf(
                    '%d attendance leave day(s) have no matching approved leave record and were treated as paid.',
                    $leaveWithoutRecord,
                ),
            ];
        }

        if ($leaveWithoutProjection > 0) {
            $warnings[] = [
                'code'    => 'leave_without_attendance',
                'message' => sprintf(
                    '%d approved leave day(s) had no attendance projection; the leave record was used instead.',
                    $leaveWithoutProjection,
                ),
            ];
        }

        if ($netMinor < 0) {
            $warnings[] = [
                'code'    => 'negative_net_salary',
                'message' => 'Deductions exceed earnings; net salary is negative and needs review.',
            ];
        }

        return [
            'period_days'           => $periodDays,
            'eligible_days'         => $eligibleDays,
            'attendance_days'       => (float) $attendanceDays,
            'paid_days'             => max(0.0, (float) $eligibleDays - ($unpaidHalfDays / 2)),
            'unpaid_days'           => (float) ($unpaidHalfDays / 2),
            'basic_salary_snapshot' => $full['basic'],
            'gross_earnings'        => $this->salaryCalculator->formatMinor($grossMinor),
            'total_deductions'      => $this->salaryCalculator->formatMinor($totalDeductionMinor),
            'income_tax'            => $this->salaryCalculator->formatMinor($incomeTaxMinor),
            'net_salary'            => $this->salaryCalculator->formatMinor($netMinor),
            'full_monthly_gross'    => $full['gross'],
            'daily_rate'            => $this->salaryCalculator->formatMinor($dailyRateMinor),
            'unpaid_deduction'      => $this->salaryCalculator->formatMinor($unpaidMinor),
            'taxable_income'        => $this->salaryCalculator->formatMinor($taxableMinor),
            'tax_result'            => $taxResult,
            'lines'                 => $lines,
            'warnings'              => $warnings,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     *
     * @return array<string, int>
     */
    public function totals(array $lines): array
    {
        $earnings   = 0;
        $deductions = 0;
        $tax        = 0;

        foreach ($lines as $line) {
            $amount = (int) ($line['amount_minor'] ?? 0);

            if ((string) $line['line_type'] === PayrollItemLineModel::TYPE_EARNING) {
                $earnings += $amount;
            } elseif ((string) $line['line_type'] === PayrollItemLineModel::TYPE_TAX) {
                $tax += $amount;
            } else {
                $deductions += $amount;
            }
        }

        return [
            'earnings_minor'   => $earnings,
            'deductions_minor' => $deductions,
            'tax_minor'        => $tax,
            'net_minor'        => $earnings - $deductions - $tax,
        ];
    }

    private function prorate(int $amountMinor, int $eligibleDays, int $periodDays): int
    {
        return $this->roundDiv($amountMinor * $eligibleDays, $periodDays);
    }

    private function roundDiv(int $numerator, int $denominator): int
    {
        if ($denominator === 0) {
            return 0;
        }

        $sign = (($numerator < 0) xor ($denominator < 0)) ? -1 : 1;
        $num  = abs($numerator);
        $den  = abs($denominator);

        return $sign * intdiv($num + intdiv($den, 2), $den);
    }

    private function daysBetween(string $start, string $end): int
    {
        $first = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $last  = DateTimeImmutable::createFromFormat('!Y-m-d', $end);

        if ($first === false || $last === false || $first->format('Y-m-d') !== $start || $last->format('Y-m-d') !== $end) {
            throw new InvalidArgumentException('Invalid payroll dates.');
        }

        if ($end < $start) {
            return 0;
        }

        return (int) $first->diff($last)->days + 1;
    }

    /**
     * @return list<string>
     */
    private function datesBetween(string $start, string $end): array
    {
        $dates  = [];
        $cursor = new DateTimeImmutable($start);
        $last   = new DateTimeImmutable($end);

        while ($cursor <= $last) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor  = $cursor->modify('+1 day');
        }

        return $dates;
    }

    private function formatDays(float $days): string
    {
        return number_format($days, 2, '.', '');
    }
}
