<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Salary\SalaryCalculator;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SalaryCalculatorTest extends CIUnitTestCase
{
    private SalaryCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new SalaryCalculator();
    }

    public function testFixedAndPercentageItemsProduceExactTotals(): void
    {
        $result = $this->calculator->calculate('50000.00', [
            [
                'component_type'   => 'earning',
                'calculation_type' => 'fixed',
                'amount'           => '10000.00',
                'percentage'       => null,
                'taxable'          => 1,
                'taxable_override' => null,
            ],
            [
                'component_type'   => 'earning',
                'calculation_type' => 'fixed',
                'amount'           => '2000.00',
                'percentage'       => null,
                'taxable'          => 1,
                'taxable_override' => 0,
            ],
            [
                'component_type'   => 'deduction',
                'calculation_type' => 'percentage',
                'amount'           => null,
                'percentage'       => '5.0000',
                'taxable'          => 0,
                'taxable_override' => null,
            ],
        ]);

        $this->assertSame(5000000, $result['basic_minor']);
        $this->assertSame(1200000, $result['earnings_minor']);
        $this->assertSame(250000, $result['deductions_minor']);
        $this->assertSame(6200000, $result['gross_minor']);
        $this->assertSame(5950000, $result['net_minor']);
        $this->assertSame(6000000, $result['taxable_minor']);

        $this->assertSame('62000.00', $result['gross']);
        $this->assertSame('2500.00', $result['deductions']);
        $this->assertSame('59500.00', $result['net']);
        $this->assertSame('60000.00', $result['taxable']);
    }

    public function testPercentageUsesRoundedPaisaArithmetic(): void
    {
        $result = $this->calculator->calculate('10000.01', [
            [
                'component_type'   => 'earning',
                'calculation_type' => 'percentage',
                'amount'           => null,
                'percentage'       => '33.3333',
                'taxable'          => 1,
                'taxable_override' => null,
            ],
        ]);

        $this->assertSame(333333, $result['earnings_minor']);
        $this->assertSame('3333.33', $result['earnings']);
        $this->assertSame('13333.34', $result['taxable']);
    }

    public function testTaxableOverrideReplacesComponentDefault(): void
    {
        $result = $this->calculator->calculate('1000.00', [
            [
                'component_type'   => 'earning',
                'calculation_type' => 'fixed',
                'amount'           => '500.00',
                'percentage'       => null,
                'taxable'          => 0,
                'taxable_override' => 1,
            ],
            [
                'component_type'   => 'earning',
                'calculation_type' => 'fixed',
                'amount'           => '300.00',
                'percentage'       => null,
                'taxable'          => 1,
                'taxable_override' => 0,
            ],
        ]);

        // Only basic + the override-to-taxable line is taxable.
        $this->assertSame(150000, $result['taxable_minor']);
        $this->assertSame(180000, $result['gross_minor']);
    }

    public function testInvalidMoneyAndRatesAreRejected(): void
    {
        $this->assertNull($this->calculator->toMinor('abc'));
        $this->assertNull($this->calculator->toMinor('10000000000.00'));
        $this->assertNull($this->calculator->toMinor('-5.00'));
        $this->assertNull($this->calculator->rateToScaled('100.0001'));
        $this->assertSame(0, $this->calculator->toMinor('0'));
        $this->assertSame(1000000, $this->calculator->rateToScaled('100.0000'));
        $this->assertSame('123.45', $this->calculator->formatMinor(12345));
    }
}
