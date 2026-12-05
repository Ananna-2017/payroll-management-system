<?php

declare(strict_types=1);

namespace App\Controllers\Reports;

use App\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\PayrollItemModel;
use App\Services\Reports\ReportService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Permission-gated payroll and operational reports with audited CSV export.
 */
class ReportController extends BaseController
{
    public function index(): string
    {
        $service = new ReportService();
        $filters = $service->normalizeFilters($this->request->getGet());
        $runs    = $service->runs();

        if ($filters['run_id'] === null && $runs !== []) {
            $filters['run_id'] = (int) $runs[0]['id'];
        }

        $overview = $service->build(ReportService::PAYROLL_SUMMARY, $filters);

        return view('reports/index', [
            'title'    => 'Reports',
            'reports'  => $service->reports(),
            'runs'     => $runs,
            'overview' => $overview,
            'filters'  => $filters,
            'canExport' => auth_can('reports.export'),
        ]);
    }

    public function show(string $report): string
    {
        $service = new ReportService();

        if (! $service->has($report)) {
            throw PageNotFoundException::forPageNotFound('Report not found.');
        }

        $filters = $service->normalizeFilters($this->request->getGet());
        $data    = $service->build($report, $filters);

        return view('reports/show', [
            'title'           => (string) $data['label'],
            'reportKey'       => $report,
            'report'          => $data,
            'filters'         => $data['filters'],
            'runs'            => $service->runs(),
            'departments'     => model(DepartmentModel::class)->orderBy('department_name', 'ASC')->findAll(),
            'employees'       => model(EmployeeModel::class)->orderBy('employee_code', 'ASC')->findAll(),
            'paymentStatuses' => PayrollItemModel::paymentOptions(),
            'canExport'       => auth_can('reports.export'),
            'exportUrl'       => $this->exportUrl($report, $data['filters']),
            'reportUrl'       => site_url('reports/' . $report),
        ]);
    }

    public function export(): ResponseInterface|RedirectResponse
    {
        $report  = trim((string) $this->request->getGet('report'));
        $service = new ReportService();

        if (! $service->has($report)) {
            throw PageNotFoundException::forPageNotFound('Report not found.');
        }

        $filters = $service->normalizeFilters($this->request->getGet());
        $result  = $service->exportCsv($report, $filters, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to($this->reportUrl($report, $filters))
                ->with('errors', $result['errors'])
                ->with('error', 'The report export could not be generated.');
        }

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setHeader('Pragma', 'no-cache')
            ->setBody($result['content']);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function exportUrl(string $report, array $filters): string
    {
        $query = array_filter([
            'report'         => $report,
            'run_id'         => $filters['run_id'] ?? null,
            'month'          => $filters['month'] ?? null,
            'department_id'  => $filters['department_id'] ?? null,
            'employee_id'    => $filters['employee_id'] ?? null,
            'payment_status' => $filters['payment_status'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return site_url('reports/export/csv') . '?' . http_build_query($query);
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function reportUrl(string $report, array $filters): string
    {
        $query = array_filter([
            'run_id'         => $filters['run_id'] ?? null,
            'month'          => $filters['month'] ?? null,
            'department_id'  => $filters['department_id'] ?? null,
            'employee_id'    => $filters['employee_id'] ?? null,
            'payment_status' => $filters['payment_status'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return site_url('reports/' . $report) . ($query === [] ? '' : '?' . http_build_query($query));
    }
}
