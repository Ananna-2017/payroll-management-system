<?php

declare(strict_types=1);

namespace App\Controllers\Salary;

use App\Controllers\BaseController;
use App\Models\SalaryComponentModel;
use App\Services\Salary\SalaryComponentService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Salary component reference data.
 */
class SalaryComponentController extends BaseController
{
    public function index(): string
    {
        return view('salary/components/index', [
            'title'      => 'Salary components',
            'components' => model(SalaryComponentModel::class)->listWithUsage(),
            'types'      => SalaryComponentModel::TYPES,
            'calculations' => SalaryComponentModel::CALCULATIONS,
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = $this->service()->save(null, (array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('salary-components'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The salary component was not created.');
        }

        return redirect()->to(site_url('salary-components'))->with('success', 'Salary component created.');
    }

    public function edit(int $id): string
    {
        $component = model(SalaryComponentModel::class)->find($id);

        if ($component === null) {
            throw PageNotFoundException::forPageNotFound('Salary component not found.');
        }

        return view('salary/components/edit', [
            'title'      => 'Edit salary component',
            'component'  => $component,
            'types'      => SalaryComponentModel::TYPES,
            'calculations' => SalaryComponentModel::CALCULATIONS,
            'locked'     => model(SalaryComponentModel::class)->usedByAnyStructure($id),
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = $this->service()->save($id, (array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('salary-components/' . $id . '/edit'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The salary component was not updated.');
        }

        return redirect()->to(site_url('salary-components'))->with('success', 'Salary component updated.');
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
        $result = $this->service()->setActive($id, $active, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('salary-components'))
                ->with('errors', $result['errors'])
                ->with('error', 'The salary component status was not changed.');
        }

        return redirect()
            ->to(site_url('salary-components'))
            ->with('success', 'Salary component ' . ($active ? 'activated' : 'deactivated') . '.');
    }

    private function service(): SalaryComponentService
    {
        return new SalaryComponentService();
    }
}
