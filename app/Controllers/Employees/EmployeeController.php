<?php

declare(strict_types=1);

namespace App\Controllers\Employees;

use App\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Models\DesignationModel;
use App\Models\EmployeeModel;
use App\Services\Employees\EmployeeService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Employee master data: list, search, detail and lifecycle actions.
 */
class EmployeeController extends BaseController
{
    private const PER_PAGE = 15;

    public function index(): string
    {
        $filters = [
            'q'             => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'department_id' => $this->positiveInt($this->request->getGet('department_id')),
            'status'        => $this->statusFilter($this->request->getGet('status')),
        ];

        $sortMap = [
            'code'       => 'employees.employee_code',
            'name'       => 'employees.first_name',
            'department' => 'd.department_name',
            'joining'    => 'employees.joining_date',
            'status'     => 'employees.employment_status',
        ];

        $sortKey   = (string) ($this->request->getGet('sort') ?? 'code');
        $sort      = $sortMap[$sortKey] ?? $sortMap['code'];
        $direction = strtolower((string) ($this->request->getGet('dir') ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        $result = model(EmployeeModel::class)->search($filters, $sort, $direction, self::PER_PAGE);

        return view('employees/index', [
            'title'       => 'Employees',
            'employees'   => $result['items'],
            'pager'       => $result['pager'],
            'departments' => model(DepartmentModel::class)->orderBy('department_name', 'ASC')->findAll(),
            'filters'     => $filters,
            'sortKey'     => $sortKey,
            'direction'   => $direction,
            'statuses'    => EmployeeModel::STATUSES,
        ]);
    }

    public function create(): string
    {
        return view('employees/form', [
            'title'       => 'Add employee',
            'employee'    => null,
            'departments' => $this->departmentOptions(),
            'designations' => $this->designationOptions(),
            'statuses'    => EmployeeModel::STATUSES,
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = (new EmployeeService())->create(
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('employees/create'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The employee was not saved. Please correct the highlighted fields.');
        }

        return redirect()
            ->to(site_url('employees/' . $result['id']))
            ->with('success', 'Employee created successfully.');
    }

    public function show(int $id): string
    {
        $employee = model(EmployeeModel::class)->findWithRelations($id);

        if ($employee === null) {
            throw PageNotFoundException::forPageNotFound('Employee not found.');
        }

        return view('employees/show', [
            'title'    => trim((string) $employee['first_name'] . ' ' . (string) $employee['last_name']),
            'employee' => $employee,
        ]);
    }

    public function edit(int $id): string
    {
        $employee = model(EmployeeModel::class)->find($id);

        if ($employee === null) {
            throw PageNotFoundException::forPageNotFound('Employee not found.');
        }

        return view('employees/form', [
            'title'       => 'Edit employee',
            'employee'    => $employee,
            'departments' => $this->departmentOptions($employee),
            'designations' => $this->designationOptions($employee),
            'statuses'    => EmployeeModel::STATUSES,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = (new EmployeeService())->update(
            $id,
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('employees/' . $id . '/edit'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The employee was not updated. Please correct the highlighted fields.');
        }

        return redirect()
            ->to(site_url('employees/' . $id))
            ->with('success', 'Employee updated successfully.');
    }

    public function deactivate(int $id): RedirectResponse
    {
        $result = (new EmployeeService())->deactivate(
            $id,
            (string) $this->request->getPost('exit_date'),
            $this->request->getPost('reason') === null ? null : (string) $this->request->getPost('reason'),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('employees/' . $id))
                ->with('errors', $result['errors'])
                ->with('error', 'The employee was not deactivated.');
        }

        return redirect()
            ->to(site_url('employees/' . $id))
            ->with('success', 'Employee deactivated. History is preserved for payroll and reports.');
    }

    /**
     * Active departments plus any inactive department already assigned.
     *
     * @param array<string, mixed>|null $employee
     *
     * @return list<array<string, mixed>>
     */
    private function departmentOptions(?array $employee = null): array
    {
        $model = model(DepartmentModel::class);

        $model->groupStart()->where('is_active', 1);

        if ($employee !== null && $employee['department_id'] !== null) {
            $model->orWhere('id', (int) $employee['department_id']);
        }

        $model->groupEnd();

        return $model->orderBy('department_name', 'ASC')->findAll();
    }

    /**
     * @param array<string, mixed>|null $employee
     *
     * @return list<array<string, mixed>>
     */
    private function designationOptions(?array $employee = null): array
    {
        $model = model(DesignationModel::class);

        $model->groupStart()->where('is_active', 1);

        if ($employee !== null && $employee['designation_id'] !== null) {
            $model->orWhere('id', (int) $employee['designation_id']);
        }

        $model->groupEnd();

        return $model->orderBy('designation_name', 'ASC')->findAll();
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }

    private function statusFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return in_array($value, EmployeeModel::STATUSES, true) ? $value : null;
    }
}
