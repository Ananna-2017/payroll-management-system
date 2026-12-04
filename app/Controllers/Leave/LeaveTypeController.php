<?php

declare(strict_types=1);

namespace App\Controllers\Leave;

use App\Controllers\BaseController;
use App\Models\LeaveTypeModel;
use App\Services\Leave\LeaveService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Leave type reference data.
 */
class LeaveTypeController extends BaseController
{
    public function index(): string
    {
        return view('leave/types/index', [
            'title' => 'Leave types',
            'types' => model(LeaveTypeModel::class)->listWithUsage(),
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = (new LeaveService())->saveType(null, (array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('leave-types'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The leave type was not created.');
        }

        return redirect()->to(site_url('leave-types'))->with('success', 'Leave type created.');
    }

    public function edit(int $id): string
    {
        $type = model(LeaveTypeModel::class)->find($id);

        if ($type === null) {
            throw PageNotFoundException::forPageNotFound('Leave type not found.');
        }

        return view('leave/types/edit', [
            'title' => 'Edit leave type',
            'type'  => $type,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = (new LeaveService())->saveType($id, (array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('leave-types/' . $id . '/edit'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The leave type was not updated.');
        }

        return redirect()->to(site_url('leave-types'))->with('success', 'Leave type updated.');
    }

    public function activate(int $id): RedirectResponse
    {
        $result = (new LeaveService())->setTypeActive($id, true, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('leave-types'))
                ->with('errors', $result['errors'])
                ->with('error', 'The leave type was not activated.');
        }

        return redirect()->to(site_url('leave-types'))->with('success', 'Leave type activated.');
    }

    public function deactivate(int $id): RedirectResponse
    {
        $result = (new LeaveService())->setTypeActive($id, false, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('leave-types'))
                ->with('errors', $result['errors'])
                ->with('error', 'The leave type was not deactivated.');
        }

        return redirect()->to(site_url('leave-types'))->with('success', 'Leave type deactivated.');
    }
}
