<?php

declare(strict_types=1);

namespace App\Services\Salary;

use App\Models\SalaryComponentModel;
use Throwable;

/**
 * Salary component reference data.
 *
 * Component codes are unique. Type and calculation method cannot change once
 * a component is used by any salary structure, because that would reinterpret
 * historical lines.
 */
final class SalaryComponentService
{
    private const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function save(?int $id, array $input, int $actorId): array
    {
        $model    = model(SalaryComponentModel::class);
        $existing = $id === null ? null : $model->find($id);

        if ($id !== null && $existing === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Salary component not found.']];
        }

        $data = $this->normalise($input, $existing);

        if ($existing !== null) {
            // Keep values the form may not submit.
            $data['is_active'] = (int) ($existing['is_active'] ?? 1);
        }

        $errors = $this->validate($model, $data, $existing, $id);

        if ($errors !== []) {
            return ['ok' => false, 'id' => $id, 'errors' => $errors];
        }

        try {
            if ($existing === null) {
                $id    = (int) $model->insert($data, true);
                $event = 'salary_component.created';
                $description = 'Salary component ' . $data['component_code'] . ' created';
                $before = null;
            } else {
                $event = 'salary_component.updated';
                $description = 'Salary component ' . $data['component_code'] . ' updated';
                $before = $this->payload($existing);
            }

            service('audit')->log(
                $event,
                'salary_component',
                $id,
                $description,
                $before,
                $this->payload($data),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Salary component save failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => null,
                'errors' => ['_form' => 'The salary component could not be saved. Please try again.'],
            ];
        }

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function setActive(int $id, bool $active, int $actorId): array
    {
        $model    = model(SalaryComponentModel::class);
        $existing = $model->find($id);

        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Salary component not found.']];
        }

        if (! $active && $model->usedByNonSupersededStructure($id)) {
            return [
                'ok'     => false,
                'errors' => ['_form' => 'This component is used by a draft or active salary structure. Remove it from those structures first.'],
            ];
        }

        try {
            $model->update($id, ['is_active' => $active ? 1 : 0]);

            service('audit')->log(
                $active ? 'salary_component.activated' : 'salary_component.deactivated',
                'salary_component',
                $id,
                'Salary component ' . $existing['component_code'] . ($active ? ' activated' : ' deactivated'),
                $this->payload($existing),
                array_merge($this->payload($existing), ['is_active' => $active ? 1 : 0]),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Salary component status change failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'errors' => ['_form' => 'The salary component status could not be changed.']];
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $existing
     *
     * @return array<string, mixed>
     */
    private function normalise(array $input, ?array $existing): array
    {
        $type = trim((string) ($input['component_type'] ?? ''));
        $calc = trim((string) ($input['calculation_type'] ?? ''));
        $order = filter_var($input['display_order'] ?? 10, FILTER_VALIDATE_INT);

        return [
            'component_code'   => mb_strtoupper(trim((string) ($input['component_code'] ?? ''))),
            'component_name'   => trim((string) ($input['component_name'] ?? '')),
            'component_type'   => $type,
            'calculation_type' => $calc,
            'taxable'          => isset($input['taxable']) ? 1 : 0,
            'is_recurring'     => isset($input['is_recurring']) ? 1 : 0,
            'is_active'        => $existing === null ? 1 : (int) ($existing['is_active'] ?? 1),
            'display_order'    => $order === false ? 10 : (int) $order,
        ];
    }

    /**
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $existing
     *
     * @return array<string, string>
     */
    private function validate(
        SalaryComponentModel $model,
        array $data,
        ?array $existing,
        ?int $id,
    ): array {
        $validation = service('validation', null, false);
        $validation->setRules(
            [
                'component_code'   => 'required|max_length[30]',
                'component_name'   => 'required|max_length[120]',
                'component_type'   => 'required|in_list[earning,deduction]',
                'calculation_type' => 'required|in_list[fixed,percentage]',
                'display_order'    => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[9999]',
            ],
            [
                'component_code' => [
                    'required'   => 'A component code is required.',
                    'max_length' => 'The component code must be 30 characters or fewer.',
                ],
                'component_name' => [
                    'required'   => 'A component name is required.',
                    'max_length' => 'The component name must be 120 characters or fewer.',
                ],
                'component_type'   => ['in_list' => 'Select earning or deduction.'],
                'calculation_type' => ['in_list' => 'Select fixed or percentage.'],
                'display_order'    => [
                    'integer'                  => 'Display order must be a whole number.',
                    'greater_than_equal_to'    => 'Display order cannot be negative.',
                    'less_than_equal_to'       => 'Display order must be 9999 or less.',
                ],
            ],
        );

        $errors = $validation->run($data) ? [] : $validation->getErrors();

        if ($data['component_code'] !== '' && preg_match(self::CODE_PATTERN, $data['component_code']) !== 1) {
            $errors['component_code'] = 'Use letters, numbers, hyphens or underscores only.';
        }

        if ($data['component_code'] !== '' && $model->codeExists($data['component_code'], $id)) {
            $errors['component_code'] = 'This component code is already in use.';
        }

        if ($existing !== null && $model->usedByAnyStructure($id ?? 0)) {
            if ((string) $existing['component_type'] !== $data['component_type']) {
                $errors['component_type'] = 'The type cannot change after the component is used in a salary structure.';
            }

            if ((string) $existing['calculation_type'] !== $data['calculation_type']) {
                $errors['calculation_type'] = 'The calculation method cannot change after the component is used in a salary structure.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return [
            'component_code'   => $data['component_code'] ?? null,
            'component_name'   => $data['component_name'] ?? null,
            'component_type'   => $data['component_type'] ?? null,
            'calculation_type' => $data['calculation_type'] ?? null,
            'taxable'          => $data['taxable'] ?? null,
            'is_recurring'     => $data['is_recurring'] ?? null,
            'is_active'        => $data['is_active'] ?? null,
            'display_order'    => $data['display_order'] ?? null,
        ];
    }
}
