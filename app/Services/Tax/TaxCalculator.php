<?php

declare(strict_types=1);

namespace App\Services\Tax;

use App\Models\TaxExemptionModel;
use App\Services\Salary\SalaryCalculator;
use InvalidArgumentException;

/**
 * Deterministic, data-driven income tax calculation.
 *
 * The engine contains no tax rates, thresholds or legal interpretation. It
 * applies a configured rule set in this order:
 *
 * 1. threshold rules reduce taxable income by a fixed amount;
 * 2. exemption rules reduce taxable income by a fixed amount or percentage,
 *    optionally limited by limit_amount;
 * 3. progressive slabs are applied to the remaining taxable income;
 * 4. rebate rules reduce the calculated tax by a fixed amount or percentage,
 *    optionally limited by limit_amount;
 * 5. cap rules limit the final tax to a fixed amount or a percentage of the
 *    taxable income remaining after thresholds and exemptions.
 *
 * All money is integer paisa. An unsupported or malformed rule throws so a
 * payroll run cannot silently use an ambiguous tax configuration.
 */
final class TaxCalculator
{
    private SalaryCalculator $money;

    public function __construct(?SalaryCalculator $money = null)
    {
        $this->money = $money ?? new SalaryCalculator();
    }

    /**
     * @param list<array<string, mixed>> $slabs
     * @param list<array<string, mixed>> $exemptions
     *
     * @return array{
     *     taxable_income_minor: int,
     *     taxable_after_reductions_minor: int,
     *     threshold_minor: int,
     *     exemption_minor: int,
     *     gross_tax_minor: int,
     *     rebate_minor: int,
     *     cap_minor: int|null,
     *     tax_minor: int,
     *     taxable_income: string,
     *     taxable_after_reductions: string,
     *     threshold: string,
     *     exemption: string,
     *     gross_tax: string,
     *     rebate: string,
     *     cap: string|null,
     *     tax: string,
     *     slab_breakdown: list<array<string, mixed>>,
     *     rule_breakdown: list<array<string, mixed>>
     * }
     */
    public function calculate(int $taxableMinor, array $slabs, array $exemptions = []): array
    {
        if ($taxableMinor < 0) {
            throw new InvalidArgumentException('Taxable income cannot be negative.');
        }

        $normalisedSlabs = $this->normaliseSlabs($slabs);
        $normalisedRules = $this->normaliseExemptions($exemptions);

        $income       = $taxableMinor;
        $remaining    = $income;
        $threshold    = 0;
        $exemption    = 0;
        $ruleLines    = [];

        foreach ($normalisedRules as $rule) {
            if ($rule['rule_type'] !== TaxExemptionModel::TYPE_THRESHOLD) {
                continue;
            }

            $candidate = $this->ruleAmount($rule, $remaining, false);
            $applied   = min($candidate, $remaining);
            $remaining -= $applied;
            $threshold += $applied;

            $ruleLines[] = $this->ruleLine($rule, $applied);
        }

        foreach ($normalisedRules as $rule) {
            if ($rule['rule_type'] !== TaxExemptionModel::TYPE_EXEMPTION) {
                continue;
            }

            $candidate = $this->ruleAmount($rule, $remaining, true);
            $applied   = min($candidate, $remaining);
            $remaining -= $applied;
            $exemption += $applied;

            $ruleLines[] = $this->ruleLine($rule, $applied);
        }

        $grossTax      = 0;
        $slabBreakdown = [];

        foreach ($normalisedSlabs as $slab) {
            $lower = $slab['lower_minor'];
            $upper = $slab['upper_minor'];

            if ($remaining <= $lower) {
                continue;
            }

            $portion = ($upper === null ? $remaining : min($remaining, $upper)) - $lower;

            if ($portion <= 0) {
                continue;
            }

            $tax = $this->roundDiv($portion * $slab['rate_scaled'], 1000000);
            $grossTax += $tax;
            $slabBreakdown[] = [
                'lower_limit'     => $this->money->formatMinor($lower),
                'upper_limit'     => $upper === null ? null : $this->money->formatMinor($upper),
                'rate_percent'    => $slab['rate_percent'],
                'taxable_amount'  => $this->money->formatMinor($portion),
                'tax_amount'      => $this->money->formatMinor($tax),
                'taxable_minor'   => $portion,
                'tax_minor'       => $tax,
            ];
        }

        $tax = $grossTax;
        $rebate = 0;

        foreach ($normalisedRules as $rule) {
            if ($rule['rule_type'] !== TaxExemptionModel::TYPE_REBATE) {
                continue;
            }

            $candidate = $this->ruleAmount($rule, $tax, true);
            $applied   = min($candidate, $tax);
            $tax -= $applied;
            $rebate += $applied;

            $ruleLines[] = $this->ruleLine($rule, $applied);
        }

        $cap = null;

        foreach ($normalisedRules as $rule) {
            if ($rule['rule_type'] !== TaxExemptionModel::TYPE_CAP) {
                continue;
            }

            $candidate = $this->ruleAmount($rule, $remaining, true);
            $cap       = $cap === null ? $candidate : min($cap, $candidate);

            $ruleLines[] = $this->ruleLine($rule, $candidate);
        }

        if ($cap !== null) {
            $tax = min($tax, $cap);
        }

        return [
            'taxable_income_minor'           => $income,
            'taxable_after_reductions_minor' => $remaining,
            'threshold_minor'                => $threshold,
            'exemption_minor'                => $exemption,
            'gross_tax_minor'                => $grossTax,
            'rebate_minor'                   => $rebate,
            'cap_minor'                      => $cap,
            'tax_minor'                      => $tax,
            'taxable_income'                 => $this->money->formatMinor($income),
            'taxable_after_reductions'       => $this->money->formatMinor($remaining),
            'threshold'                      => $this->money->formatMinor($threshold),
            'exemption'                      => $this->money->formatMinor($exemption),
            'gross_tax'                      => $this->money->formatMinor($grossTax),
            'rebate'                         => $this->money->formatMinor($rebate),
            'cap'                            => $cap === null ? null : $this->money->formatMinor($cap),
            'tax'                            => $this->money->formatMinor($tax),
            'slab_breakdown'                 => $slabBreakdown,
            'rule_breakdown'                 => $ruleLines,
        ];
    }

