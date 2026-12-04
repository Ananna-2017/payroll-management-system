<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Payroll\PayrollCalculator;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

/**
 * @internal
 */
final class PayrollCalculatorTest extends CIUnitTestCase
{
    private PayrollCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new PayrollCalculator();
    }

    public function testFullMonthWithoutAttendancePaysFullSalaryAndWarns(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [],
            [],
        );

        $this->assertSame(31, $result['period_days']);
        $this->assertSame(31, $result['eligible_days']);
        $this->assertSame(31.0, $result['paid_days']);
        $this->assertSame(0.0, $result['unpaid_days']);
        $this->assertSame('31000.00', $result['gross_earnings']);
        $this->assertSame('0.00', $result['total_deductions']);
        $this->assertSame('31000.00', $result['net_salary']);
        $this->assertSame('1000.00', $result['daily_rate']);
        $this->assertSame('missing_attendance', $result['warnings'][0]['code']);
        $this->assertStringContainsString('31 day(s)', $result['warnings'][0]['message']);
    }

    public function testJoiningMidMonthProratesSalaryByEmploymentDays(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-16',
            null,
            '31000.00',
            [],
            [],
            [],
        );

        $this->assertSame(16, $result['eligible_days']);
        $this->assertSame('16000.00', $result['gross_earnings']);
        $this->assertSame('16000.00', $result['net_salary']);
        $this->assertSame(16.0, $result['paid_days']);
    }

    public function testExitMidMonthProratesSalaryByEmploymentDays(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            '2024-01-15',
            '31000.00',
            [],
            [],
            [],
        );

        $this->assertSame(15, $result['eligible_days']);
        $this->assertSame('15000.00', $result['gross_earnings']);
        $this->assertSame('15000.00', $result['net_salary']);
    }

    public function testAbsentDaysAreDeductedAtDailyGrossRate(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [
                '2024-01-05' => ['status' => 'absent'],
                '2024-01-06' => ['status' => 'absent'],
            ],
            [],
        );

        $this->assertSame(29.0, $result['paid_days']);
        $this->assertSame(2.0, $result['unpaid_days']);
        $this->assertSame('2000.00', $result['total_deductions']);
        $this->assertSame('29000.00', $result['net_salary']);
        $this->assertSame('2000.00', $result['unpaid_deduction']);

        $attendanceLine = $this->lineOfType($result['lines'], 'attendance_deduction');
        $this->assertNotNull($attendanceLine);
        $this->assertSame(200000, $attendanceLine['amount_minor']);
        $this->assertSame('2.00', $attendanceLine['calculation_details']['unpaid_days']);
    }

    public function testHalfDayDeductsHalfDailyRate(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            ['2024-01-05' => ['status' => 'half_day']],
            [],
        );

        $this->assertSame(30.5, $result['paid_days']);
        $this->assertSame(0.5, $result['unpaid_days']);
        $this->assertSame('500.00', $result['total_deductions']);
        $this->assertSame('30500.00', $result['net_salary']);
    }

    public function testHolidayAndWeeklyOffAreNotDeducted(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [
                '2024-01-05' => ['status' => 'holiday'],
                '2024-01-06' => ['status' => 'weekly_off'],
            ],
            [],
        );

        $this->assertSame(0.0, $result['unpaid_days']);
        $this->assertSame('0.00', $result['total_deductions']);
        $this->assertSame('31000.00', $result['net_salary']);
        $this->assertSame(2.0, $result['attendance_days']);
    }

    public function testUnpaidLeaveIsDeductedOnceWhenAttendanceIsAlsoLeave(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [
                '2024-01-10' => ['status' => 'leave'],
                '2024-01-11' => ['status' => 'leave'],
            ],
            [
                '2024-01-10' => ['is_paid' => false, 'name' => 'Leave Without Pay (LWP)'],
                '2024-01-11' => ['is_paid' => false, 'name' => 'Leave Without Pay (LWP)'],
            ],
        );

        $this->assertSame(2.0, $result['unpaid_days']);
        $this->assertSame('2000.00', $result['total_deductions']);
        $this->assertSame('29000.00', $result['net_salary']);
    }

    public function testApprovedLeaveTakesPrecedenceOverConflictingAttendanceStatus(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [
                '2024-01-10' => ['status' => 'absent'],
                '2024-01-11' => ['status' => 'absent'],
            ],
            [
                '2024-01-10' => ['is_paid' => false, 'name' => 'Leave Without Pay (LWP)'],
                '2024-01-11' => ['is_paid' => false, 'name' => 'Leave Without Pay (LWP)'],
            ],
        );

        // The leave record wins, so absence is not deducted a second time.
        $this->assertSame(2.0, $result['unpaid_days']);
        $this->assertSame('2000.00', $result['total_deductions']);
        $this->assertSame('29000.00', $result['net_salary']);
    }

    public function testPaidLeaveDoesNotReducePay(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            ['2024-01-10' => ['status' => 'leave']],
            ['2024-01-10' => ['is_paid' => true, 'name' => 'Casual Leave']],
        );

        $this->assertSame(0.0, $result['unpaid_days']);
        $this->assertSame('0.00', $result['total_deductions']);
        $this->assertSame('31000.00', $result['net_salary']);
    }

    public function testUnpaidLeaveWithoutAttendanceProjectionIsDeductedAndWarned(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [],
            ['2024-01-10' => ['is_paid' => false, 'name' => 'Leave Without Pay (LWP)']],
        );

        $this->assertSame(1.0, $result['unpaid_days']);
        $this->assertSame('1000.00', $result['total_deductions']);
        $this->assertContains('leave_without_attendance', array_column($result['warnings'], 'code'));
    }

    public function testAttendanceAfterCutoffIsIgnored(): void
    {
        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-15',
            '2024-01-01',
            null,
            '31000.00',
            [],
            ['2024-01-20' => ['status' => 'absent']],
            [],
        );

        $this->assertSame(0.0, $result['unpaid_days']);
        $this->assertSame('31000.00', $result['net_salary']);

        // Only days inside the cutoff window can be missing.
        $this->assertSame('missing_attendance', $result['warnings'][0]['code']);
        $this->assertStringContainsString('15 day(s)', $result['warnings'][0]['message']);
    }

    public function testRecurringComponentsAreProratedAndDeducted(): void
    {
        $items = [
            [
                'component_code'   => 'HRA',
                'component_name'   => 'House Rent',
                'component_type'   => 'earning',
                'calculation_type' => 'fixed',
                'amount'           => '5000.00',
                'percentage'       => null,
                'taxable'          => 1,
                'taxable_override' => null,
                'display_order'    => 10,
            ],
            [
                'component_code'   => 'PF',
                'component_name'   => 'Provident Fund',
                'component_type'   => 'deduction',
                'calculation_type' => 'fixed',
                'amount'           => '1000.00',
                'percentage'       => null,
                'taxable'          => 0,
                'taxable_override' => null,
                'display_order'    => 20,
            ],
        ];

        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            $items,
            ['2024-01-05' => ['status' => 'absent']],
            [],
        );

        $this->assertSame('36000.00', $result['full_monthly_gross']);
        $this->assertSame('1161.29', $result['daily_rate']);
        $this->assertSame('36000.00', $result['gross_earnings']);
        $this->assertSame('2161.29', $result['total_deductions']);
        $this->assertSame('33838.71', $result['net_salary']);
    }

    public function testNegativeNetSalaryRaisesWarning(): void
    {
        $items = [[
            'component_code'   => 'LOAN',
            'component_name'   => 'Loan repayment',
            'component_type'   => 'deduction',
            'calculation_type' => 'fixed',
            'amount'           => '2000.00',
            'percentage'       => null,
            'taxable'          => 0,
            'taxable_override' => null,
            'display_order'    => 10,
        ]];

        $result = $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '1000.00',
            $items,
            [],
            [],
        );

        $this->assertSame('-1000.00', $result['net_salary']);
        $this->assertContains('negative_net_salary', array_column($result['warnings'], 'code'));
    }

    public function testUnsupportedDayPolicyIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator->calculate(
            '2024-01-01',
            '2024-01-31',
            '2024-01-31',
            '2024-01-01',
            null,
            '31000.00',
            [],
            [],
            [],
            'working_days',
        );
    }

    /**
     * @param list<array<string, mixed>> $lines
     *
     * @return array<string, mixed>|null
     */
    private function lineOfType(array $lines, string $type): ?array
    {
        foreach ($lines as $line) {
            if ((string) $line['line_type'] === $type) {
                return $line;
            }
        }

        return null;
    }
}
