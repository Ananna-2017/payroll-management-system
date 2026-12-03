<?php

declare(strict_types=1);

namespace App\Services\Salary;

use App\Models\EmployeeModel;
use App\Models\SalaryComponentModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use DateTimeImmutable;
use Throwable;

/**
 * Employee salary structure lifecycle.
 *
 * Drafts are editable. Activation closes the previous active structure the
 * day before the new effective date and marks it superseded. Active and
 * superseded structures are never edited, so history stays intact.
 */
final class SalaryStructureService
{
    private SalaryCalculator $calculator;

    public function __construct(?SalaryCalculator $calculator = null)
    {
        $this->calculator = $calculator ?? new SalaryCalculator();
    }

    /**
     * @return array{employee: array<string, mixed>, structures: list<array<string, mixed>>, current: array<string, mixed>|null}|null
     */
    public function forEmployee(int $employeeId): ?array
    {
        $employee = model(EmployeeModel::class)->findWithRelations($employeeId);

        if ($employee === null) {
            return null;
        }

        $structures = model(SalaryStructureModel::class)->forEmployee($employeeId);
        $items      = model(SalaryStructureItemModel::class)->forStructures(
            array_map(static fn (array $row): int => (int) $row['id'], $structures),
        );

        $current = null;

        foreach ($structures as &$structure) {
            $totals = $this->calculator->calculate(
                (string) $structure['basic_salary'],
                $items[(int) $structure['id']] ?? [],
            );
            $structure['items']  = $totals['lines'];
            $structure['totals'] = $totals;

            if ($structure['status'] === SalaryStructureModel::STATUS_ACTIVE) {
                $current = $structure;
            }
        }

        unset($structure);

        return [
            'employee'   => $employee,
            'structures' => $structures,
            'current'    => $current,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDetailed(int $id): ?array
    {
        $structure = model(SalaryStructureModel::class)->findWithEmployee($id);

        if ($structure === null) {
            return null;
        }

        $totals              = $this->calculator->calculate(
            (string) $structure['basic_salary'],
            model(SalaryStructureItemModel::class)->forStructure($id),
        );
        $structure['items']  = $totals['lines'];
        $structure['totals'] = $totals;

        return $structure;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function create(int $employeeId, array $input, int $actorId): array
    {
        $employee = model(EmployeeModel::class)->find($employeeId);

        if ($employee === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Employee not found.']];
        }

        if ((string) $employee['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Salary structures can only be created for active employees.']];
        }

        $prepared = $this->prepare($employee, $input);

        if ($prepared['errors'] !== []) {
            return ['ok' => false, 'id' => null, 'errors' => $prepared['errors']];
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $data = $prepared['data'];
            $data['employee_id'] = $employeeId;
            $data['status']      = SalaryStructureModel::STATUS_DRAFT;
            $data['created_by']  = $actorId;

            $structureId = (int) model(SalaryStructureModel::class)->insert($data, true);

            $this->insertItems($structureId, $prepared['items']);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Salary structure create failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => null,
                'errors' => ['_form' => 'The salary structure could not be created. Please try again.'],
            ];
        }

        service('audit')->log(
            'salary_structure.created',
            'salary_structure',
            $structureId,
            'Draft salary structure for ' . $employee['employee_code'] . ' effective ' . $prepared['data']['effective_from'] . ' created',
            null,
            $this->payload($prepared['data'], $prepared['items'], $employee),
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $structureId, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function update(int $id, array $input, int $actorId): array
    {
        $model     = model(SalaryStructureModel::class);
        $structure = $model->find($id);

        if ($structure === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Salary structure not found.']];
        }

        if ($structure['status'] !== SalaryStructureModel::STATUS_DRAFT) {
            return ['ok' => false, 'id' => $id, 'errors' => ['_form' => 'Only draft salary structures can be edited. Active and superseded structures are immutable.']];
        }

        $employee = model(EmployeeModel::class)->find((int) $structure['employee_id']);

        if ($employee === null) {
            return ['ok' => false, 'id' => $id, 'errors' => ['_form' => 'Employee not found.']];
        }

        if ((string) $employee['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            return ['ok' => false, 'id' => $id, 'errors' => ['_form' => 'Salary structures for inactive employees cannot be edited.']];
        }

        $existingItems = model(SalaryStructureItemModel::class)->forStructure($id);
        $prepared      = $this->prepare($employee, $input, $existingItems);

        if ($prepared['errors'] !== []) {
            return ['ok' => false, 'id' => $id, 'errors' => $prepared['errors']];
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $model->update($id, $prepared['data']);
            model(SalaryStructureItemModel::class)->deleteForStructure($id);
            $this->insertItems($id, $prepared['items']);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Salary structure update failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => $id,
                'errors' => ['_form' => 'The salary structure could not be updated. Please try again.'],
            ];
        }

        service('audit')->log(
            'salary_structure.updated',
            'salary_structure',
            $id,
            'Draft salary structure for ' . $employee['employee_code'] . ' updated',
            $this->payload($structure, $existingItems, $employee),
            $this->payload($prepared['data'], $prepared['items'], $employee),
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function activate(int $id, int $actorId): array
    {
        $model     = model(SalaryStructureModel::class);
        $structure = $model->find($id);

        if ($structure === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Salary structure not found.']];
        }

        if ($structure['status'] !== SalaryStructureModel::STATUS_DRAFT) {
            return ['ok' => false, 'errors' => ['_form' => 'Only draft salary structures can be activated.']];
        }

        $employee = model(EmployeeModel::class)->find((int) $structure['employee_id']);

        if ($employee === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Employee not found.']];
        }

        if ((string) $employee['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            return ['ok' => false, 'errors' => ['_form' => 'Salary structures cannot be activated for inactive employees.']];
        }

        $effectiveFrom = (string) $structure['effective_from'];

        if ($effectiveFrom < (string) $employee['joining_date']) {
            return ['ok' => false, 'errors' => ['effective_from' => 'The effective date cannot be before the employee joining date.']];
        }

        $effectiveTo = $structure['effective_to'] === null ? null : (string) $structure['effective_to'];
        $others      = $model->nonDraftForEmployee((int) $structure['employee_id'], $id);

        $predecessors = [];
        $pastActive   = [];

        foreach ($others as $other) {
            $overlaps = $this->rangesOverlap($other, $effectiveFrom, $effectiveTo);

            if ($other['status'] === SalaryStructureModel::STATUS_SUPERSEDED && $overlaps) {
                return [
                    'ok'     => false,
                    'errors' => ['_form' => 'This effective period overlaps a historical salary structure. Choose a date after the existing history.'],
                ];
            }

            if ($other['status'] !== SalaryStructureModel::STATUS_ACTIVE) {
                continue;
            }

            if ($overlaps) {
                if ((string) $other['effective_from'] >= $effectiveFrom) {
                    return [
                        'ok'     => false,
                        'errors' => ['_form' => 'An active salary structure already starts on or after this effective date.'],
                    ];
                }

                if ($effectiveTo !== null
                    && $other['effective_to'] !== null
                    && $effectiveTo < (string) $other['effective_to']) {
                    return [
                        'ok'     => false,
                        'errors' => ['_form' => 'This period would leave a gap in the current active structure. Choose a later effective date or no end date.'],
                    ];
                }

                $predecessors[] = $other;

                continue;
            }

            if ((string) $other['effective_from'] > $effectiveFrom) {
                return [
                    'ok'     => false,
                    'errors' => ['_form' => 'A newer active salary structure already exists. Activate structures in effective-date order.'],
                ];
            }

            $pastActive[] = $other;
        }

        if (count($predecessors) > 1) {
            return ['ok' => false, 'errors' => ['_form' => 'More than one active structure overlaps this period. Resolve the existing data first.']];
        }

        $items = model(SalaryStructureItemModel::class)->forStructure($id);
        $db    = db_connect();
        $db->transBegin();

        try {
            $superseded = [];

            foreach (array_merge($predecessors, $pastActive) as $old) {
                $oldEnd = $old['effective_to'] === null ? null : (string) $old['effective_to'];
                $close  = $this->dayBefore($effectiveFrom);

                if ($oldEnd !== null && $oldEnd < $close) {
                    $close = $oldEnd;
                }

                if ($close < (string) $old['effective_from']) {
                    $db->transRollback();

                    return [
                        'ok'     => false,
                        'errors' => ['_form' => 'The effective date is too close to the previous structure. Choose a later date.'],
                    ];
                }

                $model->update((int) $old['id'], [
                    'status'       => SalaryStructureModel::STATUS_SUPERSEDED,
                    'effective_to' => $close,
                ]);

                $superseded[] = array_merge($old, [
                    'status'       => SalaryStructureModel::STATUS_SUPERSEDED,
                    'effective_to' => $close,
                ]);
            }

            $model->update($id, ['status' => SalaryStructureModel::STATUS_ACTIVE]);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Salary structure activation failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'errors' => ['_form' => 'The salary structure could not be activated. Please try again.']];
        }

        service('audit')->log(
            'salary_structure.activated',
            'salary_structure',
            $id,
            'Salary structure for ' . $employee['employee_code'] . ' activated effective ' . $effectiveFrom,
            $this->payload($structure, $items, $employee),
            $this->payload(array_merge($structure, ['status' => SalaryStructureModel::STATUS_ACTIVE]), $items, $employee),
            null,
            $actorId,
        );

        foreach ($superseded as $old) {
            service('audit')->log(
                'salary_structure.superseded',
                'salary_structure',
                (int) $old['id'],
                'Previous salary structure for ' . $employee['employee_code'] . ' superseded effective ' . $effectiveFrom,
                $this->payload($old, [], $employee),
                $this->payload($old, [], $employee),
                null,
                $actorId,
            );
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed>      $employee
     * @param array<string, mixed>      $input
     * @param list<array<string, mixed>> $existingItems
     *
     * @return array{data: array<string, mixed>, items: list<array<string, mixed>>, errors: array<string, string>}
     */
    private function prepare(array $employee, array $input, array $existingItems = []): array
    {
        $data = [
            'effective_from' => trim((string) ($input['effective_from'] ?? '')),
            'effective_to'   => trim((string) ($input['effective_to'] ?? '')),
            'basic_salary'   => trim((string) ($input['basic_salary'] ?? '')),
            'notes'          => trim((string) ($input['notes'] ?? '')),
        ];

        $errors = [];

        if ($data['effective_from'] === '' || ! $this->isValidDate($data['effective_from'])) {
            $errors['effective_from'] = 'Enter a valid effective-from date (YYYY-MM-DD).';
        } elseif ($data['effective_from'] < (string) $employee['joining_date']) {
            $errors['effective_from'] = 'The effective date cannot be before the employee joining date.';
        }

        if ($data['effective_to'] === '') {
            $data['effective_to'] = null;
        } elseif (! $this->isValidDate($data['effective_to'])) {
            $errors['effective_to'] = 'Enter a valid effective-to date (YYYY-MM-DD) or leave it blank.';
        } elseif (isset($data['effective_from']) && $this->isValidDate($data['effective_from'])
            && $data['effective_to'] < $data['effective_from']) {
            $errors['effective_to'] = 'The effective-to date cannot be before the effective-from date.';
        }

        $basicMinor = $this->calculator->toMinor($data['basic_salary']);

        if ($basicMinor === null || $basicMinor <= 0) {
            $errors['basic_salary'] = 'Enter a basic salary greater than zero (up to 9,999,999,999.99).';
        } else {
            $data['basic_salary'] = $this->calculator->formatMinor($basicMinor);
        }

        if (mb_strlen($data['notes']) > 255) {
            $errors['notes'] = 'Notes must be 255 characters or fewer.';
        }

        $allowedInactive = array_map(
            static fn (array $item): int => (int) $item['salary_component_id'],
            $existingItems,
        );

        $items = $this->normaliseItems($input['items'] ?? null, $allowedInactive, $errors);

        return ['data' => $data, 'items' => $items, 'errors' => $errors];
    }

    /**
     * @param mixed     $rawItems
     * @param list<int> $allowedInactive
     * @param array<string, string> $errors
     *
     * @return list<array<string, mixed>>
     */
    private function normaliseItems(mixed $rawItems, array $allowedInactive, array &$errors): array
    {
        if (! is_array($rawItems)) {
            return [];
        }

        $rows = [];

        foreach ($rawItems as $key => $row) {
            if (! is_array($row) || (string) ($row['included'] ?? '') !== '1') {
                continue;
            }

            $componentId = filter_var($key, FILTER_VALIDATE_INT);

            if ($componentId === false || $componentId <= 0) {
                $errors['items'] = 'One or more salary components were invalid.';

                continue;
            }

            $rows[(int) $componentId] = $row;
        }

        if ($rows === []) {
            return [];
        }

        $components = model(SalaryComponentModel::class)
            ->whereIn('id', array_keys($rows))
            ->findAll();

        $byId = [];

        foreach ($components as $component) {
            $byId[(int) $component['id']] = $component;
        }

        $items = [];

        foreach ($rows as $componentId => $row) {
            $component = $byId[$componentId] ?? null;

            if ($component === null) {
                $errors['items.' . $componentId] = 'Select a valid salary component.';

                continue;
            }

            if ((int) $component['is_active'] !== 1 && ! in_array($componentId, $allowedInactive, true)) {
                $errors['items.' . $componentId] = 'This salary component is inactive.';

                continue;
            }

            $calculationType = (string) $component['calculation_type'];
            $item = [
                'salary_component_id' => $componentId,
                'amount'              => null,
                'percentage'          => null,
                'calculation_base'    => null,
                'taxable_override'    => null,
            ];

            if ($calculationType === SalaryComponentModel::CALC_FIXED) {
                $minor = $this->calculator->toMinor($row['amount'] ?? null);

                if ($minor === null || $minor <= 0) {
                    $errors['items.' . $componentId . '.amount'] = 'Enter an amount greater than zero.';

                    continue;
                }

                $item['amount'] = $this->calculator->formatMinor($minor);
            } else {
                $rate = $this->calculator->rateToScaled($row['percentage'] ?? null);

                if ($rate === null || $rate <= 0 || $rate > 1000000) {
                    $errors['items.' . $componentId . '.percentage'] = 'Enter a percentage greater than 0 and no more than 100.';

                    continue;
                }

                $item['percentage']       = $this->formatRate($rate);
                $item['calculation_base'] = 'basic';
            }

            $override = $row['taxable_override'] ?? '';

            if ($override === '0' || $override === 0) {
                $item['taxable_override'] = 0;
            } elseif ($override === '1' || $override === 1) {
                $item['taxable_override'] = 1;
            } elseif ($override !== '' && $override !== null) {
                $errors['items.' . $componentId . '.taxable_override'] = 'Select a valid taxable override.';
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function insertItems(int $structureId, array $items): void
    {
        $model = model(SalaryStructureItemModel::class);

        foreach ($items as $item) {
            $item['salary_structure_id'] = $structureId;
            $model->insert($item);
        }
    }

    /**
     * @param array<string, mixed>       $structure
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>       $employee
     *
     * @return array<string, mixed>
     */
    private function payload(array $structure, array $items, array $employee): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = [
                'salary_component_id' => $item['salary_component_id'] ?? null,
                'component_code'      => $item['component_code'] ?? null,
                'amount'              => $item['amount'] ?? null,
                'percentage'          => $item['percentage'] ?? null,
                'calculation_base'    => $item['calculation_base'] ?? null,
                'taxable_override'    => $item['taxable_override'] ?? null,
            ];
        }

        return [
            'employee_id'    => $structure['employee_id'] ?? $employee['id'] ?? null,
            'employee_code'  => $employee['employee_code'] ?? null,
            'effective_from' => $structure['effective_from'] ?? null,
            'effective_to'   => $structure['effective_to'] ?? null,
            'basic_salary'   => $structure['basic_salary'] ?? null,
            'status'         => $structure['status'] ?? null,
            'notes'          => $structure['notes'] ?? null,
            'items'          => $lines,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rangesOverlap(array $row, string $from, ?string $to): bool
    {
        $rowFrom = (string) $row['effective_from'];
        $rowTo   = $row['effective_to'] === null ? null : (string) $row['effective_to'];
        $newTo   = $to ?? '9999-12-31';

        if ($rowFrom > $newTo) {
            return false;
        }

        return $rowTo === null || $rowTo >= $from;
    }

    private function dayBefore(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
    }

    private function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
    }

    private function formatRate(int $rate): string
    {
        return intdiv($rate, 10000) . '.' . str_pad((string) ($rate % 10000), 4, '0', STR_PAD_LEFT);
    }
}