    /**
     * Validate and normalise slabs for storage and activation.
     *
     * @param list<array<string, mixed>> $slabs
     *
     * @return list<array<string, mixed>>
     */
    public function normaliseSlabs(array $slabs): array
    {
        $normalised = [];

        foreach ($slabs as $slab) {
            $lower = $this->money->toMinor($slab['lower_limit'] ?? null);
            $rate  = $this->money->rateToScaled($slab['rate_percent'] ?? null);

            if ($lower === null) {
                throw new InvalidArgumentException('A tax slab has an invalid lower limit.');
            }

            if ($rate === null) {
                throw new InvalidArgumentException('A tax slab has an invalid rate percentage.');
            }

            $upperRaw = $slab['upper_limit'] ?? null;
            $upper    = null;

            if ($upperRaw !== null && trim((string) $upperRaw) !== '') {
                $upper = $this->money->toMinor($upperRaw);

                if ($upper === null) {
                    throw new InvalidArgumentException('A tax slab has an invalid upper limit.');
                }

                if ($upper <= $lower) {
                    throw new InvalidArgumentException('A tax slab upper limit must be greater than its lower limit.');
                }
            }

            $normalised[] = [
                'lower_minor'   => $lower,
                'upper_minor'   => $upper,
                'rate_scaled'   => $rate,
                'rate_percent'  => trim((string) $slab['rate_percent']),
                'display_order' => (int) ($slab['display_order'] ?? 0),
                'id'            => (int) ($slab['id'] ?? 0),
            ];
        }

        usort($normalised, static function (array $a, array $b): int {
            if ($a['lower_minor'] !== $b['lower_minor']) {
                return $a['lower_minor'] <=> $b['lower_minor'];
            }

            if ($a['display_order'] !== $b['display_order']) {
                return $a['display_order'] <=> $b['display_order'];
            }

            return $a['id'] <=> $b['id'];
        });

        $previousUpper = null;
        $hasPrevious   = false;

        foreach ($normalised as $slab) {
            if ($hasPrevious) {
                if ($previousUpper === null) {
                    throw new InvalidArgumentException('Only the final tax slab may have no upper limit.');
                }

                if ($slab['lower_minor'] < $previousUpper) {
                    throw new InvalidArgumentException('Tax slabs must not overlap.');
                }
            }

            $previousUpper = $slab['upper_minor'];
            $hasPrevious   = true;
        }

        return $normalised;
    }

