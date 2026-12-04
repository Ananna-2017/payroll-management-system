<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Tax\TaxCalculator;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

/**
 * @internal
 */
final class TaxCalculatorTest extends CIUnitTestCase
{
    private TaxCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new TaxCalculator();
    }

    public function testProgressiveSlabsCalculateEachPortionOnce(): void
    {
        $result = $this->calculator->calculate(
            250000_00,
            [
                ['lower_limit' => '0.00', 'upper_limit' => '100000.00', 'rate_percent' => '0.0000', 'display_order' => 1],
                ['lower_limit' => '100000.00', 'upper_limit' => '200000.00', 'rate_percent' => '10.0000', 'display_order' => 2],
                ['lower_limit' => '200000.00', 'upper_limit' => null, 'rate_percent' => '20.0000', 'display_order' => 3],
            ],
        );

        $this->assertSame(20000_00, $result['gross_tax_minor']);
        $this->assertSame(20000_00, $result['tax_minor']);
        $this->assertSame('20000.00', $result['tax']);
        $this->assertCount(3, $result['slab_breakdown']);
    }

    public function testSlabBoundariesAreNotTaxedTwice(): void
    {
        $slabs = [
            ['lower_limit' => '0.00', 'upper_limit' => '100000.00', 'rate_percent' => '0.0000', 'display_order' => 1],
            ['lower_limit' => '100000.00', 'upper_limit' => '200000.00', 'rate_percent' => '10.0000', 'display_order' => 2],
            ['lower_limit' => '200000.00', 'upper_limit' => null, 'rate_percent' => '20.0000', 'display_order' => 3],
        ];

        $atThreshold = $this->calculator->calculate(100000_00, $slabs);
        $this->assertSame(0, $atThreshold['tax_minor']);

        $atBoundary = $this->calculator->calculate(200000_00, $slabs);
        $this->assertSame(10000_00, $atBoundary['tax_minor']);

        $onePaisaOver = $this->calculator->calculate(200000_01, $slabs);
        $this->assertSame(10000_00, $onePaisaOver['tax_minor']);
    }

    public function testThresholdExemptionRebateAndCapAreAppliedInOrder(): void
    {
        $result = $this->calculator->calculate(
            300000_00,
            [
                ['lower_limit' => '0.00', 'upper_limit' => null, 'rate_percent' => '10.0000', 'display_order' => 1],
            ],
            [
                [
                    'rule_code'  => 'THRESHOLD',
                    'description' => 'Configured tax-free amount',
                    'rule_type'  => 'threshold',
                    'amount'     => '50000.00',
                ],
                [
                    'rule_code'  => 'EXEMPT_PCT',
                    'description' => 'Configured percentage exemption',
                    'rule_type'  => 'exemption',
                    'percentage' => '10.0000',
                    'limit_amount' => '20000.00',
                ],
                [
                    'rule_code'  => 'REBATE_PCT',
                    'description' => 'Configured rebate',
                    'rule_type'  => 'rebate',
                    'percentage' => '5.0000',
                ],
                [
                    'rule_code'  => 'CAP',
                    'description' => 'Configured maximum tax',
                    'rule_type'  => 'cap',
                    'amount'     => '15000.00',
                ],
            ],
        );

        // 300000 - 50000 threshold = 250000; 10% exemption capped at 20000 =
        // 230000 taxable; 10% tax = 23000; 5% rebate = 1150; tax 21850,
        // capped at 15000.
        $this->assertSame(50000_00, $result['threshold_minor']);
        $this->assertSame(20000_00, $result['exemption_minor']);
        $this->assertSame(230000_00, $result['taxable_after_reductions_minor']);
        $this->assertSame(23000_00, $result['gross_tax_minor']);
        $this->assertSame(1150_00, $result['rebate_minor']);
        $this->assertSame(15000_00, $result['cap_minor']);
        $this->assertSame(15000_00, $result['tax_minor']);
    }

    public function testExemptionsCannotReduceTaxableIncomeBelowZero(): void
    {
        $result = $this->calculator->calculate(
            10000_00,
            [
                ['lower_limit' => '0.00', 'upper_limit' => null, 'rate_percent' => '10.0000', 'display_order' => 1],
            ],
            [
                [
                    'rule_code'  => 'BIG_EXEMPTION',
                    'description' => 'Larger than income',
                    'rule_type'  => 'exemption',
                    'amount'     => '50000.00',
                ],
            ],
        );

        $this->assertSame(0, $result['taxable_after_reductions_minor']);
        $this->assertSame(0, $result['tax_minor']);
    }

    public function testOverlappingSlabsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not overlap');

        $this->calculator->calculate(
            100000_00,
            [
                ['lower_limit' => '0.00', 'upper_limit' => '100000.00', 'rate_percent' => '5.0000'],
                ['lower_limit' => '50000.00', 'upper_limit' => null, 'rate_percent' => '10.0000'],
            ],
        );
    }

    public function testOnlyTheFinalSlabMayBeUnbounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Only the final tax slab may have no upper limit');

        $this->calculator->calculate(
            100000_00,
            [
                ['lower_limit' => '0.00', 'upper_limit' => null, 'rate_percent' => '5.0000'],
                ['lower_limit' => '100000.00', 'upper_limit' => null, 'rate_percent' => '10.0000'],
            ],
        );
    }

    public function testRulesRequireExactlyOneOfAmountOrPercentage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('exactly one of amount or percentage');

        $this->calculator->calculate(
            100000_00,
            [['lower_limit' => '0.00', 'upper_limit' => null, 'rate_percent' => '10.0000']],
            [
                [
                    'rule_code'  => 'BOTH',
                    'description' => 'Invalid rule',
                    'rule_type'  => 'exemption',
                    'amount'     => '1000.00',
                    'percentage' => '10.0000',
                ],
            ],
        );
    }

    public function testUnknownRuleTypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported tax rule type');

        $this->calculator->calculate(
            100000_00,
            [['lower_limit' => '0.00', 'upper_limit' => null, 'rate_percent' => '10.0000']],
            [
                [
                    'rule_code'  => 'UNKNOWN',
                    'description' => 'Invalid rule',
                    'rule_type'  => 'magic',
                    'amount'     => '1000.00',
                ],
            ],
        );
    }

    public function testNoSlabsProducesZeroTax(): void
    {
        $result = $this->calculator->calculate(100000_00, []);

        $this->assertSame(0, $result['gross_tax_minor']);
        $this->assertSame(0, $result['tax_minor']);
        $this->assertSame('0.00', $result['tax']);
    }
}
