<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\PayrollItemLineModel;
use App\Models\PayrollItemModel;
use App\Models\PayrollRunModel;
use App\Services\Audit\AuditLogService;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;
use Throwable;

/**
 * Payroll and operational reports derived from immutable payroll snapshots.
 *
 * Payroll reports only read finalized or published runs. Attendance and leave
 * reports read their operational tables for a selected month. Every exported
 * CSV cell is neutralised against spreadsheet formula injection and every
 * export is written to the audit log.
 */
final class ReportService
{
    public const PAYROLL_SUMMARY     = 'payroll-summary';
    public const SALARY_REGISTER     = 'salary-register';
    public const DEPARTMENT_COST     = 'department-cost';
    public const EARNINGS_DEDUCTIONS = 'earnings-deductions';
    public const TAX_SUMMARY         = 'tax-summary';
    public const PAYMENT_STATUS      = 'payment-status';
    public const ATTENDANCE_SUMMARY  = 'attendance-summary';
    public const LEAVE_SUMMARY       = 'leave-summary';

    public const SCOPE_RUN   = 'run';
    public const SCOPE_MONTH = 'month';

    /**
     * @var array<string, array{label: string, description: string, scope: string, icon: string, empty: string}>
     */
    public const REPORTS = [
        self::PAYROLL_SUMMARY => [
            'label'       => 'Payroll summary',
            'description' => 'Run totals and department-level cost for a finalized payroll run.',
            'scope'       => self::SCOPE_RUN,
            'icon'        => 'bi-clipboard-data',
            'empty'       => 'Finalize a payroll run to report on it.',
        ],
        self::SALARY_REGISTER => [
            'label'       => 'Salary register',
            'description' => 'Employee-level earnings, deductions, tax, net pay and payment status.',
            'scope'       => self::SCOPE_RUN,
            'icon'        => 'bi-table',
            'empty'       => 'Finalize a payroll run to generate the salary register.',
        ],
        self::DEPARTMENT_COST => [
            'label'       => 'Department cost',
            'description' => 'Payroll cost by department with share of net payable.',
            'scope'       => self::SCOPE_RUN,
            'icon'        => 'bi-building',
            'empty'       => 'Finalize a payroll run to report department cost.',
        ],
        self::EARNINGS_DEDUCTIONS => [
            'label'       => 'Earnings & deductions',
            'description' => 'Component-level earnings, deductions and tax totals for a finalized run.',
            'scope'       => self::SCOPE_RUN,
            'icon'        => 'bi-list-columns',
            'empty'       => 'Finalize a payroll run to summarise components.',
        ],
        self::TAX_SUMMARY => [
            'label'       => 'Tax summary',
            'description' => 'Employee income tax, taxable income, overrides and the rule version used.',
            'scope'       => self::SCOPE_RUN,
            'icon'        => 'bi-percent',
            'empty'       => 'Finalize a payroll run to report tax liability.',
        ],
        self::PAYMENT_STATUS => [
            'label'       => 'Payment status',
            'description' => 'Manual payment status and paid/unpaid net payable for a finalized run.',
            'scope'       => self::SCOPE_RUN,
            'icon'        => 'bi-credit-card',
            'empty'       => 'Finalize a payroll run to track payment status.',
        ],
        self::ATTENDANCE_SUMMARY => [
            'label'       => 'Attendance summary',
            'description' => 'Recorded attendance by employee for a selected month.',
            'scope'       => self::SCOPE_MONTH,
            'icon'        => 'bi-calendar-check',
            'empty'       => 'There are no attendance records for this month.',
        ],
        self::LEAVE_SUMMARY => [
            'label'       => 'Leave summary',
            'description' => 'Leave days by employee, leave type and workflow status for a selected month.',
            'scope'       => self::SCOPE_MONTH,
            'icon'        => 'bi-airplane',
            'empty'       => 'There are no leave records overlapping this month.',
        ],
    ];

    private AuditLogService $audit;

    public function __construct(?AuditLogService $audit = null)
    {
        $this->audit = $audit ?? new AuditLogService();
    }

    /**
     * @return array<string, array{label: string, description: string, scope: string, icon: string, empty: string}>
     */
    public function reports(): array
    {
        return self::REPORTS;
    }

