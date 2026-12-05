<?php

declare(strict_types=1);

namespace App\Controllers\Administration;

use App\Controllers\BaseController;
use App\Services\Settings\CompanySettingsService;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Company profile used on payslips, reports and page headers.
 */
class CompanySettingsController extends BaseController
{
    public function index(): string
    {
        $service = new CompanySettingsService();

        return view('settings/index', [
            'title'            => 'Company settings',
            'settings'         => $service->current(),
            'currencies'       => CompanySettingsService::CURRENCIES,
            'policies'         => CompanySettingsService::PAYROLL_POLICIES,
            'timezones'        => $service->timezones(),
            'applicationZone'  => config('App')->appTimezone,
        ]);
    }

    public function update(): RedirectResponse
    {
        $result = (new CompanySettingsService())->update(
            $this->request->getPost(),
            (int) auth_id(),
        );

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('company-settings'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'The company settings were not saved.');
        }

        return redirect()
            ->to(site_url('company-settings'))
            ->with('success', 'Company settings updated and audited.');
    }
}
