<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$earnings   = [];
$deductions = [];
$taxLines   = [];

foreach ($item['lines'] as $line) {
    $type = (string) $line['line_type'];

    if ($type === \App\Models\PayrollItemLineModel::TYPE_EARNING) {
        $earnings[] = $line;
    } elseif ($type === \App\Models\PayrollItemLineModel::TYPE_TAX) {
        $taxLines[] = $line;
    } else {
        $deductions[] = $line;
    }
}

$deductionTotal = 0.0;
foreach ($deductions as $line) {
    $deductionTotal += (float) $line['amount'];
}

$taxSnapshot = is_array($item['tax_snapshot'] ?? null) ? $item['tax_snapshot'] : [];
$taxCalc     = is_array($taxSnapshot['calculation'] ?? null) ? $taxSnapshot['calculation'] : [];
$paymentDate = $item['payment_date'] ?? null;
?>
<style>
    @media print {
        .sidebar, .topbar, .app-footer, .no-print { display: none !important; }
        .app-main { margin: 0 !important; }
        .app-content { padding: 0 !important; }
        .payslip-sheet { border: 0 !important; box-shadow: none !important; }
        body { background: #fff !important; }
    }
</style>

<div class="page-heading no-print">
    <div>
        <span class="eyebrow">Payslip</span>
        <h2><?= esc($item['employee_name_snapshot']) ?> · <?= esc($item['period_code']) ?></h2>
        <p class="text-muted mb-0">
            Generated from the finalized payroll snapshot for run #<?= esc((string) $item['run_number']) ?>.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-outline-secondary" type="button" onclick="window.print()">
            <i class="bi bi-printer me-2"></i>Print
        </button>
        <?php if ($canDownload): ?>
            <a class="btn btn-dark" href="<?= site_url('payroll/items/' . $item['id'] . '/payslip/download') ?>">
                <i class="bi bi-file-earmark-pdf me-2"></i>Download PDF
            </a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= site_url($isScoped ? 'payslips' : 'payroll/runs/' . $item['payroll_run_id']) ?>">
            <i class="bi bi-arrow-left me-2"></i><?= $isScoped ? 'All payslips' : 'Payroll run' ?>
        </a>
    </div>
</div>

<?php if (! $item['reconciles']): ?>
    <div class="alert alert-danger no-print">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        This payslip snapshot does not reconcile: gross − deductions − tax does not equal net pay. Contact payroll administration.
    </div>
<?php endif; ?>

<div class="card app-card payslip-sheet">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 border-bottom pb-3 mb-3">
            <div>
                <div class="h4 mb-1"><?= esc($company['company_name'] ?? 'Payroll Management') ?></div>
                <?php if (! empty($company['address'])): ?>
                    <div class="text-muted small"><?= nl2br(esc((string) $company['address'])) ?></div>
                <?php endif; ?>
                <div class="text-muted small">
                    <?php if (! empty($company['phone'])): ?>
                        <?= esc((string) $company['phone']) ?>
                    <?php endif; ?>
                    <?php if (! empty($company['email'])): ?>
                        · <?= esc((string) $company['email']) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="text-end">
                <div class="text-uppercase fw-semibold text-muted small">Payslip</div>
                <div class="h5 mb-0"><?= esc($item['period_code']) ?></div>
                <div class="text-muted small">
                    <?= esc(app_date($item['period_start'])) ?> – <?= esc(app_date($item['period_end'])) ?>
                </div>
                <div class="text-muted small">Run #<?= esc((string) $item['run_number']) ?></div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
                <div class="text-muted small text-uppercase">Employee</div>
                <div class="h6 mb-0"><?= esc($item['employee_name_snapshot']) ?></div>
                <div class="text-muted small"><?= esc($item['employee_code_snapshot']) ?></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small text-uppercase">Department</div>
                <div><?= $item['department_snapshot'] !== null ? esc($item['department_snapshot']) : '—' ?></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small text-uppercase">Designation</div>
                <div><?= $item['designation_snapshot'] !== null ? esc($item['designation_snapshot']) : '—' ?></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small text-uppercase">Paid days</div>
                <div><?= esc(number_format((float) $item['paid_days'], 2)) ?></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small text-uppercase">Unpaid days</div>
                <div><?= esc(number_format((float) $item['unpaid_days'], 2)) ?></div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small text-uppercase">Payment status</div>
                <div>
                    <span class="badge <?= esc(\App\Models\PayrollItemModel::paymentBadgeClass((string) $item['payment_status']), 'attr') ?>">
                        <?= esc(\App\Models\PayrollItemModel::paymentLabel((string) $item['payment_status'])) ?>
                    </span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted small text-uppercase">Payment date</div>
                <div><?= esc(app_date($paymentDate)) ?></div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-12 col-lg-6">
                <div class="h6 border-bottom pb-2">Earnings</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Component</th>
                                <th scope="col" class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($earnings === []): ?>
                                <tr><td colspan="2" class="text-muted">No earnings recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($earnings as $line): ?>
                                    <tr>
                                        <td>
                                            <div><?= esc($line['component_name_snapshot']) ?></div>
                                            <div class="text-muted small"><?= esc($line['component_code_snapshot']) ?></div>
                                        </td>
                                        <td class="text-end"><?= esc(bdt($line['amount'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="fw-semibold border-top">
                                <td>Gross earnings</td>
                                <td class="text-end"><?= esc(bdt($item['gross_earnings'])) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="h6 border-bottom pb-2">Deductions</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Component</th>
                                <th scope="col" class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($deductions === []): ?>
                                <tr><td colspan="2" class="text-muted">No deductions recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($deductions as $line): ?>
                                    <tr>
                                        <td>
                                            <div><?= esc($line['component_name_snapshot']) ?></div>
                                            <div class="text-muted small">
                                                <?= esc($line['component_code_snapshot']) ?>
                                                <?php if ((string) $line['line_type'] !== \App\Models\PayrollItemLineModel::TYPE_DEDUCTION): ?>
                                                    · <?= esc(\App\Models\PayrollItemLineModel::label((string) $line['line_type'])) ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-end"><?= esc(bdt($line['amount'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <tr>
                                <td>
                                    <div>Income tax</div>
                                    <div class="text-muted small">Withheld from this payroll</div>
                                </td>
                                <td class="text-end"><?= esc(bdt($item['income_tax'])) ?></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="fw-semibold border-top">
                                <td>Total deductions and tax</td>
                                <td class="text-end">
                                    <?= esc(bdt(number_format($deductionTotal + (float) $item['income_tax'], 2, '.', ''))) ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 border-top mt-4 pt-3">
            <div class="text-muted small">
                Gross <?= esc(bdt($item['gross_earnings'])) ?>
                − deductions <?= esc(bdt($item['total_deductions'])) ?>
                − tax <?= esc(bdt($item['income_tax'])) ?>
            </div>
            <div class="text-end">
                <div class="text-muted small text-uppercase">Net pay</div>
                <div class="h3 mb-0"><?= esc(bdt($item['net_salary'])) ?></div>
            </div>
        </div>

        <?php if ($taxSnapshot !== []): ?>
            <div class="border rounded bg-light-subtle p-3 mt-4 small no-print">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="fw-semibold"><i class="bi bi-percent me-1"></i>Tax calculation snapshot</span>
                    <span class="badge text-bg-light">
                        <?= esc((string) ($taxSnapshot['version_label'] ?? '')) ?>
                        <?php if (! empty($taxSnapshot['tax_year'])): ?>
                            · <?= esc((string) $taxSnapshot['tax_year']) ?>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="d-flex flex-wrap gap-3">
                    <span>Taxable income: <strong><?= esc(bdt($taxCalc['taxable_income'] ?? '0.00')) ?></strong></span>
                    <span>Rule tax: <strong><?= esc(bdt($taxCalc['tax'] ?? '0.00')) ?></strong></span>
                    <span>Final tax: <strong><?= esc(bdt($item['income_tax'])) ?></strong></span>
                    <?php if (! empty($item['tax_override_reason'])): ?>
                        <span class="text-warning-emphasis">Override: <?= esc((string) $item['tax_override_reason']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="text-muted small mt-4">
            This payslip is generated from a locked payroll snapshot. Amounts are stored in BDT and are not calculated from
            the current salary structure.
        </div>
    </div>
</div>
<?= $this->endSection() ?>
