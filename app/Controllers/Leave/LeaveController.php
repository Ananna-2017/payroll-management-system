<?php

declare(strict_types=1);

namespace App\Controllers\Leave;

use App\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\LeaveRecordModel;
use App\Models\LeaveTypeModel;
use App\Services\Leave\LeaveService;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Leave requests, review actions, derived balances and self-service scoping.
 */
class LeaveController extends BaseController
{
    private const PER_PAGE = 20;

    public function index(): string
    {
        $canViewAll = auth_can('employee.view');
        $ownId      = $this->ownEmployeeId();

        $filters = [
            'q'             => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'status'        => $this->statusFilter($this->request->getGet('status')),
            'leave_type_id' => $this->positiveInt($this->request->getGet('leave_type_id')),
            'department_id' => $this->positiveInt($this->request->getGet('department_id')),
            'employee_id'   => $this->positiveInt($this->request->getGet('employee_id')),
            'from'          => $this->dateFilter($this->request->getGet('from')),
            'to'            => $this->dateFilter($this->request->getGet('to')),
        ];

        if (! $canViewAll) {
            // Self-service users always see only their own records. An unlinked
            // account sees an empty list instead of every employee's leave.
            $filters['employee_id']   = $ownId ?? 0;
            $filters['department_id'] = null;
        }

        if ($filters['from'] !== null && $filters['to'] !== null && $filters['from'] > $filters['to']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }

        $result = model(LeaveRecordModel::class)->search($filters, self::PER_PAGE);

        $scopedEmployee = null;

        if (! $canViewAll && $ownId !== null) {
            $scopedEmployee = model(EmployeeModel::class)->find($ownId);
        }

        return view('leave/index', [
            'title'            => 'Leave',
            'records'          => $result['items'],
            'pager'            => $result['pager'],
            'filters'          => $filters,
            'statuses'         => LeaveRecordModel::STATUSES,
            'leaveTypes'       => model(LeaveTypeModel::class)->allOrdered(),
            'departments'      => model(DepartmentModel::class)->orderBy('department_name', 'ASC')->findAll(),
            'canViewAll'       => $canViewAll,
            'canApprove'       => auth_can('leave.approve'),
            'canCreate'        => auth_can('leave.create'),
            'canManageTypes'   => auth_can('reference.manage'),
            'scopedEmployee'   => $scopedEmployee,
            'accountUnlinked'  => ! $canViewAll && $ownId === null,
        ]);
    }

    public function create(): string|RedirectResponse
    {
        $canChoose = auth_can('employee.view');
        $ownId     = $this->ownEmployeeId();

        if (! $canChoose && $ownId === null) {
            return redirect()
                ->to(site_url('leave'))
                ->with('error', 'Your account is not linked to an employee record. Ask an administrator to link it before requesting leave.');
        }

        $scopedEmployee = null;
        $employees      = [];

        if ($canChoose) {
            $employees = model(EmployeeModel::class)
                ->select('id, employee_code, first_name, last_name, employment_status')
                ->where('employment_status', EmployeeModel::STATUS_ACTIVE)
                ->orderBy('first_name', 'ASC')
                ->orderBy('last_name', 'ASC')
                ->findAll();
        } else {
            $scopedEmployee = model(EmployeeModel::class)->find($ownId);
        }

        return view('leave/create', [
            'title'          => 'New leave request',
            'canChoose'      => $canChoose,
            'employees'      => $employees,
            'leaveTypes'     => model(LeaveTypeModel::class)->activeOptions(),
            'scopedEmployee' => $scopedEmployee,
            'today'          => date('Y-m-d'),
        ]);
    }

    public function store(): RedirectResponse
    {
        $canChoose = auth_can('employee.view');
        $forcedId  = $canChoose ? null : $this->ownEmployeeId();

        if (! $canChoose && $forcedId === null) {
            return redirect()
                ->to(site_url('leave'))
                ->with('error', 'Your account is not linked to an employee record. Ask an administrator to link it before requesting leave.');
        }

        $result = (new LeaveService())->create(
            (array) $this->request->getPost(),
            (int) auth_id(),
            $forcedId,
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('leave/create'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The leave request was not created.');
        }

        return redirect()
            ->to(site_url('leave'))
            ->with('success', 'Leave request created and submitted for approval.');
    }

    public function approve(int $id): RedirectResponse
    {
        $result = (new LeaveService())->approve(
            $id,
            (string) $this->request->getPost('review_notes'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return $this->backToPending($result['errors'], 'The leave request was not approved.');
        }

        return redirect()
            ->to(site_url('leave?status=pending'))
            ->with('success', sprintf(
                'Leave request approved. %d attendance day(s) marked as leave, %d skipped.',
                $result['attendance_applied'],
                $result['attendance_skipped'],
            ));
    }

    public function reject(int $id): RedirectResponse
    {
        $result = (new LeaveService())->reject(
            $id,
            (string) $this->request->getPost('review_notes'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return $this->backToPending($result['errors'], 'The leave request was not rejected.');
        }

        return redirect()
            ->to(site_url('leave?status=pending'))
            ->with('success', 'Leave request rejected.');
    }

    public function cancel(int $id): RedirectResponse
    {
        $result = (new LeaveService())->cancel(
            $id,
            (int) auth_id(),
            auth_can('leave.approve'),
            $this->ownEmployeeId(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('leave'))
                ->with('errors', $result['errors'])
                ->with('error', 'The leave request was not cancelled.');
        }

        return redirect()
            ->to(site_url('leave'))
            ->with('success', $result['attendance_removed'] > 0
                ? sprintf('Leave request cancelled and %d linked attendance row(s) removed.', $result['attendance_removed'])
                : 'Leave request cancelled.');
    }

    public function balances(): string
    {
        $canViewAll = auth_can('employee.view');
        $ownId      = $this->ownEmployeeId();
        $year       = $this->yearFilter($this->request->getGet('year'));

        $filters = [
            'q'             => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'department_id' => $this->positiveInt($this->request->getGet('department_id')),
            'employee_id'   => $this->positiveInt($this->request->getGet('employee_id')),
        ];

        if (! $canViewAll) {
            $filters['employee_id']   = $ownId ?? 0;
            $filters['department_id'] = null;
        }

        $data = (new LeaveService())->balances($year, $filters);

        return view('leave/balances', [
            'title'       => 'Leave balances',
            'year'        => $year,
            'filters'     => $filters,
            'rows'        => $data['rows'],
            'types'       => $data['types'],
            'totals'      => $data['totals'],
            'departments' => model(DepartmentModel::class)->orderBy('department_name', 'ASC')->findAll(),
            'canViewAll'  => $canViewAll,
        ]);
    }

    /**
     * @param array<string, string> $errors
     */
    private function backToPending(array $errors, string $message): RedirectResponse
    {
        return redirect()
            ->to(site_url('leave?status=pending'))
            ->withInput()
            ->with('errors', $errors)
            ->with('error', $message);
    }

    private function ownEmployeeId(): ?int
    {
        $user = auth_user();

        if ($user === null || ! isset($user['employee_id']) || $user['employee_id'] === null || $user['employee_id'] === '') {
            return null;
        }

        $id = filter_var($user['employee_id'], FILTER_VALIDATE_INT);

        return $id === false || $id <= 0 ? null : (int) $id;
    }

    private function statusFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return in_array($value, LeaveRecordModel::STATUSES, true) ? $value : null;
    }

    private function dateFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return LeaveService::isValidDate($value) ? $value : null;
    }

    private function yearFilter(mixed $value): int
    {
        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value < 2000 || $value > 2100 ? (int) date('Y') : (int) $value;
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }
}
