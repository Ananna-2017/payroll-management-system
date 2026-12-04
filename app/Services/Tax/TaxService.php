<?php

declare(strict_types=1);

namespace App\Services\Tax;

use App\Models\TaxExemptionModel;
use App\Models\TaxRuleSetModel;
use App\Models\TaxSlabModel;
use App\Services\Audit\AuditLogService;
use App\Services\Leave\LeaveService;
use App\Services\Salary\SalaryCalculator;
use InvalidArgumentException;
use Throwable;

/**
 * Tax rule set lifecycle and payroll resolution.
 *
 * Draft rule sets are editable. Activation requires an explicit reviewer
 * confirmation, at least one valid slab, and no date overlap with another
 * active rule set. Active rule sets are immutable; they can only be archived.
 */
final class TaxService
{
    private const MAX_TAX_YEAR      = 30;
    private const MAX_VERSION_LABEL = 100;
    private const MAX_NOTES         = 500;
    private const MAX_DESCRIPTION   = 255;
    private const MAX_RULE_CODE     = 40;

    private TaxRuleSetModel $ruleSets;
    private TaxSlabModel $slabs;
    private TaxExemptionModel $exemptions;
    private TaxCalculator $calculator;
    private SalaryCalculator $money;
    private AuditLogService $audit;

