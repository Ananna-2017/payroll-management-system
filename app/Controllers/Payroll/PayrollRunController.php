<?php

declare(strict_types=1);

namespace App\Controllers\Payroll;

use App\Controllers\BaseController;
use App\Models\PayrollItemModel;
use App\Models\PayrollItemLineModel;
use App\Models\PayrollPeriodModel;
use App\Models\PayrollRunModel;
use App\Services\Payroll\PayrollService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Payroll run list, detail, calculation and approval workflow.
 */
class PayrollRunController extends BaseController
{
    private const PER_PAGE = 20;
    private const ITEMS_PER_PAGE = 25;

    public function index(): string
    {
        $filters = [
            'q'         => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'status'    => $this->statusFilter($this->request->getGet('status')),
            'period_id' => $this->positiveInt($this->request->getGet('period_id')),
        ];

        $result = model(PayrollRunModel::class)->search($filters, self::PER_PAGE);

        return view('payroll/runs/index', [
            'title'    => 'Payroll runs',
            'runs'     => $result['items'],
            'pager'    => $result['pager'],
            'filters'  => $filters,
            'statuses' => PayrollRunModel::STATUSES,
            'periods'  => model(PayrollPeriodModel::class)->allOrdered(),
            'canCreate' => auth_can('payroll.create'),
        ]);
    }

