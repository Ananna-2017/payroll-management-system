<?php

declare(strict_types=1);

namespace App\Controllers\Reference;

use App\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Services\Reference\ReferenceDataService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Department reference data.
 */
class DepartmentController extends BaseController
{
    public function index(): string
    {
        return view('reference/departments/index', [
            'title'       => 'Departments',
            'departments' => model(DepartmentModel::class)->listWithEmployeeCounts(),
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = $this->service()->saveDepartment(
            null,
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('departments'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The department was not created.');
        }

        return redirect()->to(site_url('departments'))->with('success', 'Department created.');
    }

    public function edit(int $id): string
    {
        $department = model(DepartmentModel::class)->find($id);

        if ($department === null) {
            throw PageNotFoundException::forPageNotFound('Department not found.');
        }

        return view('reference/departments/edit', [
            'title'      => 'Edit department',
            'department' => $department,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = $this->service()->saveDepartment(
            $id,
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('departments/' . $id . '/edit'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The department was not updated.');
        }

        return redirect()->to(site_url('departments'))->with('success', 'Department updated.');
    }

    public function activate(int $id): RedirectResponse
    {
        return $this->changeStatus($id, true);
    }

    public function deactivate(int $id): RedirectResponse
    {
        return $this->changeStatus($id, false);
    }

    private function changeStatus(int $id, bool $active): RedirectResponse
    {
        $result = $this->service()->setDepartmentActive($id, $active, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('departments'))
                ->with('errors', $result['errors'])
                ->with('error', 'The department status was not changed.');
        }

        return redirect()
            ->to(site_url('departments'))
            ->with('success', 'Department ' . ($active ? 'activated' : 'deactivated') . '.');
    }

    private function service(): ReferenceDataService
    {
        return new ReferenceDataService();
    }
}