    /**
     * @param list<array<string, mixed>> $exemptions
     *
     * @return list<array<string, mixed>>
     */
    public function normaliseExemptions(array $exemptions): array
    {
        $normalised = [];

        foreach ($exemptions as $rule) {
            $type = (string) ($rule['rule_type'] ?? '');

            if (! in_array($type, TaxExemptionModel::TYPES, true)) {
                throw new InvalidArgumentException('Unsupported tax rule type: ' . $type);
            }

            $amountRaw = $rule['amount'] ?? null;
            $percentRaw = $rule['percentage'] ?? null;
            $limitRaw = $rule['limit_amount'] ?? null;

            $hasAmount  = $amountRaw !== null && trim((string) $amountRaw) !== '';
            $hasPercent = $percentRaw !== null && trim((string) $percentRaw) !== '';

            $amount  = $hasAmount ? $this->money->toMinor($amountRaw) : null;
            $percent = $hasPercent ? $this->money->rateToScaled($percentRaw) : null;
            $limit   = $limitRaw !== null && trim((string) $limitRaw) !== ''
                ? $this->money->toMinor($limitRaw)
                : null;

            if ($hasAmount && $amount === null) {
                throw new InvalidArgumentException('A tax rule has an invalid amount.');
            }

            if ($hasPercent && $percent === null) {
                throw new InvalidArgumentException('A tax rule has an invalid percentage.');
            }

            if ($limitRaw !== null && trim((string) $limitRaw) !== '' && $limit === null) {
                throw new InvalidArgumentException('A tax rule has an invalid limit amount.');
            }

            if ($type === TaxExemptionModel::TYPE_THRESHOLD) {
                if (! $hasAmount || $hasPercent) {
                    throw new InvalidArgumentException('A threshold rule requires a fixed amount and no percentage.');
                }
            } elseif ($hasAmount === $hasPercent) {
                throw new InvalidArgumentException('A tax rule must provide exactly one of amount or percentage.');
            }

            $normalised[] = [
                'id'           => (int) ($rule['id'] ?? 0),
                'rule_code'    => (string) ($rule['rule_code'] ?? ''),
                'description'  => (string) ($rule['description'] ?? ''),
                'rule_type'    => $type,
                'amount_minor' => $amount,
                'percent_scaled' => $percent,
                'limit_minor'  => $limit,
            ];
        }

        return $normalised;
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function ruleAmount(array $rule, int $baseMinor, bool $allowPercentage): int
    {
        if ($rule['amount_minor'] !== null) {
            $candidate = $rule['amount_minor'];
        } elseif ($allowPercentage && $rule['percent_scaled'] !== null) {
            $candidate = $this->roundDiv($baseMinor * $rule['percent_scaled'], 1000000);
        } else {
            throw new InvalidArgumentException('A tax rule cannot be evaluated against this base.');
        }

        if ($rule['limit_minor'] !== null) {
            $candidate = min($candidate, $rule['limit_minor']);
        }

        return max(0, $candidate);
    }

    /**
     * @param array<string, mixed> $rule
     *
     * @return array<string, mixed>
     */
    private function ruleLine(array $rule, int $appliedMinor): array
    {
        return [
            'rule_code'       => $rule['rule_code'],
            'description'     => $rule['description'],
            'rule_type'       => $rule['rule_type'],
            'applied_minor'   => $appliedMinor,
            'applied_amount'  => $this->money->formatMinor($appliedMinor),
        ];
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
}
