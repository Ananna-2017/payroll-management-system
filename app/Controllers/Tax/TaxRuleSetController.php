<?php

declare(strict_types=1);

namespace App\Controllers\Tax;

use App\Controllers\BaseController;
use App\Models\TaxExemptionModel;
use App\Models\TaxRuleSetModel;
use App\Services\Tax\TaxService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Authorized tax rule configuration.
 */
class TaxRuleSetController extends BaseController
{
    public function index(): string
    {
        $filters = [
            'q'      => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'status' => $this->statusFilter($this->request->getGet('status')),
        ];

        return view('tax/rule_sets/index', [
            'title'         => 'Tax rule sets',
            'ruleSets'      => model(TaxRuleSetModel::class)->search($filters),
            'filters'       => $filters,
            'statuses'      => TaxRuleSetModel::STATUSES,
            'canConfigure'  => auth_can('tax.configure'),
        ]);
    }

    public function store(): RedirectResponse
    {
        $result = $this->service()->createRuleSet((array) $this->request->getPost(), (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('tax/rule-sets'))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', $result['errors']['_form'] ?? 'The tax rule set was not created.');
        }

        return redirect()
            ->to(site_url('tax/rule-sets/' . $result['id']))
            ->with('success', 'Tax rule set created as a draft. Add slabs and exemption rules, then activate it after review.');
    }

    public function show(int $id): string
    {
        $ruleSet = $this->service()->findRuleSet($id);

        if ($ruleSet === null) {
            throw PageNotFoundException::forPageNotFound('Tax rule set not found.');
        }

        return view('tax/rule_sets/show', [
            'title'         => 'Tax rule set ' . $ruleSet['version_label'],
            'ruleSet'       => $ruleSet,
            'slabs'         => $ruleSet['slabs'],
            'exemptions'    => $ruleSet['exemptions'],
            'ruleTypes'     => TaxExemptionModel::TYPES,
            'canConfigure'  => auth_can('tax.configure'),
            'isDraft'       => (string) $ruleSet['status'] === TaxRuleSetModel::STATUS_DRAFT,
            'isActive'      => (string) $ruleSet['status'] === TaxRuleSetModel::STATUS_ACTIVE,
        ]);
    }

    public function update(int $id): RedirectResponse
    {
        $result = $this->service()->updateRuleSet($id, (array) $this->request->getPost(), (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax rule set was not updated.', 'Tax rule set updated.');
    }

    public function addSlab(int $id): RedirectResponse
    {
        $result = $this->service()->addSlab($id, (array) $this->request->getPost(), (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax slab was not added.', 'Tax slab added.');
    }

    public function deleteSlab(int $id, int $slabId): RedirectResponse
    {
        $result = $this->service()->deleteSlab($id, $slabId, (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax slab was not deleted.', 'Tax slab deleted.');
    }

    public function addExemption(int $id): RedirectResponse
    {
        $result = $this->service()->addExemption($id, (array) $this->request->getPost(), (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax rule was not added.', 'Tax rule added.');
    }

    public function deleteExemption(int $id, int $exemptionId): RedirectResponse
    {
        $result = $this->service()->deleteExemption($id, $exemptionId, (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax rule was not deleted.', 'Tax rule deleted.');
    }

    public function activate(int $id): RedirectResponse
    {
        $reviewed = (string) $this->request->getPost('reviewed') === '1';
        $result   = $this->service()->activate($id, $reviewed, (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax rule set was not activated.', 'Tax rule set activated. Payroll will use it for matching periods.');
    }

    public function archive(int $id): RedirectResponse
    {
        $result = $this->service()->archive($id, (int) auth_id());

        return $this->backToRuleSet($id, $result, 'The tax rule set was not archived.', 'Tax rule set archived. Existing payroll snapshots are unchanged.');
    }

    public function delete(int $id): RedirectResponse
    {
        $result = $this->service()->deleteRuleSet($id, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to(site_url('tax/rule-sets/' . $id))
                ->with('errors', $result['errors'])
                ->with('error', $result['errors']['_form'] ?? 'The tax rule set was not deleted.');
        }

        return redirect()
            ->to(site_url('tax/rule-sets'))
            ->with('success', 'Draft tax rule set deleted.');
    }

    /**
     * @param array{ok: bool, errors: array<string, string>} $result
     */
    private function backToRuleSet(int $id, array $result, string $failure, string $success): RedirectResponse
    {
        if (! $result['ok']) {
            return redirect()
                ->to(site_url('tax/rule-sets/' . $id))
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', $result['errors']['_form'] ?? $failure);
        }

        return redirect()
            ->to(site_url('tax/rule-sets/' . $id))
            ->with('success', $success);
    }

    private function statusFilter(mixed $value): ?string
    {
        $value = trim((string) $value);

        return in_array($value, TaxRuleSetModel::STATUSES, true) ? $value : null;
    }

    private function service(): TaxService
    {
        return new TaxService();
    }
}