    public function __construct(
        ?TaxRuleSetModel $ruleSets = null,
        ?TaxSlabModel $slabs = null,
        ?TaxExemptionModel $exemptions = null,
        ?TaxCalculator $calculator = null,
    ) {
        $this->ruleSets    = $ruleSets ?? model(TaxRuleSetModel::class);
        $this->slabs       = $slabs ?? model(TaxSlabModel::class);
        $this->exemptions  = $exemptions ?? model(TaxExemptionModel::class);
        $this->calculator  = $calculator ?? new TaxCalculator();
        $this->money       = new SalaryCalculator();
        $this->audit       = new AuditLogService();
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function createRuleSet(array $input, int $actorId): array
    {
        [$errors, $data] = $this->validateRuleSetInput($input);

        if ($errors !== []) {
            return ['ok' => false, 'id' => null, 'errors' => $errors];
        }

        try {
            $id = (int) $this->ruleSets->insert([
                'country_code'   => TaxRuleSetModel::COUNTRY_DEFAULT,
                'tax_year'       => $data['tax_year'],
                'effective_from' => $data['effective_from'],
                'effective_to'   => $data['effective_to'],
                'version_label'  => $data['version_label'],
                'status'         => TaxRuleSetModel::STATUS_DRAFT,
                'is_placeholder' => $data['is_placeholder'],
                'notes'          => $data['notes'],
                'created_by'     => $actorId,
            ], true);

            if ($id <= 0) {
                throw new \RuntimeException('Tax rule set insert did not return an id.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Tax rule set create failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule set could not be created. Please try again.');
        }

        $this->audit->log(
            'tax_rule_set.created',
            'tax_rule_set',
            $id,
            sprintf('Tax rule set %s (%s) created as a draft.', $data['version_label'], $data['tax_year']),
            null,
            $data + ['status' => TaxRuleSetModel::STATUS_DRAFT],
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function updateRuleSet(int $id, array $input, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($id);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Only a draft tax rule set can be edited. Archive it and create a new version.');
        }

        [$errors, $data] = $this->validateRuleSetInput($input, $id);

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        try {
            $this->ruleSets->update($id, [
                'tax_year'       => $data['tax_year'],
                'effective_from' => $data['effective_from'],
                'effective_to'   => $data['effective_to'],
                'version_label'  => $data['version_label'],
                'is_placeholder' => $data['is_placeholder'],
                'notes'          => $data['notes'],
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Tax rule set update failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule set could not be updated.');
        }

        $this->audit->log(
            'tax_rule_set.updated',
            'tax_rule_set',
            $id,
            sprintf('Tax rule set %s updated.', $data['version_label']),
            $this->auditFields($ruleSet),
            $data,
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function addSlab(int $ruleSetId, array $input, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($ruleSetId);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Slabs can only be changed on a draft tax rule set.');
        }

        $lowerRaw = trim((string) ($input['lower_limit'] ?? ''));
        $upperRaw = trim((string) ($input['upper_limit'] ?? ''));
        $rateRaw  = trim((string) ($input['rate_percent'] ?? ''));

        $lower = $this->money->toMinor($lowerRaw);
        $rate  = $this->money->rateToScaled($rateRaw);

        if ($lower === null) {
            return ['ok' => false, 'errors' => ['lower_limit' => 'Enter a valid lower limit (for example 0 or 10000.00).']];
        }

        if ($rate === null) {
            return ['ok' => false, 'errors' => ['rate_percent' => 'Enter a rate between 0 and 100 with up to four decimals.']];
        }

        $upper = null;

        if ($upperRaw !== '') {
            $upper = $this->money->toMinor($upperRaw);

            if ($upper === null) {
                return ['ok' => false, 'errors' => ['upper_limit' => 'Enter a valid upper limit or leave it blank for no limit.']];
            }

            if ($upper <= $lower) {
                return ['ok' => false, 'errors' => ['upper_limit' => 'The upper limit must be greater than the lower limit.']];
            }
        }

        foreach ($this->slabs->forSet($ruleSetId) as $existing) {
            $existingLower = $this->money->toMinor($existing['lower_limit']) ?? 0;
            $existingUpper = $existing['upper_limit'] === null
                ? null
                : $this->money->toMinor($existing['upper_limit']);

            if ($this->rangesOverlap($lower, $upper, $existingLower, $existingUpper)) {
                return $this->failure('This slab overlaps an existing slab. Slabs may touch at boundaries but cannot overlap.');
            }
        }

        $displayOrder = $this->slabs->maxDisplayOrder($ruleSetId) + 1;

        try {
            $id = (int) $this->slabs->insert([
                'tax_rule_set_id' => $ruleSetId,
                'lower_limit'     => $this->money->formatMinor($lower),
                'upper_limit'     => $upper === null ? null : $this->money->formatMinor($upper),
                'rate_percent'    => $rateRaw,
                'display_order'   => $displayOrder,
            ], true);

            if ($id <= 0) {
                throw new \RuntimeException('Tax slab insert did not return an id.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Tax slab create failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax slab could not be added.');
        }

        $this->audit->log(
            'tax_slab.added',
            'tax_rule_set',
            $ruleSetId,
            sprintf('Tax slab %s-%s at %s%% added to %s.', $this->money->formatMinor($lower), $upper === null ? 'unlimited' : $this->money->formatMinor($upper), $rateRaw, (string) $ruleSet['version_label']),
            null,
            ['lower_limit' => $this->money->formatMinor($lower), 'upper_limit' => $upper === null ? null : $this->money->formatMinor($upper), 'rate_percent' => $rateRaw],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function deleteSlab(int $ruleSetId, int $slabId, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($ruleSetId);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Slabs can only be changed on a draft tax rule set.');
        }

        $slab = $this->slabs->where('id', $slabId)
            ->where('tax_rule_set_id', $ruleSetId)
            ->first();

        if ($slab === null) {
            return $this->failure('Tax slab not found for this rule set.');
        }

        try {
            $this->slabs->delete($slabId);
        } catch (Throwable $e) {
            log_message('error', 'Tax slab delete failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax slab could not be deleted.');
        }

        $this->audit->log(
            'tax_slab.deleted',
            'tax_rule_set',
            $ruleSetId,
            sprintf('Tax slab removed from %s.', (string) $ruleSet['version_label']),
            ['lower_limit' => $slab['lower_limit'], 'upper_limit' => $slab['upper_limit'], 'rate_percent' => $slab['rate_percent']],
            null,
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function addExemption(int $ruleSetId, array $input, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($ruleSetId);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Exemption rules can only be changed on a draft tax rule set.');
        }

        $code        = mb_strtoupper(trim((string) ($input['rule_code'] ?? '')));
        $description = trim((string) ($input['description'] ?? ''));
        $type        = trim((string) ($input['rule_type'] ?? ''));
        $amountRaw   = trim((string) ($input['amount'] ?? ''));
        $percentRaw  = trim((string) ($input['percentage'] ?? ''));
        $limitRaw    = trim((string) ($input['limit_amount'] ?? ''));

        $errors = [];

        if (preg_match('/^[A-Z0-9_]{2,' . self::MAX_RULE_CODE . '}$/', $code) !== 1) {
            $errors['rule_code'] = 'Use 2 to 40 uppercase letters, digits or underscores.';
        } elseif ($this->exemptions->codeExists($ruleSetId, $code)) {
            $errors['rule_code'] = 'This rule code already exists in the rule set.';
        }

        if ($description === '' || mb_strlen($description) > self::MAX_DESCRIPTION) {
            $errors['description'] = sprintf('Enter a description of %d characters or fewer.', self::MAX_DESCRIPTION);
        }

        if (! in_array($type, TaxExemptionModel::TYPES, true)) {
            $errors['rule_type'] = 'Choose a supported rule type.';
        }

        $hasAmount  = $amountRaw !== '';
        $hasPercent = $percentRaw !== '';

        $amount  = null;
        $percent = null;
        $limit   = null;

        if ($hasAmount) {
            $amount = $this->money->toMinor($amountRaw);

            if ($amount === null) {
                $errors['amount'] = 'Enter a valid amount.';
            }
        }

        if ($hasPercent) {
            $percent = $this->money->rateToScaled($percentRaw);

            if ($percent === null) {
                $errors['percentage'] = 'Enter a percentage between 0 and 100.';
            }
        }

        if ($limitRaw !== '') {
            $limit = $this->money->toMinor($limitRaw);

            if ($limit === null) {
                $errors['limit_amount'] = 'Enter a valid limit amount or leave it blank.';
            }
        }

        if ($type === TaxExemptionModel::TYPE_THRESHOLD) {
            if (! $hasAmount || $hasPercent) {
                $errors['amount'] = 'A threshold requires a fixed amount and no percentage.';
            }
        } elseif ($hasAmount === $hasPercent) {
            $errors['amount'] = 'Provide exactly one of amount or percentage.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $data = [
            'tax_rule_set_id' => $ruleSetId,
            'rule_code'       => $code,
            'description'     => $description,
            'rule_type'       => $type,
            'amount'          => $amount === null ? null : $this->money->formatMinor($amount),
            'percentage'      => $percent === null ? null : $percentRaw,
            'limit_amount'    => $limit === null ? null : $this->money->formatMinor($limit),
            'rule_config'     => null,
        ];

        try {
            $id = (int) $this->exemptions->insert($data, true);

            if ($id <= 0) {
                throw new \RuntimeException('Tax exemption insert did not return an id.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Tax exemption create failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule could not be added.');
        }

        $this->audit->log(
            'tax_exemption.added',
            'tax_rule_set',
            $ruleSetId,
            sprintf('Tax rule %s (%s) added to %s.', $code, $type, (string) $ruleSet['version_label']),
            null,
            $data,
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function deleteExemption(int $ruleSetId, int $exemptionId, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($ruleSetId);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Exemption rules can only be changed on a draft tax rule set.');
        }

        $rule = $this->exemptions->where('id', $exemptionId)
            ->where('tax_rule_set_id', $ruleSetId)
            ->first();

        if ($rule === null) {
            return $this->failure('Tax rule not found for this rule set.');
        }

        try {
            $this->exemptions->delete($exemptionId);
        } catch (Throwable $e) {
            log_message('error', 'Tax exemption delete failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule could not be deleted.');
        }

        $this->audit->log(
            'tax_exemption.deleted',
            'tax_rule_set',
            $ruleSetId,
            sprintf('Tax rule %s removed from %s.', (string) $rule['rule_code'], (string) $ruleSet['version_label']),
            [
                'rule_code'   => $rule['rule_code'],
                'rule_type'   => $rule['rule_type'],
                'amount'      => $rule['amount'],
                'percentage'  => $rule['percentage'],
                'limit_amount' => $rule['limit_amount'],
            ],
            null,
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function activate(int $id, bool $reviewed, int $actorId): array
    {
        if (! $reviewed) {
            return ['ok' => false, 'errors' => ['_form' => 'Confirm that a qualified tax reviewer has reviewed this rule set before activation.']];
        }

        $ruleSet = $this->ruleSets->find($id);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Only a draft tax rule set can be activated.');
        }

        $slabs      = $this->slabs->forSet($id);
        $exemptions = $this->exemptions->forSet($id);

        if ($slabs === []) {
            return $this->failure('Add at least one tax slab before activating this rule set.');
        }

        try {
            $this->calculator->calculate(0, $slabs, $exemptions);
        } catch (InvalidArgumentException $e) {
            return $this->failure('The tax configuration is invalid: ' . $e->getMessage());
        }

        if ($this->ruleSets->activeOverlaps((string) $ruleSet['effective_from'], $ruleSet['effective_to'] === null ? null : (string) $ruleSet['effective_to'], $id)) {
            return $this->failure('This rule set overlaps the effective dates of another active tax rule set.');
        }

        try {
            $this->ruleSets->update($id, [
                'status'         => TaxRuleSetModel::STATUS_ACTIVE,
                'is_placeholder' => 0,
                'approved_by'    => $actorId,
                'approved_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Tax rule set activation failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule set could not be activated.');
        }

        $this->audit->log(
            'tax_rule_set.activated',
            'tax_rule_set',
            $id,
            sprintf('Tax rule set %s (%s) activated after reviewer confirmation.', (string) $ruleSet['version_label'], (string) $ruleSet['tax_year']),
            ['status' => $ruleSet['status'], 'is_placeholder' => $ruleSet['is_placeholder']],
            ['status' => TaxRuleSetModel::STATUS_ACTIVE, 'is_placeholder' => 0, 'approved_by' => $actorId],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function archive(int $id, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($id);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_ACTIVE) {
            return $this->failure('Only an active tax rule set can be archived.');
        }

        try {
            $this->ruleSets->update($id, ['status' => TaxRuleSetModel::STATUS_ARCHIVED]);
        } catch (Throwable $e) {
            log_message('error', 'Tax rule set archive failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule set could not be archived.');
        }

        $this->audit->log(
            'tax_rule_set.archived',
            'tax_rule_set',
            $id,
            sprintf('Tax rule set %s archived.', (string) $ruleSet['version_label']),
            ['status' => $ruleSet['status']],
            ['status' => TaxRuleSetModel::STATUS_ARCHIVED],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Delete a draft rule set. Active and archived sets are retained for audit.
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function deleteRuleSet(int $id, int $actorId): array
    {
        $ruleSet = $this->ruleSets->find($id);

        if ($ruleSet === null) {
            return $this->failure('Tax rule set not found.');
        }

        if ((string) $ruleSet['status'] !== TaxRuleSetModel::STATUS_DRAFT) {
            return $this->failure('Only a draft tax rule set can be deleted. Active and archived versions are retained.');
        }

        $before = $this->auditFields($ruleSet);

        try {
            $this->ruleSets->delete($id);
        } catch (Throwable $e) {
            log_message('error', 'Tax rule set delete failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax rule set could not be deleted.');
        }

        $this->audit->log(
            'tax_rule_set.deleted',
            'tax_rule_set',
            $id,
            sprintf('Draft tax rule set %s deleted.', (string) $ruleSet['version_label']),
            $before,
            null,
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Resolve the single active rule set that applies to a payroll period.
     *
     * @return array{rule_set: array<string, mixed>|null, warnings: list<array{code: string, message: string}>}
     */
    public function resolveForPeriod(string $start, string $end): array
    {
        $sets = $this->ruleSets->activeForPeriod($start, $end);

        if ($sets === []) {
            return [
                'rule_set' => null,
                'warnings' => [[
                    'code'    => 'tax_rule_set_missing',
                    'message' => 'No active tax rule set covers this payroll period, so income tax is 0.00. Configure and activate a reviewed rule set before finalizing tax-bearing payroll.',
                ]],
            ];
        }

        if (count($sets) > 1) {
            return [
                'rule_set' => null,
                'warnings' => [[
                    'code'    => 'tax_rule_set_ambiguous',
                    'message' => 'More than one active tax rule set covers this period. Income tax is 0.00 until the overlap is resolved.',
                ]],
            ];
        }

        $set = $sets[0];
        $set['slabs']      = $this->slabs->forSet((int) $set['id']);
        $set['exemptions'] = $this->exemptions->forSet((int) $set['id']);

        $warnings = [];

        if ($set['slabs'] === []) {
            $warnings[] = [
                'code'    => 'tax_slabs_missing',
                'message' => 'The active tax rule set has no slabs, so income tax is 0.00.',
            ];
        }

        return ['rule_set' => $set, 'warnings' => $warnings];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRuleSet(int $id): ?array
    {
        $ruleSet = $this->ruleSets->findDetailed($id);

        if ($ruleSet === null) {
            return null;
        }

        $ruleSet['slabs']      = $this->slabs->forSet($id);
        $ruleSet['exemptions'] = $this->exemptions->forSet($id);

        return $ruleSet;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, string>, 1: array<string, mixed>}
     */
    private function validateRuleSetInput(array $input, ?int $ignoreId = null): array
    {
        $errors = [];
        $taxYear = trim((string) ($input['tax_year'] ?? ''));
        $version = trim((string) ($input['version_label'] ?? ''));
        $from    = trim((string) ($input['effective_from'] ?? ''));
        $to      = trim((string) ($input['effective_to'] ?? ''));
        $notes   = trim((string) ($input['notes'] ?? ''));

        if ($taxYear === '' || mb_strlen($taxYear) > self::MAX_TAX_YEAR) {
            $errors['tax_year'] = sprintf('Enter a tax year label of %d characters or fewer.', self::MAX_TAX_YEAR);
        }

        if ($version === '' || mb_strlen($version) > self::MAX_VERSION_LABEL) {
            $errors['version_label'] = sprintf('Enter a version label of %d characters or fewer.', self::MAX_VERSION_LABEL);
        }

        if (! LeaveService::isValidDate($from)) {
            $errors['effective_from'] = 'Enter a valid effective-from date (YYYY-MM-DD).';
        }

        if ($to !== '' && ! LeaveService::isValidDate($to)) {
            $errors['effective_to'] = 'Enter a valid effective-to date or leave it blank.';
        }

        if ($errors === [] && $to !== '' && $to < $from) {
            $errors['effective_to'] = 'The effective-to date cannot be before the effective-from date.';
        }

        if (mb_strlen($notes) > self::MAX_NOTES) {
            $errors['notes'] = sprintf('Notes must be %d characters or fewer.', self::MAX_NOTES);
        }

        if ($errors === [] && $this->ruleSets->versionExists($taxYear, $version, $ignoreId)) {
            $errors['version_label'] = 'This version label already exists for the selected tax year.';
        }

        return [$errors, [
            'tax_year'       => $taxYear,
            'version_label'  => $version,
            'effective_from' => $from,
            'effective_to'   => $to === '' ? null : $to,
            'notes'          => $notes === '' ? null : $notes,
            'is_placeholder' => (int) ($input['is_placeholder'] ?? 1) === 1 ? 1 : 0,
        ]];
    }

    private function rangesOverlap(int $aLower, ?int $aUpper, int $bLower, ?int $bUpper): bool
    {
        $aTop = $aUpper ?? PHP_INT_MAX;
        $bTop = $bUpper ?? PHP_INT_MAX;

        return $aLower < $bTop && $bLower < $aTop;
    }

    /**
     * @param array<string, mixed> $ruleSet
     *
     * @return array<string, mixed>
     */
    private function auditFields(array $ruleSet): array
    {
        return [
            'tax_year'       => $ruleSet['tax_year'] ?? null,
            'version_label'  => $ruleSet['version_label'] ?? null,
            'effective_from' => $ruleSet['effective_from'] ?? null,
            'effective_to'   => $ruleSet['effective_to'] ?? null,
            'status'         => $ruleSet['status'] ?? null,
            'is_placeholder' => $ruleSet['is_placeholder'] ?? null,
            'notes'          => $ruleSet['notes'] ?? null,
        ];
    }

    /**
     * @return array{ok: false, id: null, errors: array<string, string>}
     */
    private function failure(string $message): array
    {
        return ['ok' => false, 'id' => null, 'errors' => ['_form' => $message]];
    }
}
