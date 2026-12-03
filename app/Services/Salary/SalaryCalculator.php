<?php

declare(strict_types=1);

namespace App\Services\Salary;

/**
 * Decimal-safe salary component arithmetic.
 *
 * All money is calculated in paisa (integer cents) so payroll previews never
 * depend on floating-point rounding. Display formatting is separate.
 */
final class SalaryCalculator
{
    public const MAX_MINOR = 999999999999; // DECIMAL(12,2)

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{
     *     basic_minor: int,
     *     basic: string,
     *     lines: list<array<string, mixed>>,
     *     earnings_minor: int,
     *     deductions_minor: int,
     *     gross_minor: int,
     *     net_minor: int,
     *     taxable_minor: int,
     *     earnings: string,
     *     deductions: string,
     *     gross: string,
     *     net: string,
     *     taxable: string
     * }
     */
    public function calculate(string $basicSalary, array $items): array
    {
        $basicMinor = $this->toMinor($basicSalary) ?? 0;
        $lines      = [];
        $earnings   = 0;
        $deductions = 0;
        $taxable    = 0;

        foreach ($items as $item) {
            $minor = $this->amountForItem($item, $basicMinor);

            if ($minor === null) {
                continue;
            }

            $type = (string) ($item['component_type'] ?? '');

            if ($type !== 'earning' && $type !== 'deduction') {
                continue;
            }

            $effectiveTaxable = $this->effectiveTaxable($item);

            if ($type === 'earning') {
                $earnings += $minor;

                if ($effectiveTaxable) {
                    $taxable += $minor;
                }
            } else {
                $deductions += $minor;
            }

            $lines[] = array_merge($item, [
                'amount_minor'     => $minor,
                'amount_formatted' => $this->formatMinor($minor),
                'effective_taxable' => $effectiveTaxable,
            ]);
        }

        $gross = $basicMinor + $earnings;
        $net   = $gross - $deductions;

        return [
            'basic_minor'      => $basicMinor,
            'basic'            => $this->formatMinor($basicMinor),
            'lines'            => $lines,
            'earnings_minor'   => $earnings,
            'deductions_minor' => $deductions,
            'gross_minor'      => $gross,
            'net_minor'        => $net,
            // Basic salary is treated as taxable in the MVP preview.
            'taxable_minor'    => $basicMinor + $taxable,
            'earnings'         => $this->formatMinor($earnings),
            'deductions'       => $this->formatMinor($deductions),
            'gross'            => $this->formatMinor($gross),
            'net'              => $this->formatMinor($net),
            'taxable'          => $this->formatMinor($basicMinor + $taxable),
        ];
    }

    /**
     * Parse a DECIMAL(12,2) money string into paisa.
     */
    public function toMinor(string|int|float|null $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '' || preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $value, $matches) !== 1) {
            return null;
        }

        $minor = ((int) $matches[1] * 100)
            + (int) str_pad($matches[2] ?? '', 2, '0');

        return $minor > self::MAX_MINOR ? null : $minor;
    }

    /**
     * Parse a percentage rate into ten-thousandths of a percent.
     */
    public function rateToScaled(string|int|float|null $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '' || preg_match('/^(\d{1,3})(?:\.(\d{1,4}))?$/', $value, $matches) !== 1) {
            return null;
        }

        $rate = ((int) $matches[1] * 10000)
            + (int) str_pad($matches[2] ?? '', 4, '0');

        return $rate > 1000000 ? null : $rate;
    }

    /**
     * @param array<string, mixed> $item
     */
    public function amountForItem(array $item, int $basicMinor): ?int
    {
        $calculationType = (string) ($item['calculation_type'] ?? '');

        if ($calculationType === 'fixed') {
            return $this->toMinor($item['amount'] ?? null);
        }

        if ($calculationType === 'percentage') {
            $rate = $this->rateToScaled($item['percentage'] ?? null);

            if ($rate === null) {
                return null;
            }

            $denominator = 1000000; // 100 percent * 10,000 scale.
            $numerator   = $basicMinor * $rate;

            return intdiv($numerator + intdiv($denominator, 2), $denominator);
        }

        return null;
    }

    public function formatMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs  = abs($minor);

        return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function effectiveTaxable(array $item): bool
    {
        $override = $item['taxable_override'] ?? null;

        if ($override !== null && $override !== '') {
            return (int) $override === 1;
        }

        return (int) ($item['taxable'] ?? 0) === 1;
    }
}