    public function has(string $reportKey): bool
    {
        return isset(self::REPORTS[$reportKey]);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{run_id: int|null, month: string, department_id: int|null, employee_id: int|null, payment_status: string|null}
     */
    public function normalizeFilters(array $input): array
    {
        $status = strtolower(trim((string) ($input['payment_status'] ?? '')));

        return [
            'run_id'         => $this->positiveInt($input['run_id'] ?? null),
            'month'          => self::normalizeMonth($input['month'] ?? null) ?? date('Y-m'),
            'department_id'  => $this->positiveInt($input['department_id'] ?? null),
            'employee_id'    => $this->positiveInt($input['employee_id'] ?? null),
            'payment_status' => in_array($status, [PayrollItemModel::PAYMENT_UNPAID, PayrollItemModel::PAYMENT_PAID], true)
                ? $status
                : null,
        ];
    }

    public static function normalizeMonth(mixed $value): ?string
    {
        $value = trim((string) $value);

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    /**
     * Finalized/published runs available to report filters.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(): array
    {
        return db_connect()->table('payroll_runs pr')
            ->select(
                'pr.id, pr.run_number, pr.status, pp.period_code, pp.period_start, pp.period_end,
                (SELECT COUNT(*) FROM payroll_items pi WHERE pi.payroll_run_id = pr.id) AS item_count,
                (SELECT COALESCE(SUM(pi.net_salary), 0) FROM payroll_items pi WHERE pi.payroll_run_id = pr.id) AS net_total',
                false,
            )
            ->join('payroll_periods pp', 'pp.id = pr.payroll_period_id')
            ->whereIn('pr.status', [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED])
            ->orderBy('pp.period_start', 'DESC')
            ->orderBy('pr.run_number', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveRun(?int $runId): ?array
    {
        $builder = db_connect()->table('payroll_runs pr')
            ->select(
                'pr.*, pp.period_code, pp.period_start, pp.period_end, pp.attendance_cutoff_date,
                trs.version_label AS tax_rule_version, trs.tax_year AS tax_rule_year,
                trs.is_placeholder AS tax_rule_placeholder',
            )
            ->join('payroll_periods pp', 'pp.id = pr.payroll_period_id')
            ->join('tax_rule_sets trs', 'trs.id = pr.tax_rule_set_id', 'left')
            ->whereIn('pr.status', [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED]);

        if ($runId !== null) {
            $builder->where('pr.id', $runId);
        } else {
            $builder->orderBy('pp.period_start', 'DESC')->orderBy('pr.run_number', 'DESC');
        }

        return $builder->limit(1)->get()->getRowArray();
    }

    /**
     * Build a report payload for the view or CSV export.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function build(string $reportKey, array $filters): array
    {
        $meta = self::REPORTS[$reportKey] ?? null;

        if ($meta === null) {
            return $this->failure('Unknown report.');
        }

        $filters = $this->normalizeFilters($filters);

        $payload = [
            'ok'             => true,
            'errors'         => [],
            'report_key'     => $reportKey,
            'label'          => $meta['label'],
            'description'    => $meta['description'],
            'icon'           => $meta['icon'],
            'scope'          => $meta['scope'],
            'empty_message'  => $meta['empty'],
            'filters'        => $filters,
            'run'            => null,
            'columns'        => [],
            'rows'           => [],
            'summary'        => [],
            'reconciles'     => null,
            'reconciliation' => [],
            'export_filename' => $this->safeFilename($reportKey),
        ];

        if ($meta['scope'] === self::SCOPE_RUN) {
            $run = $this->resolveRun($filters['run_id']);

            if ($run === null) {
                return array_merge($payload, [
                    'ok'            => false,
                    'errors'        => ['No finalized payroll run is available. Finalize a payroll run before using this report.'],
                    'empty_message' => $meta['empty'],
                ]);
            }

            $payload['run']                     = $run;
            $payload['filters']['run_id']       = (int) $run['id'];
            $payload['export_filename']         = $this->salaryFilename($reportKey, $run);
            $payload                            = array_merge($payload, $this->buildRunReport($reportKey, $run, $filters));

            return $payload;
        }

        $payload['export_filename'] = $this->safeFilename($reportKey . '-' . $filters['month']);

        return array_merge($payload, $this->buildMonthReport($reportKey, $filters));
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array{ok: bool, errors: list<string>, filename: string, content: string, rows: int}
     */
    public function exportCsv(string $reportKey, array $filters, int $actorId): array
    {
        $result = [
            'ok'       => false,
            'errors'   => [],
            'filename' => 'report.csv',
            'content'  => '',
            'rows'     => 0,
        ];

        $report = $this->build($reportKey, $filters);

        if (! $report['ok']) {
            $result['errors'] = $report['errors'];

            return $result;
        }

        $handle = fopen('php://temp', 'r+b');

        if ($handle === false) {
            $result['errors'][] = 'The export could not be generated.';

            return $result;
        }

        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, array_map(
            static fn (array $column): string => (string) $column['label'],
            $report['columns'],
        ), ',', '"', '');

        foreach ($report['rows'] as $row) {
            $line = [];

            foreach ($report['columns'] as $column) {
                $line[] = $this->csvValue($row[$column['key']] ?? null, (string) $column['format']);
            }

            fputcsv($handle, $line, ',', '"', '');
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        $result['ok']       = true;
        $result['filename'] = (string) $report['export_filename'];
        $result['content']  = $content === false ? '' : $content;
        $result['rows']     = count($report['rows']);

        $this->audit->log(
            'report.exported',
            'report',
            null,
            sprintf('Payroll report "%s" exported as CSV (%d rows).', (string) $report['label'], $result['rows']),
            null,
            [
                'report'  => $reportKey,
                'filters' => $report['filters'],
                'run_id'  => $report['run']['id'] ?? null,
                'rows'    => $result['rows'],
            ],
            null,
            $actorId,
        );

        return $result;
    }

    /**
     * Neutralise spreadsheet formula starters. Text cells only; numeric
     * columns are written as numbers by the export formatter.
     */
    public static function sanitizeCsvCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $trimmed = ltrim($value, " \t\r\n");

        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function buildRunReport(string $reportKey, array $run, array $filters): array
    {
        return match ($reportKey) {
            self::PAYROLL_SUMMARY     => $this->payrollSummary($run, $filters),
            self::SALARY_REGISTER     => $this->salaryRegister($run, $filters),
            self::DEPARTMENT_COST     => $this->departmentCost($run, $filters),
            self::EARNINGS_DEDUCTIONS => $this->earningsDeductions($run, $filters),
            self::TAX_SUMMARY         => $this->taxSummary($run, $filters),
            self::PAYMENT_STATUS      => $this->paymentStatus($run, $filters),
            default                   => $this->failure('Unknown report.'),
        };
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function buildMonthReport(string $reportKey, array $filters): array
    {
        return match ($reportKey) {
            self::ATTENDANCE_SUMMARY => $this->attendanceSummary($filters),
            self::LEAVE_SUMMARY      => $this->leaveSummary($filters),
            default                  => $this->failure('Unknown report.'),
        };
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function payrollSummary(array $run, array $filters): array
    {
        $rows = $this->itemBuilder((int) $run['id'], $filters)
            ->select(
                "COALESCE(pi.department_snapshot, 'Unassigned') AS department,
                COUNT(*) AS employees,
                COALESCE(SUM(pi.gross_earnings), 0) AS gross,
                COALESCE(SUM(pi.total_deductions), 0) AS deductions,
                COALESCE(SUM(pi.income_tax), 0) AS tax,
                COALESCE(SUM(pi.net_salary), 0) AS net",
                false,
            )
            ->groupBy("COALESCE(pi.department_snapshot, 'Unassigned')")
            ->orderBy('department', 'ASC')
            ->get()
            ->getResultArray();

        $actual = $this->totalsFromRows($rows);

        return array_merge([
            'columns' => [
                ['key' => 'department', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employees', 'label' => 'Employees', 'format' => 'int', 'align' => 'end'],
                ['key' => 'gross', 'label' => 'Gross earnings', 'format' => 'money', 'align' => 'end'],
                ['key' => 'deductions', 'label' => 'Deductions', 'format' => 'money', 'align' => 'end'],
                ['key' => 'tax', 'label' => 'Income tax', 'format' => 'money', 'align' => 'end'],
                ['key' => 'net', 'label' => 'Net payable', 'format' => 'money', 'align' => 'end'],
            ],
            'rows'    => $rows,
            'summary' => $this->runSummary($actual),
        ], $this->reconcileRun($run, $filters, $actual));
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function salaryRegister(array $run, array $filters): array
    {
        $builder = $this->itemBuilder((int) $run['id'], $filters)
            ->select(
                'pi.employee_code_snapshot, pi.employee_name_snapshot, pi.department_snapshot,
                pi.designation_snapshot, pi.paid_days, pi.unpaid_days, pi.basic_salary_snapshot,
                pi.gross_earnings, pi.total_deductions, pi.income_tax, pi.net_salary,
                pi.payment_status, pi.payment_date',
            );

        if ($filters['payment_status'] !== null) {
            $builder->where('pi.payment_status', $filters['payment_status']);
        }

        $rows = $builder->orderBy('pi.employee_code_snapshot', 'ASC')->get()->getResultArray();

        foreach ($rows as &$row) {
            $row['payment_label'] = PayrollItemModel::paymentLabel((string) $row['payment_status']);
        }
        unset($row);

        $actual = $this->totalsFromRows($rows);

        return array_merge([
            'columns' => [
                ['key' => 'employee_code_snapshot', 'label' => 'Employee code', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employee_name_snapshot', 'label' => 'Employee', 'format' => 'text', 'align' => 'start'],
                ['key' => 'department_snapshot', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'designation_snapshot', 'label' => 'Designation', 'format' => 'text', 'align' => 'start'],
                ['key' => 'paid_days', 'label' => 'Paid days', 'format' => 'days', 'align' => 'end'],
                ['key' => 'unpaid_days', 'label' => 'Unpaid days', 'format' => 'days', 'align' => 'end'],
                ['key' => 'basic_salary_snapshot', 'label' => 'Basic', 'format' => 'money', 'align' => 'end'],
                ['key' => 'gross_earnings', 'label' => 'Gross', 'format' => 'money', 'align' => 'end'],
                ['key' => 'total_deductions', 'label' => 'Deductions', 'format' => 'money', 'align' => 'end'],
                ['key' => 'income_tax', 'label' => 'Tax', 'format' => 'money', 'align' => 'end'],
                ['key' => 'net_salary', 'label' => 'Net', 'format' => 'money', 'align' => 'end'],
                ['key' => 'payment_label', 'label' => 'Payment', 'format' => 'text', 'align' => 'start'],
                ['key' => 'payment_date', 'label' => 'Payment date', 'format' => 'date', 'align' => 'start'],
            ],
            'rows'    => $rows,
            'summary' => $this->runSummary($actual),
        ], $this->reconcileRun($run, $filters, $actual));
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function departmentCost(array $run, array $filters): array
    {
        $rows = $this->itemBuilder((int) $run['id'], $filters)
            ->select(
                "COALESCE(pi.department_snapshot, 'Unassigned') AS department,
                COUNT(*) AS employees,
                COALESCE(SUM(pi.gross_earnings), 0) AS gross,
                COALESCE(SUM(pi.total_deductions), 0) AS deductions,
                COALESCE(SUM(pi.income_tax), 0) AS tax,
                COALESCE(SUM(pi.net_salary), 0) AS net",
                false,
            )
            ->groupBy("COALESCE(pi.department_snapshot, 'Unassigned')")
            ->orderBy('department', 'ASC')
            ->get()
            ->getResultArray();

        $netTotal = $this->toMinor(array_sum(array_map(
            static fn (array $row): float => (float) $row['net'],
            $rows,
        )));

        foreach ($rows as &$row) {
            $net              = $this->toMinor($row['net']);
            $employees        = max(1, (int) $row['employees']);
            $row['avg_net']   = $this->formatMinor((int) round($net / $employees));
            $row['share']     = $netTotal > 0 ? ($net / $netTotal) * 100 : 0.0;
        }
        unset($row);

        $actual = $this->totalsFromRows($rows);

        return array_merge([
            'columns' => [
                ['key' => 'department', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employees', 'label' => 'Employees', 'format' => 'int', 'align' => 'end'],
                ['key' => 'gross', 'label' => 'Gross earnings', 'format' => 'money', 'align' => 'end'],
                ['key' => 'deductions', 'label' => 'Deductions', 'format' => 'money', 'align' => 'end'],
                ['key' => 'tax', 'label' => 'Income tax', 'format' => 'money', 'align' => 'end'],
                ['key' => 'net', 'label' => 'Net payable', 'format' => 'money', 'align' => 'end'],
                ['key' => 'avg_net', 'label' => 'Average net', 'format' => 'money', 'align' => 'end'],
                ['key' => 'share', 'label' => 'Share of net', 'format' => 'percent', 'align' => 'end'],
            ],
            'rows'    => $rows,
            'summary' => $this->runSummary($actual),
        ], $this->reconcileRun($run, $filters, $actual));
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function earningsDeductions(array $run, array $filters): array
    {
        $builder = db_connect()->table('payroll_item_lines pl')
            ->select(
                'pl.line_type, pl.component_code_snapshot, pl.component_name_snapshot,
                COUNT(DISTINCT pl.payroll_item_id) AS employees,
                COALESCE(SUM(pl.amount), 0) AS amount',
                false,
            )
            ->join('payroll_items pi', 'pi.id = pl.payroll_item_id')
            ->where('pi.payroll_run_id', (int) $run['id']);

        $this->applyItemFilters($builder, $filters);

        $rows = $builder
            ->groupBy(['pl.line_type', 'pl.component_code_snapshot', 'pl.component_name_snapshot'])
            ->orderBy('pl.line_type', 'ASC')
            ->orderBy('pl.component_name_snapshot', 'ASC')
            ->get()
            ->getResultArray();

        $totals = ['gross' => 0.0, 'deductions' => 0.0, 'tax' => 0.0];

        foreach ($rows as &$row) {
            $row['type_label'] = PayrollItemLineModel::label((string) $row['line_type']);

            $amount = (float) $row['amount'];

            if ((string) $row['line_type'] === PayrollItemLineModel::TYPE_EARNING) {
                $totals['gross'] += $amount;
            } elseif ((string) $row['line_type'] === PayrollItemLineModel::TYPE_TAX) {
                $totals['tax'] += $amount;
            } else {
                $totals['deductions'] += $amount;
            }
        }
        unset($row);

        $actual = [
            'gross'      => $this->formatMinor($this->toMinor($totals['gross'])),
            'deductions' => $this->formatMinor($this->toMinor($totals['deductions'])),
            'tax'        => $this->formatMinor($this->toMinor($totals['tax'])),
            'net'        => $this->formatMinor($this->toMinor($totals['gross']) - $this->toMinor($totals['deductions']) - $this->toMinor($totals['tax'])),
        ];

        return array_merge([
            'columns' => [
                ['key' => 'type_label', 'label' => 'Type', 'format' => 'text', 'align' => 'start'],
                ['key' => 'component_code_snapshot', 'label' => 'Code', 'format' => 'text', 'align' => 'start'],
                ['key' => 'component_name_snapshot', 'label' => 'Component', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employees', 'label' => 'Employees', 'format' => 'int', 'align' => 'end'],
                ['key' => 'amount', 'label' => 'Amount', 'format' => 'money', 'align' => 'end'],
            ],
            'rows'    => $rows,
            'summary' => $this->runSummary($actual),
        ], $this->reconcileRun($run, $filters, $actual));
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function taxSummary(array $run, array $filters): array
    {
        $rows = $this->itemBuilder((int) $run['id'], $filters)
            ->select(
                'pi.employee_code_snapshot, pi.employee_name_snapshot, pi.department_snapshot,
                pi.income_tax, pi.tax_override_reason, pi.tax_override_amount, pi.tax_snapshot_json',
            )
            ->orderBy('pi.employee_code_snapshot', 'ASC')
            ->get()
            ->getResultArray();

        $actualTax = 0;
        $overrides  = 0;

        foreach ($rows as &$row) {
            $snapshot = $this->decodeJson($row['tax_snapshot_json'] ?? null);
            $calc     = is_array($snapshot['calculation'] ?? null) ? $snapshot['calculation'] : [];

            $row['taxable_income'] = $calc['taxable_income'] ?? null;
            $row['rule_tax']       = $calc['tax'] ?? null;
            $row['rule_version']   = (string) ($snapshot['version_label'] ?? $run['tax_rule_version'] ?? '');
            $row['overridden']     = ($row['tax_override_reason'] ?? '') !== '' ? 'Yes' : 'No';
            $row['final_tax']      = (string) $row['income_tax'];

            $actualTax += $this->toMinor($row['income_tax']);
            $overrides += $row['overridden'] === 'Yes' ? 1 : 0;
        }
        unset($row);

        $actual = [
            'gross'      => $this->formatMinor($actualTax),
            'deductions' => '0.00',
            'tax'        => $this->formatMinor($actualTax),
            'net'        => $this->formatMinor($actualTax),
        ];

        return [
            'columns' => [
                ['key' => 'employee_code_snapshot', 'label' => 'Employee code', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employee_name_snapshot', 'label' => 'Employee', 'format' => 'text', 'align' => 'start'],
                ['key' => 'department_snapshot', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'taxable_income', 'label' => 'Taxable income', 'format' => 'money_optional', 'align' => 'end'],
                ['key' => 'rule_tax', 'label' => 'Rule tax', 'format' => 'money_optional', 'align' => 'end'],
                ['key' => 'final_tax', 'label' => 'Final tax', 'format' => 'money', 'align' => 'end'],
                ['key' => 'overridden', 'label' => 'Override', 'format' => 'text', 'align' => 'start'],
                ['key' => 'rule_version', 'label' => 'Rule version', 'format' => 'text', 'align' => 'start'],
            ],
            'rows'    => $rows,
            'summary' => [
                ['label' => 'Employees', 'value' => count($rows), 'format' => 'int'],
                ['label' => 'Income tax', 'value' => $this->formatMinor($actualTax), 'format' => 'money'],
                ['label' => 'Tax overrides', 'value' => $overrides, 'format' => 'int'],
            ],
            'reconciles'     => $this->shouldReconcile($filters) ? $this->taxReconciles($run, $actualTax) : null,
            'reconciliation' => $this->shouldReconcile($filters)
                ? $this->reconciliation(['Income tax' => [$this->runTotals($run)['tax'], $this->formatMinor($actualTax)]])
                : [],
        ];
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function paymentStatus(array $run, array $filters): array
    {
        $builder = $this->itemBuilder((int) $run['id'], $filters)
            ->select(
                'pi.employee_code_snapshot, pi.employee_name_snapshot, pi.department_snapshot,
                pi.net_salary, pi.payment_status, pi.payment_date',
            );

        if ($filters['payment_status'] !== null) {
            $builder->where('pi.payment_status', $filters['payment_status']);
        }

        $rows = $builder->orderBy('pi.employee_code_snapshot', 'ASC')->get()->getResultArray();

        $paidCount   = 0;
        $unpaidCount = 0;
        $paidNet     = 0;
        $unpaidNet   = 0;

        foreach ($rows as &$row) {
            $row['payment_label'] = PayrollItemModel::paymentLabel((string) $row['payment_status']);
            $minor                = $this->toMinor($row['net_salary']);

            if ((string) $row['payment_status'] === PayrollItemModel::PAYMENT_PAID) {
                $paidCount++;
                $paidNet += $minor;
            } else {
                $unpaidCount++;
                $unpaidNet += $minor;
            }
        }
        unset($row);

        $actualNet = $paidNet + $unpaidNet;
        $actual    = [
            'gross'      => $this->formatMinor($actualNet),
            'deductions' => '0.00',
            'tax'        => '0.00',
            'net'        => $this->formatMinor($actualNet),
        ];

        $reconcile = $this->shouldReconcile($filters, true)
            ? $this->reconciliation(['Net payable' => [$this->runTotals($run)['net'], $this->formatMinor($actualNet)]])
            : [];

        return [
            'columns' => [
                ['key' => 'employee_code_snapshot', 'label' => 'Employee code', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employee_name_snapshot', 'label' => 'Employee', 'format' => 'text', 'align' => 'start'],
                ['key' => 'department_snapshot', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'net_salary', 'label' => 'Net payable', 'format' => 'money', 'align' => 'end'],
                ['key' => 'payment_label', 'label' => 'Payment status', 'format' => 'text', 'align' => 'start'],
                ['key' => 'payment_date', 'label' => 'Payment date', 'format' => 'date', 'align' => 'start'],
            ],
            'rows'    => $rows,
            'summary' => [
                ['label' => 'Paid employees', 'value' => $paidCount, 'format' => 'int'],
                ['label' => 'Unpaid employees', 'value' => $unpaidCount, 'format' => 'int'],
                ['label' => 'Paid net', 'value' => $this->formatMinor($paidNet), 'format' => 'money'],
                ['label' => 'Unpaid net', 'value' => $this->formatMinor($unpaidNet), 'format' => 'money'],
                ['label' => 'Total net', 'value' => $this->formatMinor($actualNet), 'format' => 'money'],
            ],
            'reconciles'     => $reconcile === [] ? null : $this->allReconciled($reconcile),
            'reconciliation' => $reconcile,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function attendanceSummary(array $filters): array
    {
        [$start, $end] = $this->monthRange($filters['month']);

        $builder = db_connect()->table('attendance_records ar')
            ->select(
                "e.employee_code, e.first_name, e.last_name, d.department_name,
                COUNT(ar.id) AS recorded,
                SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END) AS present_days,
                SUM(CASE WHEN ar.status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
                SUM(CASE WHEN ar.status = 'late' THEN 1 ELSE 0 END) AS late_days,
                SUM(CASE WHEN ar.status = 'half_day' THEN 1 ELSE 0 END) AS half_days,
                SUM(CASE WHEN ar.status = 'leave' THEN 1 ELSE 0 END) AS leave_days,
                SUM(CASE WHEN ar.status IN ('holiday', 'weekly_off') THEN 1 ELSE 0 END) AS off_days,
                COALESCE(SUM(ar.minutes_late), 0) AS late_minutes",
                false,
            )
            ->join('employees e', 'e.id = ar.employee_id')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->where('ar.attendance_date >=', $start)
            ->where('ar.attendance_date <=', $end);

        if ($filters['department_id'] !== null) {
            $builder->where('e.department_id', $filters['department_id']);
        }

        if ($filters['employee_id'] !== null) {
            $builder->where('ar.employee_id', $filters['employee_id']);
        }

        $rows = $builder
            ->groupBy(['e.id', 'e.employee_code', 'e.first_name', 'e.last_name', 'd.department_name'])
            ->orderBy('e.employee_code', 'ASC')
            ->get()
            ->getResultArray();

        $recorded = 0;
        $absent   = 0;
        $late     = 0;
        $minutes  = 0;

        foreach ($rows as &$row) {
            $row['employee_name'] = trim((string) $row['first_name'] . ' ' . (string) ($row['last_name'] ?? ''));
            $recorded += (int) $row['recorded'];
            $absent   += (int) $row['absent_days'];
            $late     += (int) $row['late_days'];
            $minutes  += (int) $row['late_minutes'];
        }
        unset($row);

        return [
            'columns' => [
                ['key' => 'employee_code', 'label' => 'Employee code', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employee_name', 'label' => 'Employee', 'format' => 'text', 'align' => 'start'],
                ['key' => 'department_name', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'recorded', 'label' => 'Recorded', 'format' => 'int', 'align' => 'end'],
                ['key' => 'present_days', 'label' => 'Present', 'format' => 'int', 'align' => 'end'],
                ['key' => 'absent_days', 'label' => 'Absent', 'format' => 'int', 'align' => 'end'],
                ['key' => 'late_days', 'label' => 'Late', 'format' => 'int', 'align' => 'end'],
                ['key' => 'half_days', 'label' => 'Half day', 'format' => 'int', 'align' => 'end'],
                ['key' => 'leave_days', 'label' => 'Leave', 'format' => 'int', 'align' => 'end'],
                ['key' => 'off_days', 'label' => 'Holiday / off', 'format' => 'int', 'align' => 'end'],
                ['key' => 'late_minutes', 'label' => 'Late minutes', 'format' => 'int', 'align' => 'end'],
            ],
            'rows'    => $rows,
            'summary' => [
                ['label' => 'Employees', 'value' => count($rows), 'format' => 'int'],
                ['label' => 'Recorded days', 'value' => $recorded, 'format' => 'int'],
                ['label' => 'Absent days', 'value' => $absent, 'format' => 'int'],
                ['label' => 'Late days', 'value' => $late, 'format' => 'int'],
                ['label' => 'Late minutes', 'value' => $minutes, 'format' => 'int'],
            ],
            'reconciles'     => null,
            'reconciliation' => [],
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    private function leaveSummary(array $filters): array
    {
        [$start, $end] = $this->monthRange($filters['month']);

        $builder = db_connect()->table('leave_records lr')
            ->select(
                "e.employee_code, e.first_name, e.last_name, d.department_name,
                lt.name AS leave_type_name, lt.is_paid,
                SUM(CASE WHEN lr.status = 'approved' THEN lr.days_requested ELSE 0 END) AS approved_days,
                SUM(CASE WHEN lr.status = 'pending' THEN lr.days_requested ELSE 0 END) AS pending_days,
                SUM(CASE WHEN lr.status = 'rejected' THEN lr.days_requested ELSE 0 END) AS rejected_days,
                COUNT(*) AS requests",
                false,
            )
            ->join('employees e', 'e.id = lr.employee_id')
            ->join('departments d', 'd.id = e.department_id', 'left')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id')
            ->where('lr.start_date <=', $end)
            ->where('lr.end_date >=', $start);

        if ($filters['department_id'] !== null) {
            $builder->where('e.department_id', $filters['department_id']);
        }

        if ($filters['employee_id'] !== null) {
            $builder->where('lr.employee_id', $filters['employee_id']);
        }

        $rows = $builder
            ->groupBy(['e.id', 'e.employee_code', 'e.first_name', 'e.last_name', 'd.department_name', 'lt.id', 'lt.name', 'lt.is_paid'])
            ->orderBy('e.employee_code', 'ASC')
            ->orderBy('lt.name', 'ASC')
            ->get()
            ->getResultArray();

        $approved = 0.0;
        $pending  = 0.0;
        $requests = 0;

        foreach ($rows as &$row) {
            $row['employee_name'] = trim((string) $row['first_name'] . ' ' . (string) ($row['last_name'] ?? ''));
            $row['paid_label']    = (int) $row['is_paid'] === 1 ? 'Paid' : 'Unpaid';
            $approved += (float) $row['approved_days'];
            $pending += (float) $row['pending_days'];
            $requests += (int) $row['requests'];
        }
        unset($row);

        return [
            'columns' => [
                ['key' => 'employee_code', 'label' => 'Employee code', 'format' => 'text', 'align' => 'start'],
                ['key' => 'employee_name', 'label' => 'Employee', 'format' => 'text', 'align' => 'start'],
                ['key' => 'department_name', 'label' => 'Department', 'format' => 'text', 'align' => 'start'],
                ['key' => 'leave_type_name', 'label' => 'Leave type', 'format' => 'text', 'align' => 'start'],
                ['key' => 'paid_label', 'label' => 'Paid', 'format' => 'text', 'align' => 'start'],
                ['key' => 'approved_days', 'label' => 'Approved days', 'format' => 'days', 'align' => 'end'],
                ['key' => 'pending_days', 'label' => 'Pending days', 'format' => 'days', 'align' => 'end'],
                ['key' => 'rejected_days', 'label' => 'Rejected days', 'format' => 'days', 'align' => 'end'],
                ['key' => 'requests', 'label' => 'Requests', 'format' => 'int', 'align' => 'end'],
            ],
            'rows'    => $rows,
            'summary' => [
                ['label' => 'Employees', 'value' => count(array_unique(array_column($rows, 'employee_code'))), 'format' => 'int'],
                ['label' => 'Approved days', 'value' => number_format($approved, 2, '.', ''), 'format' => 'number'],
                ['label' => 'Pending days', 'value' => number_format($pending, 2, '.', ''), 'format' => 'number'],
                ['label' => 'Requests', 'value' => $requests, 'format' => 'int'],
            ],
            'reconciles'     => null,
            'reconciliation' => [],
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function itemBuilder(int $runId, array $filters): BaseBuilder
    {
        $builder = db_connect()->table('payroll_items pi')
            ->where('pi.payroll_run_id', $runId);

        $this->applyItemFilters($builder, $filters);

        return $builder;
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function applyItemFilters(BaseBuilder $builder, array $filters): void
    {
        if ($filters['department_id'] !== null) {
            $name = $this->departmentName($filters['department_id']);

            if ($name === null) {
                $builder->where('1 = 0', null, false);
            } else {
                $builder->where('pi.department_snapshot', $name);
            }
        }

        if ($filters['employee_id'] !== null) {
            $builder->where('pi.employee_id', $filters['employee_id']);
        }
    }

    /**
     * @param array<string, mixed> $run
     * @param array<string, mixed> $filters
     * @param array{gross: string, deductions: string, tax: string, net: string} $actual
     *
     * @return array{reconciles: bool|null, reconciliation: list<array<string, mixed>>}
     */
    private function reconcileRun(array $run, array $filters, array $actual): array
    {
        if (! $this->shouldReconcile($filters)) {
            return ['reconciles' => null, 'reconciliation' => []];
        }

        $totals = $this->runTotals($run);

        $reconciliation = $this->reconciliation([
            'Gross earnings' => [$totals['gross'], $actual['gross']],
            'Deductions'     => [$totals['deductions'], $actual['deductions']],
            'Income tax'     => [$totals['tax'], $actual['tax']],
            'Net payable'    => [$totals['net'], $actual['net']],
        ]);

        return [
            'reconciles'     => $this->allReconciled($reconciliation),
            'reconciliation' => $reconciliation,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function shouldReconcile(array $filters, bool $includePaymentStatus = false): bool
    {
        if ($filters['department_id'] !== null || $filters['employee_id'] !== null) {
            return false;
        }

        return ! $includePaymentStatus || $filters['payment_status'] === null;
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array{gross: string, deductions: string, tax: string, net: string}
     */
    private function runTotals(array $run): array
    {
        $totals = model(PayrollRunModel::class)->totals((int) $run['id']);

        return [
            'gross'      => (string) $totals['gross_total'],
            'deductions' => (string) $totals['deduction_total'],
            'tax'        => (string) $totals['tax_total'],
            'net'        => (string) $totals['net_total'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array{gross: string, deductions: string, tax: string, net: string}
     */
    private function totalsFromRows(array $rows): array
    {
        $gross      = 0;
        $deductions = 0;
        $tax        = 0;
        $net        = 0;

        foreach ($rows as $row) {
            $gross += $this->toMinor($row['gross'] ?? $row['gross_earnings'] ?? 0);
            $deductions += $this->toMinor($row['deductions'] ?? $row['total_deductions'] ?? 0);
            $tax += $this->toMinor($row['tax'] ?? $row['income_tax'] ?? 0);
            $net += $this->toMinor($row['net'] ?? $row['net_salary'] ?? 0);
        }

        return [
            'gross'      => $this->formatMinor($gross),
            'deductions' => $this->formatMinor($deductions),
            'tax'        => $this->formatMinor($tax),
            'net'        => $this->formatMinor($net),
        ];
    }

    /**
     * @param array{gross: string, deductions: string, tax: string, net: string} $totals
     *
     * @return list<array{label: string, value: string|int, format: string}>
     */
    private function runSummary(array $totals): array
    {
        return [
            ['label' => 'Gross earnings', 'value' => $totals['gross'], 'format' => 'money'],
            ['label' => 'Deductions', 'value' => $totals['deductions'], 'format' => 'money'],
            ['label' => 'Income tax', 'value' => $totals['tax'], 'format' => 'money'],
            ['label' => 'Net payable', 'value' => $totals['net'], 'format' => 'money'],
        ];
    }

    /**
     * @param array<string, array{0: string, 1: string}> $pairs
     *
     * @return list<array<string, mixed>>
     */
    private function reconciliation(array $pairs): array
    {
        $details = [];

        foreach ($pairs as $label => [$expected, $actual]) {
            $expectedMinor = $this->toMinor($expected);
            $actualMinor   = $this->toMinor($actual);
            $difference    = $actualMinor - $expectedMinor;

            $details[] = [
                'label'      => $label,
                'expected'   => $this->formatMinor($expectedMinor),
                'actual'     => $this->formatMinor($actualMinor),
                'difference' => $this->formatMinor($difference),
                'ok'         => $difference === 0,
            ];
        }

        return $details;
    }

    /**
     * @param list<array<string, mixed>> $details
     */
    private function allReconciled(array $details): bool
    {
        foreach ($details as $detail) {
            if (($detail['ok'] ?? false) !== true) {
                return false;
            }
        }

        return true;
    }

    private function taxReconciles(array $run, int $actualTaxMinor): bool
    {
        return $this->toMinor($this->runTotals($run)['tax']) === $actualTaxMinor;
    }

    private function departmentName(int $departmentId): ?string
    {
        $row = db_connect()->table('departments')->select('department_name')->where('id', $departmentId)->get()->getRowArray();

        return $row === null ? null : (string) $row['department_name'];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function monthRange(string $month): array
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');

        if ($start === false) {
            $start = new DateTimeImmutable('first day of this month');
        }

        return [$start->format('Y-m-d'), $start->format('Y-m-t')];
    }

    private function csvValue(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($format) {
            'money'          => number_format((float) $value, 2, '.', ''),
            'money_optional' => number_format((float) $value, 2, '.', ''),
            'int'            => (string) (int) $value,
            'days'           => number_format((float) $value, 2, '.', ''),
            'number'         => number_format((float) $value, 2, '.', ''),
            'percent'        => number_format((float) $value, 1, '.', '') . '%',
            default          => self::sanitizeCsvCell((string) $value),
        };
    }

    private function safeFilename(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', $value) ?? 'report';
        $value = trim($value, '-._');

        return mb_substr($value === '' ? 'report' : $value, 0, 100) . '.csv';
    }

    /**
     * @param array<string, mixed> $run
     */
    private function salaryFilename(string $reportKey, array $run): string
    {
        $period = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $run['period_code']) ?? 'period';
        $runNo  = (int) $run['run_number'];

        return $this->safeFilename($reportKey . '-' . $period . ($runNo > 1 ? '-run-' . $runNo : ''));
    }

    private function formatMinor(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    private function toMinor(float|int|string|null $amount): int
    {
        return (int) round((float) ($amount ?? 0) * 100);
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $message): array
    {
        return [
            'ok'             => false,
            'errors'         => [$message],
            'report_key'     => '',
            'label'          => 'Report',
            'description'    => '',
            'icon'           => 'bi-bar-chart',
            'scope'          => self::SCOPE_RUN,
            'empty_message'  => $message,
            'filters'        => $this->normalizeFilters([]),
            'run'            => null,
            'columns'        => [],
            'rows'           => [],
            'summary'        => [],
            'reconciles'     => null,
            'reconciliation' => [],
            'export_filename' => 'report.csv',
        ];
    }
}
