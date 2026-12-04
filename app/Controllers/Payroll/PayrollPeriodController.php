<?php

declare(strict_types=1);

namespace App\Controllers\Payroll;

use App\Controllers\BaseController;
use App\Models\PayrollPeriodModel;
use App\Services\Payroll\PayrollService;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Payroll period list and creation.
 */
class PayrollPeriodController extends BaseController
{
    private const PER_PAGE = 20;

    public function index(): string
    {
        $filters = [
            'q'      => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'status' => $this->statusFilter($this->request->getGet('status')),
        ];

        $result = model(PayrollPeriodModel::class)->search($filters, self::PER_PAGE);

        return view('payroll/periods/index', [
            'title'    => 'Payroll periods',
            'periods'  => $result['items'],
            'pager'    => $result['pager'],
            'filters'  => $filters,
            'statuses' => PayrollPeriodModel::STATUSES,
            'canCreate' => auth_can('payroll.create'),
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = (new PayrollService())->createPeriod(
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('payroll/periods'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', $result['errors']['_form'] ?? 'The payroll period was not created.');
        }

        return redirect()
            ->to(site_url('payroll/periods'))
            ->with('success', 'Payroll period created. Create a run when attendance is ready.');
    }

    private function statusFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return in_array($value, PayrollPeriodModel::STATUSES, true) ? $value : null;
    }
}
