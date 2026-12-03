<?php

declare(strict_types=1);

namespace App\Controllers\Salary;

use App\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use App\Services\Salary\SalaryCalculator;
use App\Services\Salary\SalaryStructureService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Employee salary structure list, editor and activation.
 */
class SalaryStructureController extends BaseController
{
    private const PER_PAGE = 20;

    /**
     * Overview of active employees and their current salary structure.
     */
    public function overview(): string
    {
        $filters = [
            'q'             => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'department_id' => $this->positiveInt($this->request->getGet('department_id')),
            'status'        => EmployeeModel::STATUS_ACTIVE,
        ];

        $result = model(EmployeeModel::class)->search(
            $filters,
            'employees.first_name',
            'asc',
            self::PER_PAGE,
        );

        $employees  = $result['items'];
        $employeeIds = array_map(static fn (array $row): int => (int) $row['id'], $employees);

        $structures = model(SalaryStructureModel::class)->activeForEmployees($employeeIds);
        $items      = model(SalaryStructureItemModel::class)->forStructures(
            array_map(static fn (array $row): int => (int) $row['id'], $structures),
        );

        $byEmployee = [];
        $calculator = new SalaryCalculator();

        foreach ($structures as $structure) {
            $structureItems = $items[(int) $structure['id']] ?? [];
            $structure['items']  = $structureItems;
            $structure['totals'] = $calculator->calculate((string) $structure['basic_salary'], $structureItems);
            $byEmployee[(int) $structure['employee_id']] = $structure;
        }

        $rows = [];

        foreach ($employees as $employee) {
            $rows[] = [
                'employee'  => $employee,
                'structure' => $byEmployee[(int) $employee['id']] ?? null,
            ];
        }

        return view('salary/structures/overview', [
            'title'       => 'Salary structures',
            'rows'        => $rows,
            'pager'       => $result['pager'],
            'filters'     => $filters,
            'departments' => model(DepartmentModel::class)->orderBy('department_name', 'ASC')->findAll(),
        ]);
    }

    public function index(int $employeeId): string
    {
        $data = $this->service()->forEmployee($employeeId);

        if ($data === null) {
            throw PageNotFoundException::forPageNotFound('Employee not found.');
        }

        return view('salary/structures/index', [
            'title'      => 'Salary history · ' . trim((string) $data['employee']['first_name'] . ' ' . (string) ($data['employee']['last_name'] ?? '')),
            'employee'   => $data['employee'],
            'structures' => $data['structures'],
            'current'    => $data['current'],
        ]);
    }

    public function create(int $employeeId): string|RedirectResponse
    {
        $employee = model(EmployeeModel::class)->findWithRelations($employeeId);

        if ($employee === null) {
            throw PageNotFoundException::forPageNotFound('Employee not found.');
        }

        if ($employee['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            return redirect()
                ->to(site_url('employees/' . $employeeId . '/salary-structures'))
                ->with('error', 'Salary structures can only be created for active employees.');
        }

        return view('salary/structures/form', [
            'title'      => 'New salary structure',
            'employee'   => $employee,
            'structure'  => null,
            'items'      => [],
            'components' => model(SalaryComponentModel::class)->forEditor(),
            'today'      => date('Y-m-d'),
        ]);
    }

    public function store(int $employeeId): RedirectResponse
    {
        $result = $this->service()->create($employeeId, (array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('employees/' . $employeeId . '/salary-structures/create'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The salary structure was not created.');
        }

        return redirect()
            ->to(site_url('salary-structures/' . $result['id']))
            ->with('success', 'Draft salary structure created. Review it, then activate it.');
    }

    public function show(int $id): string
    {
        $structure = $this->service()->findDetailed($id);

        if ($structure === null) {
            throw PageNotFoundException::forPageNotFound('Salary structure not found.');
        }

        return view('salary/structures/show', [
            'title'     => 'Salary structure · ' . $structure['employee_code'],
            'structure' => $structure,
        ]);
    }

    public function edit(int $id): string|RedirectResponse
    {
        $structure = $this->service()->findDetailed($id);

        if ($structure === null) {
            throw PageNotFoundException::forPageNotFound('Salary structure not found.');
        }

        if ($structure['status'] !== SalaryStructureModel::STATUS_DRAFT) {
            return redirect()
                ->to(site_url('salary-structures/' . $id))
                ->with('error', 'Only draft salary structures can be edited.');
        }

        $items = [];

        foreach ($structure['items'] as $item) {
            $items[(int) $item['salary_component_id']] = $item;
        }

        return view('salary/structures/form', [
            'title'      => 'Edit salary structure',
            'employee'   => [
                'id'                => $structure['employee_id'],
                'employee_code'     => $structure['employee_code'],
                'first_name'        => $structure['first_name'],
                'last_name'         => $structure['last_name'],
                'employment_status' => $structure['employment_status'],
                'department_name'   => $structure['department_name'],
                'designation_name'  => $structure['designation_name'],
            ],
            'structure'  => $structure,
            'items'      => $items,
            'components' => model(SalaryComponentModel::class)->forEditor(
                array_map(static fn (array $item): int => (int) $item['salary_component_id'], $structure['items']),
            ),
            'today'      => date('Y-m-d'),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = $this->service()->update($id, (array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('salary-structures/' . $id . '/edit'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The salary structure was not updated.');
        }

        return redirect()
            ->to(site_url('salary-structures/' . $id))
            ->with('success', 'Draft salary structure updated.');
    }

    public function activate(int $id): RedirectResponse
    {
        $result = $this->service()->activate($id, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('salary-structures/' . $id))
                ->with('errors', $result['errors'])
                ->with('error', 'The salary structure was not activated.');
        }

        return redirect()
            ->to(site_url('salary-structures/' . $id))
            ->with('success', 'Salary structure activated. The previous structure was closed the day before and preserved in history.');
    }

    private function service(): SalaryStructureService
    {
        return new SalaryStructureService();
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
