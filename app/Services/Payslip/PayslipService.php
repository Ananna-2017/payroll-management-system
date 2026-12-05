<?php

declare(strict_types=1);

namespace App\Services\Payslip;

use App\Models\PayrollItemLineModel;
use App\Models\PayrollItemModel;
use App\Models\PayrollRunModel;
use App\Services\Audit\AuditLogService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * Builds payslips from immutable finalized payroll snapshots.
 *
 * Payslips never read live salary structures: every amount, employee identity
 * field and tax result comes from payroll_items, payroll_item_lines and the
 * stored tax snapshot. Draft, calculated and reversed runs are never exposed.
 */
final class PayslipService
{
    /**
     * @var list<string>
     */
    public const PAYSLIP_RUN_STATUSES = [
        PayrollRunModel::STATUS_FINALIZED,
        PayrollRunModel::STATUS_PUBLISHED,
    ];

    public const MAX_PER_PAGE = 100;

    private AuditLogService $audit;

    public function __construct(?AuditLogService $audit = null)
    {
        $this->audit = $audit ?? new AuditLogService();
    }

    /**
     * Load a payslip only when its run is finalized or published.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $itemId): ?array
    {
        $row = db_connect()->table('payroll_items pi')
            ->select(
                'pi.*, pr.status AS run_status, pr.run_number, pr.finalized_at, pr.published_at,
                pr.tax_rule_set_id, pp.period_code, pp.period_start, pp.period_end,
                pp.attendance_cutoff_date, pp.status AS period_status,
                trs.version_label AS tax_rule_version, trs.tax_year AS tax_rule_year',
            )
            ->join('payroll_runs pr', 'pr.id = pi.payroll_run_id')
            ->join('payroll_periods pp', 'pp.id = pr.payroll_period_id')
            ->join('tax_rule_sets trs', 'trs.id = pr.tax_rule_set_id', 'left')
            ->where('pi.id', $itemId)
            ->get()
            ->getRowArray();

        if ($row === null || ! in_array((string) $row['run_status'], self::PAYSLIP_RUN_STATUSES, true)) {
            return null;
        }

        $row['lines']        = (new PayrollItemLineModel())->forItem($itemId);
        $row['tax_snapshot'] = $this->decodeJson($row['tax_snapshot_json'] ?? null);
        $row['warnings']     = $this->decodeList($row['warnings_json'] ?? null);
        $row['reconciles']   = $this->reconciles($row);

        return $row;
    }

    public function canAccess(array $item, ?int $scopedEmployeeId): bool
    {
        return $scopedEmployeeId === null || $scopedEmployeeId === (int) $item['employee_id'];
    }

    /**
     * Paginated payslip list for staff or a self-service employee.
     *
     * @param array{q: string, run_id: int|null, department: string|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, pageCount: int}
     */
    public function search(array $filters, ?int $scopedEmployeeId, int $page = 1, int $perPage = 25): array
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page    = max(1, $page);

