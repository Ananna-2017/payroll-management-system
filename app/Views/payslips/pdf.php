<?php
/**
 * Standalone payslip document rendered by Dompdf.
 *
 * @var array<string, mixed> $item
 * @var array<string, mixed> $company
 */
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn (mixed $value): string => 'BDT ' . number_format((float) ($value ?? 0), 2, '.', ',');
$date = static function (mixed $value): string {
    if ($value === null || $value === '') {
        return '—';
    }

    $timestamp = strtotime((string) $value);

    return $timestamp === false ? '—' : date('d M Y', $timestamp);
};

$earnings   = [];
$deductions = [];

foreach ($item['lines'] as $line) {
    if ((string) $line['line_type'] === \App\Models\PayrollItemLineModel::TYPE_EARNING) {
        $earnings[] = $line;
    } elseif ((string) $line['line_type'] !== \App\Models\PayrollItemLineModel::TYPE_TAX) {
        $deductions[] = $line;
    }
}

$deductionTotal = 0.0;
foreach ($deductions as $line) {
    $deductionTotal += (float) $line['amount'];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip <?= $e($item['period_code']) ?> · <?= $e($item['employee_code_snapshot']) ?></title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: "DejaVu Sans", sans-serif; color: #1f2933; font-size: 11px; margin: 0; }
        .header { width: 100%; border-bottom: 2px solid #1f2933; padding-bottom: 10px; margin-bottom: 14px; }
        .header td { vertical-align: top; }
        .company { font-size: 18px; font-weight: bold; }
        .muted { color: #667085; }
        .small { font-size: 9.5px; }
        .right { text-align: right; }
        .title { font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { padding: 3px 0; vertical-align: top; }
        .meta .label { color: #667085; font-size: 9px; text-transform: uppercase; }
        .columns { width: 100%; border-collapse: collapse; }
        .columns > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 6px; }
        .columns > tbody > tr > td:first-child { padding-left: 0; }
        .columns > tbody > tr > td:last-child { padding-right: 0; }
        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; border-bottom: 1px solid #d0d5dd; padding-bottom: 4px; margin: 0 0 6px; }
        table.lines { width: 100%; border-collapse: collapse; }
        table.lines th { text-align: left; color: #667085; font-size: 9px; text-transform: uppercase; padding: 4px 0; border-bottom: 1px solid #eaecf0; }
        table.lines td { padding: 4px 0; border-bottom: 1px solid #f2f4f7; }
        table.lines .amount { text-align: right; white-space: nowrap; }
        table.lines tfoot td { font-weight: bold; border-top: 1px solid #98a2b3; border-bottom: 0; padding-top: 5px; }
        .net { margin-top: 16px; border: 1px solid #1f2933; padding: 10px 12px; }
        .net table { width: 100%; border-collapse: collapse; }
        .net .net-amount { font-size: 17px; font-weight: bold; text-align: right; }
        .note { margin-top: 12px; color: #667085; font-size: 9px; line-height: 1.5; }
        .tax { margin-top: 12px; border: 1px solid #d0d5dd; background: #f9fafb; padding: 8px 10px; font-size: 9.5px; }
        .badge { display: inline-block; border: 1px solid #98a2b3; padding: 1px 6px; font-size: 9px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="company"><?= $e($company['company_name'] ?? 'Payroll Management') ?></div>
                <?php if (! empty($company['address'])): ?>
                    <div class="muted small"><?= nl2br($e($company['address'])) ?></div>
                <?php endif; ?>
                <div class="muted small">
                    <?= ! empty($company['phone']) ? $e($company['phone']) : '' ?>
                    <?= ! empty($company['email']) ? ' · ' . $e($company['email']) : '' ?>
                </div>
            </td>
            <td class="right">
                <div class="title">Payslip</div>
                <div><?= $e($item['period_code']) ?></div>
                <div class="muted small"><?= $e($date($item['period_start'])) ?> – <?= $e($date($item['period_end'])) ?></div>
                <div class="muted small">Run #<?= $e($item['run_number']) ?></div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td>
                <div class="label">Employee</div>
                <div><strong><?= $e($item['employee_name_snapshot']) ?></strong></div>
                <div class="muted small"><?= $e($item['employee_code_snapshot']) ?></div>
            </td>
            <td>
                <div class="label">Department</div>
                <div><?= $item['department_snapshot'] !== null ? $e($item['department_snapshot']) : '—' ?></div>
                <div class="label">Designation</div>
                <div><?= $item['designation_snapshot'] !== null ? $e($item['designation_snapshot']) : '—' ?></div>
            </td>
            <td>
                <div class="label">Paid / unpaid days</div>
                <div><?= $e(number_format((float) $item['paid_days'], 2)) ?> / <?= $e(number_format((float) $item['unpaid_days'], 2)) ?></div>
                <div class="label">Payment status</div>
                <div><?= $e(\App\Models\PayrollItemModel::paymentLabel((string) $item['payment_status'])) ?>
                    <?= $item['payment_date'] !== null ? ' · ' . $e($date($item['payment_date'])) : '' ?></div>
            </td>
        </tr>
    </table>

    <table class="columns">
        <tr>
            <td>
                <h2>Earnings</h2>
                <table class="lines">
                    <thead>
                        <tr><th>Component</th><th class="amount">Amount</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($earnings === []): ?>
                            <tr><td colspan="2" class="muted">No earnings recorded.</td></tr>
                        <?php else: ?>
                            <?php foreach ($earnings as $line): ?>
                                <tr>
                                    <td>
                                        <?= $e($line['component_name_snapshot']) ?>
                                        <span class="muted small">(<?= $e($line['component_code_snapshot']) ?>)</span>
                                    </td>
                                    <td class="amount"><?= $e($money($line['amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr><td>Gross earnings</td><td class="amount"><?= $e($money($item['gross_earnings'])) ?></td></tr>
                    </tfoot>
                </table>
            </td>
            <td>
                <h2>Deductions</h2>
                <table class="lines">
                    <thead>
                        <tr><th>Component</th><th class="amount">Amount</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($deductions === []): ?>
                            <tr><td colspan="2" class="muted">No deductions recorded.</td></tr>
                        <?php else: ?>
                            <?php foreach ($deductions as $line): ?>
                                <tr>
                                    <td>
                                        <?= $e($line['component_name_snapshot']) ?>
                                        <span class="muted small">(<?= $e($line['component_code_snapshot']) ?>)</span>
                                    </td>
                                    <td class="amount"><?= $e($money($line['amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <tr>
                            <td>Income tax</td>
                            <td class="amount"><?= $e($money($item['income_tax'])) ?></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total deductions and tax</td>
                            <td class="amount"><?= $e($money(number_format($deductionTotal + (float) $item['income_tax'], 2, '.', ''))) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </td>
        </tr>
    </table>

    <div class="net">
        <table>
            <tr>
                <td>
                    <div class="muted small">Gross <?= $e($money($item['gross_earnings'])) ?></div>
                    <div class="muted small">
                        Deductions <?= $e($money($item['total_deductions'])) ?>
                        · Tax <?= $e($money($item['income_tax'])) ?>
                    </div>
                </td>
                <td class="right">
                    <div class="muted small">NET PAY</div>
                    <div class="net-amount"><?= $e($money($item['net_salary'])) ?></div>
                </td>
            </tr>
        </table>
    </div>

    <?php if (is_array($item['tax_snapshot'] ?? null) && $item['tax_snapshot'] !== []): ?>
        <?php $taxCalc = is_array($item['tax_snapshot']['calculation'] ?? null) ? $item['tax_snapshot']['calculation'] : []; ?>
        <div class="tax">
            <strong>Tax snapshot:</strong>
            <?= $e((string) ($item['tax_snapshot']['version_label'] ?? 'Rule set')) ?>
            <?php if (! empty($item['tax_snapshot']['tax_year'])): ?>
                (<?= $e((string) $item['tax_snapshot']['tax_year']) ?>)
            <?php endif; ?>
            · Taxable income <?= $e($money($taxCalc['taxable_income'] ?? '0.00')) ?>
            · Rule tax <?= $e($money($taxCalc['tax'] ?? '0.00')) ?>
            · Final tax <?= $e($money($item['income_tax'])) ?>
            <?php if (! empty($item['tax_override_reason'])): ?>
                · Override: <?= $e((string) $item['tax_override_reason']) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="note">
        Generated from the finalized payroll snapshot for run #<?= $e($item['run_number']) ?>.
        Amounts are not recalculated from the current salary structure.
        <?php if (! $item['reconciles']): ?>
            <br><strong>Reconciliation warning:</strong> gross − deductions − tax does not equal net pay.
        <?php endif; ?>
    </div>
</body>
</html>