    public function store(): RedirectResponse
    {
        $periodId = (int) ($this->request->getPost('payroll_period_id') ?? 0);
        $result   = (new PayrollService())->createRun(
            $periodId,
            (string) $this->request->getPost('notes'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('payroll/periods'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', $result['errors']['_form'] ?? 'The payroll run was not created.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $result['id']))
            ->with('success', 'Payroll run created. Calculate it to snapshot salary and attendance.');
    }

    public function show(int $id): string
    {
        $service = new PayrollService();
        $run     = $service->findRun($id);

        if ($run === null) {
            throw PageNotFoundException::forPageNotFound('Payroll run not found.');
        }

        $filters = [
            'q'          => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'department' => $this->departmentFilter($this->request->getGet('department')),
        ];

        $itemResult = model(PayrollItemModel::class)->searchForRun($id, $filters, self::ITEMS_PER_PAGE);
        $items      = $itemResult['items'];
        $itemIds    = array_map(static fn (array $row): int => (int) $row['id'], $items);
        $lines      = model(PayrollItemLineModel::class)->forItems($itemIds);

        foreach ($items as &$item) {
            $item['warnings']     = $this->decodeJson($item['warnings_json'] ?? null);
            $item['tax_snapshot'] = $this->decodeJson($item['tax_snapshot_json'] ?? null);
            $item['lines']        = array_map(
                function (array $line): array {
                    $line['details'] = $this->decodeJson($line['calculation_details'] ?? null);

                    return $line;
                },
                $lines[(int) $item['id']] ?? [],
            );
        }
        unset($item);

        $status = (string) $run['status'];

        return view('payroll/runs/show', [
            'title'        => 'Payroll run ' . $run['period_code'] . ' #' . $run['run_number'],
            'run'          => $run,
            'items'        => $items,
            'pager'        => $itemResult['pager'],
            'filters'      => $filters,
            'departments'  => model(PayrollItemModel::class)->departmentsForRun($id),
            'totals'       => model(PayrollRunModel::class)->totals($id),
            'warnings'     => $this->decodeJson($run['warnings_json'] ?? null),
            'status'       => $status,
            'canCalculate' => ! in_array($status, PayrollRunModel::LOCKED_STATUSES, true) && auth_can('payroll.calculate'),
            'canReview'    => $status === PayrollRunModel::STATUS_CALCULATED && auth_can('payroll.review'),
            'canFinalize'  => $status === PayrollRunModel::STATUS_REVIEWED && auth_can('payroll.finalize'),
            'canPublish'   => $status === PayrollRunModel::STATUS_FINALIZED && auth_can('payroll.publish'),
            'canReverse'   => in_array($status, [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED], true)
                && auth_can('payroll.reverse'),
            'canOverrideTax' => in_array($status, [PayrollRunModel::STATUS_CALCULATED, PayrollRunModel::STATUS_REVIEWED], true)
                && auth_can('tax.override'),
            'canManagePayments' => in_array($status, [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED], true)
                && auth_can('payroll.finalize'),
            'paymentStatuses' => PayrollItemModel::paymentOptions(),
            'isLocked'     => in_array($status, PayrollRunModel::LOCKED_STATUSES, true),
        ]);
    }

    public function calculate(int $id): RedirectResponse
    {
        $result = (new PayrollService())->calculateRun($id, (int) auth_id());

        if (! $result['ok']) {
            return $this->backWithFailure($id, $result['errors'], 'The payroll run was not calculated.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $id))
            ->with('success', sprintf(
                'Payroll calculated for %d employee(s) with %d warning(s). Review before finalizing.',
                $result['employees'],
                $result['warnings'],
            ));
    }

    public function markReviewed(int $id): RedirectResponse
    {
        $result = (new PayrollService())->markReviewed($id, (int) auth_id());

        if (! $result['ok']) {
            return $this->backWithFailure($id, $result['errors'], 'The payroll run was not marked reviewed.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $id))
            ->with('success', 'Payroll marked reviewed. Finalize after checking the totals and warnings.');
    }

    public function finalize(int $id): RedirectResponse
    {
        $confirmed = (string) $this->request->getPost('confirm') === '1';
        $result    = (new PayrollService())->finalizeRun($id, $confirmed, (int) auth_id());

        if (! $result['ok']) {
            return $this->backWithFailure($id, $result['errors'], 'The payroll run was not finalized.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $id))
            ->with('success', 'Payroll finalized and locked. The period is now closed.');
    }

    public function publish(int $id): RedirectResponse
    {
        $result = (new PayrollService())->publishRun($id, (int) auth_id());

        if (! $result['ok']) {
            return $this->backWithFailure($id, $result['errors'], 'The payroll run was not published.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $id))
            ->with('success', 'Payroll run published.');
    }

    public function reverse(int $id): RedirectResponse
    {
        $result = (new PayrollService())->reverseRun(
            $id,
            (string) $this->request->getPost('reversal_reason'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return $this->backWithFailure($id, $result['errors'], 'The payroll run was not reversed.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $id))
            ->with('success', 'Payroll run reversed and the period reopened.');
    }

    public function overrideTax(int $runId, int $itemId): RedirectResponse
    {
        $result = (new PayrollService())->overrideItemTax(
            $runId,
            $itemId,
            (string) $this->request->getPost('tax_amount'),
            (string) $this->request->getPost('override_reason'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return $this->backWithFailure($runId, $result['errors'], 'The tax override was not saved.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $runId))
            ->with('success', 'Income tax override saved and audited. Review the payroll again before finalizing.');
    }

    public function updatePaymentStatus(int $runId, int $itemId): RedirectResponse
    {
        $result = (new PayrollService())->updatePaymentStatus(
            $runId,
            $itemId,
            (string) $this->request->getPost('payment_status'),
            $this->request->getPost('payment_date') === null ? null : (string) $this->request->getPost('payment_date'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return $this->backWithFailure($runId, $result['errors'], 'The payment status was not updated.');
        }

        return redirect()
            ->to(site_url('payroll/runs/' . $runId))
            ->with('success', 'Payment status updated and audited.');
    }

    /**
     * @param array<string, string> $errors
     */
    private function backWithFailure(int $runId, array $errors, string $fallback): RedirectResponse
    {
        return redirect()
            ->to(site_url('payroll/runs/' . $runId))
            ->withInput()
            ->with('errors', $errors)
            ->with('error', $errors['_form'] ?? $fallback);
    }

    private function statusFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return in_array($value, PayrollRunModel::STATUSES, true) ? $value : null;
    }

    private function departmentFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 100);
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
     * @return array<int|string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
