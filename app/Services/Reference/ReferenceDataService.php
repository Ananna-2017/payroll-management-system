<?php

declare(strict_types=1);

namespace App\Services\Reference;

use App\Models\DepartmentModel;
use App\Models\DesignationModel;
use Throwable;

/**
 * Department and designation reference data.
 *
 * Reference rows are deactivated, never deleted, so historical employees and
 * payroll records keep resolving their labels.
 */
final class ReferenceDataService
{
    private const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function saveDepartment(?int $id, array $input, int $actorId): array
    {
        $model    = model(DepartmentModel::class);
        $existing = $id === null ? null : $model->find($id);

        if ($id !== null && $existing === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Department not found.']];
        }

        $name = trim((string) ($input['department_name'] ?? ''));
        $code = mb_strtoupper(trim((string) ($input['department_code'] ?? '')));

        $errors = $this->validateDepartment($model, $name, $code, $id);

        if ($errors !== []) {
            return ['ok' => false, 'id' => $id, 'errors' => $errors];
        }

        $data = [
            'department_name' => $name,
            'department_code' => $code === '' ? null : $code,
        ];

        try {
            if ($existing === null) {
                $id = (int) $model->insert($data, true);
                $event = 'department.created';
                $description = 'Department ' . $name . ' created';
                $before = null;
            } else {
                $event = 'department.updated';
                $description = 'Department ' . $name . ' updated';
                $before = $this->departmentPayload($existing);
            }

            service('audit')->log(
                $event,
                'department',
                $id,
                $description,
                $before,
                array_merge($data, ['is_active' => $existing['is_active'] ?? 1]),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Department save failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => null,
                'errors' => ['_form' => 'The department could not be saved. Please try again.'],
            ];
        }

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function saveDesignation(?int $id, array $input, int $actorId): array
    {
        $model    = model(DesignationModel::class);
        $existing = $id === null ? null : $model->find($id);

        if ($id !== null && $existing === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Designation not found.']];
        }

        $name = trim((string) ($input['designation_name'] ?? ''));

        $validation = service('validation', null, false);
        $validation->setRules(
            ['designation_name' => 'required|max_length[120]'],
            ['designation_name' => ['required' => 'A designation name is required.']],
        );

        $errors = $validation->run(['designation_name' => $name]) ? [] : $validation->getErrors();

        if ($name !== '' && $model->nameExists($name, $id)) {
            $errors['designation_name'] = 'This designation name already exists.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'id' => $id, 'errors' => $errors];
        }

        $data = ['designation_name' => $name];

        try {
            if ($existing === null) {
                $id = (int) $model->insert($data, true);
                $event = 'designation.created';
                $description = 'Designation ' . $name . ' created';
                $before = null;
            } else {
                $event = 'designation.updated';
                $description = 'Designation ' . $name . ' updated';
                $before = $this->designationPayload($existing);
            }

            service('audit')->log(
                $event,
                'designation',
                $id,
                $description,
                $before,
                array_merge($data, ['is_active' => $existing['is_active'] ?? 1]),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Designation save failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => null,
                'errors' => ['_form' => 'The designation could not be saved. Please try again.'],
            ];
        }

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function setDepartmentActive(int $id, bool $active, int $actorId): array
    {
        $model    = model(DepartmentModel::class);
        $existing = $model->find($id);

        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Department not found.']];
        }

        if ($active === false) {
            $assigned = $model->activeEmployeeCount($id);

            if ($assigned > 0) {
                return [
                    'ok'     => false,
                    'errors' => ['_form' => sprintf(
                        'Reassign the %d active employee(s) in this department before deactivating it.',
                        $assigned,
                    )],
                ];
            }
        }

        try {
            $model->update($id, ['is_active' => $active ? 1 : 0]);

            service('audit')->log(
                $active ? 'department.activated' : 'department.deactivated',
                'department',
                $id,
                'Department ' . $existing['department_name'] . ($active ? ' activated' : ' deactivated'),
                $this->departmentPayload($existing),
                array_merge($this->departmentPayload($existing), ['is_active' => $active ? 1 : 0]),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Department status change failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'errors' => ['_form' => 'The department status could not be changed.']];
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function setDesignationActive(int $id, bool $active, int $actorId): array
    {
        $model    = model(DesignationModel::class);
        $existing = $model->find($id);

        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Designation not found.']];
        }

        if ($active === false) {
            $assigned = $model->activeEmployeeCount($id);

            if ($assigned > 0) {
                return [
                    'ok'     => false,
                    'errors' => ['_form' => sprintf(
                        'Reassign the %d active employee(s) with this designation before deactivating it.',
                        $assigned,
                    )],
                ];
            }
        }

        try {
            $model->update($id, ['is_active' => $active ? 1 : 0]);

            service('audit')->log(
                $active ? 'designation.activated' : 'designation.deactivated',
                'designation',
                $id,
                'Designation ' . $existing['designation_name'] . ($active ? ' activated' : ' deactivated'),
                $this->designationPayload($existing),
                array_merge($this->designationPayload($existing), ['is_active' => $active ? 1 : 0]),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Designation status change failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'errors' => ['_form' => 'The designation status could not be changed.']];
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array<string, string>
     */
    private function validateDepartment(DepartmentModel $model, string $name, string $code, ?int $id): array
    {
        $validation = service('validation', null, false);
        $validation->setRules(
            [
                'department_name' => 'required|max_length[120]',
                'department_code' => 'permit_empty|max_length[30]',
            ],
            [
                'department_name' => [
                    'required'   => 'A department name is required.',
                    'max_length' => 'The department name must be 120 characters or fewer.',
                ],
                'department_code' => [
                    'max_length' => 'The department code must be 30 characters or fewer.',
                ],
            ],
        );

        $errors = $validation->run(['department_name' => $name, 'department_code' => $code])
            ? []
            : $validation->getErrors();

        if ($code !== '' && preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors['department_code'] = 'Use letters, numbers, hyphens or underscores only.';
        }

        if ($name !== '' && $model->nameExists($name, $id)) {
            $errors['department_name'] = 'This department name already exists.';
        }

        if ($code !== '' && $model->codeExists($code, $id)) {
            $errors['department_code'] = 'This department code is already in use.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function departmentPayload(array $row): array
    {
        return [
            'department_code' => $row['department_code'] ?? null,
            'department_name' => $row['department_name'] ?? null,
            'is_active'       => $row['is_active'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function designationPayload(array $row): array
    {
        return [
            'designation_name' => $row['designation_name'] ?? null,
            'is_active'        => $row['is_active'] ?? null,
        ];
    }
}