        $total = $this->listBuilder($filters, $scopedEmployeeId)->countAllResults();
        $items = $this->listBuilder($filters, $scopedEmployeeId)
            ->select(
                'pi.id, pi.employee_id, pi.employee_code_snapshot, pi.employee_name_snapshot,
                pi.department_snapshot, pi.designation_snapshot, pi.gross_earnings,
                pi.total_deductions, pi.income_tax, pi.net_salary, pi.payment_status,
                pi.payment_date, pr.id AS payroll_run_id, pr.run_number, pr.status AS run_status,
                pp.period_code, pp.period_start, pp.period_end',
            )
            ->orderBy('pp.period_start', 'DESC')
            ->orderBy('pr.run_number', 'DESC')
            ->orderBy('pi.employee_code_snapshot', 'ASC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'perPage'  => $perPage,
            'pageCount' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Finalized/published runs available to the payslip filter.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(?int $scopedEmployeeId = null): array
    {
        $builder = db_connect()->table('payroll_runs pr')
            ->select('pr.id, pr.run_number, pr.status, pp.period_code, pp.period_start, pp.period_end')
            ->join('payroll_periods pp', 'pp.id = pr.payroll_period_id')
            ->whereIn('pr.status', self::PAYSLIP_RUN_STATUSES)
            ->orderBy('pp.period_start', 'DESC')
            ->orderBy('pr.run_number', 'DESC');

        if ($scopedEmployeeId !== null) {
            $builder->where(
                'EXISTS (SELECT 1 FROM payroll_items pi WHERE pi.payroll_run_id = pr.id AND pi.employee_id = ' . (int) $scopedEmployeeId . ')',
                null,
                false,
            );
        }

        return $builder->get()->getResultArray();
    }

    /**
     * @return list<string>
     */
    public function departments(): array
    {
        return array_values(array_map(
            static fn (array $row): string => (string) $row['department_snapshot'],
            db_connect()->table('payroll_items pi')
                ->select('pi.department_snapshot')
                ->join('payroll_runs pr', 'pr.id = pi.payroll_run_id')
                ->whereIn('pr.status', self::PAYSLIP_RUN_STATUSES)
                ->where('pi.department_snapshot IS NOT NULL', null, false)
                ->distinct()
                ->orderBy('pi.department_snapshot', 'ASC')
                ->get()
                ->getResultArray(),
        ));
    }

    public function buildPdf(array $item): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', ROOTPATH);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('payslips/pdf', [
            'item'    => $item,
            'company' => company_setting(),
        ]), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    public function filename(array $item): string
    {
        $period = $this->safeSegment((string) ($item['period_code'] ?? ''));
        $code   = $this->safeSegment((string) ($item['employee_code_snapshot'] ?? ''));
        $run    = (int) ($item['run_number'] ?? 1);

        $parts = array_filter([
            'payslip',
            $period,
            $code,
            $run > 1 ? 'run-' . $run : null,
        ]);

        return implode('-', $parts) . '.pdf';
    }

    public function logDownload(array $item, int $actorId): void
    {
        $this->audit->log(
            'payslip.downloaded',
            'payroll_item',
            (int) $item['id'],
            sprintf(
                'Payslip PDF downloaded for %s (%s), period %s.',
                (string) $item['employee_name_snapshot'],
                (string) $item['employee_code_snapshot'],
                (string) $item['period_code'],
            ),
            null,
            [
                'payroll_run_id' => (int) $item['payroll_run_id'],
                'period_code'    => (string) $item['period_code'],
                'employee_code'  => (string) $item['employee_code_snapshot'],
                'gross_earnings' => (string) $item['gross_earnings'],
                'income_tax'     => (string) $item['income_tax'],
                'net_salary'     => (string) $item['net_salary'],
            ],
            null,
            $actorId,
        );
    }

    public function reconciles(array $item): bool
    {
        return $this->toMinor($item['gross_earnings'] ?? 0)
            - $this->toMinor($item['total_deductions'] ?? 0)
            - $this->toMinor($item['income_tax'] ?? 0)
            === $this->toMinor($item['net_salary'] ?? 0);
    }

    private function listBuilder(array $filters, ?int $scopedEmployeeId): \CodeIgniter\Database\BaseBuilder
    {
        $builder = db_connect()->table('payroll_items pi')
            ->join('payroll_runs pr', 'pr.id = pi.payroll_run_id')
            ->join('payroll_periods pp', 'pp.id = pr.payroll_period_id')
            ->whereIn('pr.status', self::PAYSLIP_RUN_STATUSES);

        if ($scopedEmployeeId !== null) {
            $builder->where('pi.employee_id', $scopedEmployeeId);
        }

        if (($filters['run_id'] ?? null) !== null) {
            $builder->where('pr.id', (int) $filters['run_id']);
        }

        if (($filters['department'] ?? null) !== null) {
            $builder->where('pi.department_snapshot', (string) $filters['department']);
        }

        if (($filters['q'] ?? '') !== '') {
            $builder->groupStart()
                ->like('pi.employee_code_snapshot', (string) $filters['q'])
                ->orLike('pi.employee_name_snapshot', (string) $filters['q'])
                ->groupEnd();
        }

        return $builder;
    }

    private function safeSegment(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($value)) ?? '';
        $value = trim($value, '-._');

        return $value === '' ? 'unknown' : mb_substr($value, 0, 60);
    }

    private function toMinor(float|int|string|null $amount): int
    {
        return (int) round((float) ($amount ?? 0) * 100);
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
     * @return list<array<string, mixed>>
     */
    private function decodeList(mixed $value): array
    {
        $decoded = $this->decodeJson($value);

        return array_values(array_filter($decoded, static fn (mixed $row): bool => is_array($row)));
    }
}
