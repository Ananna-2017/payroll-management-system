<?php

declare(strict_types=1);

namespace App\Controllers\Administration;

use App\Controllers\BaseController;
use App\Services\Audit\AuditLogQueryService;

/**
 * Read-only, permission-gated audit trail browser.
 *
 * There are deliberately no create, update or delete routes for audit logs.
 */
class AuditLogController extends BaseController
{
    public function index(): string
    {
        $service = new AuditLogQueryService();
        $filters = $service->normalizeFilters($this->request->getGet());
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $result  = $service->search($filters, $page);

        return view('audit/index', [
            'title'       => 'Audit logs',
            'filters'     => $filters,
            'items'       => $result['items'],
            'total'       => $result['total'],
            'page'        => $result['page'],
            'perPage'     => $result['perPage'],
            'pageCount'   => $result['pageCount'],
            'events'      => $service->eventCodes(),
            'targets'     => $service->targetTypes(),
            'users'       => $service->users(),
        ]);
    }
}
