<?php

declare(strict_types=1);

namespace App\Controllers\Payslip;

use App\Controllers\BaseController;
use App\Services\Payslip\PayslipService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Finalized-snapshot payslips.
 *
 * Staff with payroll.view can browse all payslips. A self-service user with
 * only payslip.view is scoped to the employee record linked to their login.
 */
class PayslipController extends BaseController
{
    private const PER_PAGE = 25;

    public function index(): string
    {
        $service = new PayslipService();
        $scoped  = $this->scopedEmployeeId();

        $filters = [
            'q'          => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'run_id'     => $this->positiveInt($this->request->getGet('run_id')),
            'department' => $scoped === null ? $this->textFilter($this->request->getGet('department')) : null,
        ];

        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));
        $result = $service->search($filters, $scoped, $page, self::PER_PAGE);

        return view('payslips/index', [
            'title'       => 'Payslips',
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'perPage'     => $result['perPage'],
            'pageCount'   => $result['pageCount'],
            'filters'     => $filters,
            'runs'        => $service->runs($scoped),
            'departments' => $scoped === null ? $service->departments() : [],
            'isScoped'    => $scoped !== null,
            'canDownload' => auth_can('payslip.download'),
        ]);
    }

    public function show(int $itemId): string
    {
        $service = new PayslipService();
        $item    = $this->findAccessible($service, $itemId);

        return view('payslips/show', [
            'title'       => 'Payslip ' . $item['period_code'] . ' · ' . $item['employee_name_snapshot'],
            'item'        => $item,
            'company'     => company_setting(),
            'canDownload' => auth_can('payslip.download'),
            'isScoped'    => $this->scopedEmployeeId() !== null,
        ]);
    }

    public function download(int $itemId): ResponseInterface|RedirectResponse
    {
        $service = new PayslipService();
        $item    = $this->findAccessible($service, $itemId);

        try {
            $pdf = $service->buildPdf($item);
        } catch (Throwable $e) {
            log_message('error', 'Payslip PDF generation failed: {message}', ['message' => $e->getMessage()]);

            return redirect()
                ->to(site_url('payroll/items/' . $itemId . '/payslip'))
                ->with('error', 'The payslip PDF could not be generated. Please try again.');
        }

        $service->logDownload($item, (int) auth_id());

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $service->filename($item) . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setHeader('Pragma', 'no-cache')
            ->setBody($pdf);
    }

    private function findAccessible(PayslipService $service, int $itemId): array
    {
        $item = $service->find($itemId);

        if ($item === null || ! $service->canAccess($item, $this->scopedEmployeeId())) {
            // A missing, non-finalized or out-of-scope item is reported as not
            // found so an employee cannot probe another employee's item IDs.
            throw PageNotFoundException::forPageNotFound('Payslip not found.');
        }

        return $item;
    }

    /**
     * Null for payroll staff; the linked employee id for self-service users;
     * -1 when the user has no payroll visibility and no employee link.
     */
    private function scopedEmployeeId(): ?int
    {
        if (auth_can('payroll.view')) {
            return null;
        }

        $user = auth_user();
        $id   = (int) ($user['employee_id'] ?? 0);

        return $id > 0 ? $id : -1;
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }

    private function textFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 100);
    }
}
