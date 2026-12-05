<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$run = is_array($overview['run'] ?? null) ? $overview['run'] : null;
$summary = is_array($overview['summary'] ?? null) ? $overview['summary'] : [];

$formatSummary = static function (array $item): string {
    $format = (string) ($item['format'] ?? 'text');
    $value  = $item['value'] ?? null;

    return match ($format) {
        'money' => bdt((string) $value),
        'int'   => number_format((float) $value),
        default => (string) $value,
    };
};
?>
<div class="page-heading">
    <div>
        <span class="eyebrow">Reporting</span>
        <h2>Reports</h2>
        <p class="text-muted mb-0">
            Payroll reports read finalized snapshots. Operational reports cover the selected month.
            CSV exports respect the current filters and are written to the audit log.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= site_url('payslips') ?>">
            <i class="bi bi-file-earmark-text me-2"></i>Payslips
        </a>
    </div>
</div>

<?php if ($run !== null): ?>
    <div class="card app-card mb-3">
        <div class="card-header">
            <span>
                <i class="bi bi-clipboard-data me-2"></i>
                Latest finalized payroll · <?= esc((string) $run['period_code']) ?>
                <?= (int) $run['run_number'] > 1 ? ' · run #' . esc((string) $run['run_number']) : '' ?>
            </span>
            <a class="btn btn-sm btn-outline-primary" href="<?= site_url('reports/payroll-summary?run_id=' . $run['id']) ?>">
                Open summary
            </a>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <?php foreach ($summary as $item): ?>
                    <div class="col-6 col-xl-3">
                        <div class="stat-card">
                            <div class="stat-icon text-bg-light"><i class="bi bi-graph-up"></i></div>
                            <div>
                                <div class="stat-label"><?= esc((string) ($item['label'] ?? 'Total')) ?></div>
                                <div class="stat-value stat-value-sm"><?= esc($formatSummary($item)) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="text-muted small mt-3">
                <?= esc(app_date((string) $run['period_start'])) ?> – <?= esc(app_date((string) $run['period_end'])) ?>
                · status <?= esc(ucfirst((string) $run['status'])) ?>
                · tax rules <?= esc((string) ($run['tax_rule_version'] ?? 'none')) ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-info d-flex align-items-start gap-2">
        <i class="bi bi-info-circle mt-1"></i>
        <div>
            <div class="fw-semibold">No finalized payroll is available.</div>
            <div class="small">Finalize a payroll run to generate payroll summary, register, tax and payment reports.</div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3">
    <?php foreach ($reports as $key => $report): ?>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card app-card h-100">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="stat-icon text-bg-primary-subtle"><i class="bi <?= esc($report['icon'], 'attr') ?>"></i></span>
                        <div>
                            <div class="fw-semibold"><?= esc($report['label']) ?></div>
                            <div class="text-muted small">
                                <?= $report['scope'] === 'run' ? 'Finalized payroll run' : 'Selected month' ?>
                            </div>
                        </div>
                    </div>
                    <p class="text-muted small flex-grow-1 mb-3"><?= esc($report['description']) ?></p>
                    <a class="btn btn-outline-primary btn-sm align-self-start" href="<?= site_url('reports/' . $key) ?>">
                        <i class="bi bi-arrow-right me-1"></i>Open report
                    </a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
