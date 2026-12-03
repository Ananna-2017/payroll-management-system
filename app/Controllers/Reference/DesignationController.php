<?php

declare(strict_types=1);

namespace App\Controllers\Reference;

use App\Controllers\BaseController;
use App\Models\DesignationModel;
use App\Services\Reference\ReferenceDataService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Designation reference data.
 */
class DesignationController extends BaseController
{
    public function index(): string
    {
        return view('reference/designations/index', [
            'title'        => 'Designations',
            'designations' => model(DesignationModel::class)->listWithEmployeeCounts(),
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = $this->service()->saveDesignation(
            null,
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('designations'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The designation was not created.');
        }

        return redirect()->to(site_url('designations'))->with('success', 'Designation created.');
    }

    public function edit(int $id): string
    {
        $designation = model(DesignationModel::class)->find($id);

        if ($designation === null) {
            throw PageNotFoundException::forPageNotFound('Designation not found.');
        }

        return view('reference/designations/edit', [
            'title'       => 'Edit designation',
            'designation' => $designation,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = $this->service()->saveDesignation(
            $id,
            (array) $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('designations/' . $id . '/edit'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The designation was not updated.');
        }

        return redirect()->to(site_url('designations'))->with('success', 'Designation updated.');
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
        $result = $this->service()->setDesignationActive($id, $active, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('designations'))
                ->with('errors', $result['errors'])
                ->with('error', 'The designation status was not changed.');
        }

        return redirect()
            ->to(site_url('designations'))
            ->with('success', 'Designation ' . ($active ? 'activated' : 'deactivated') . '.');
    }

    private function service(): ReferenceDataService
    {
        return new ReferenceDataService();
    }
}
