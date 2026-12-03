<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Models\DepartmentModel;
use App\Models\DesignationModel;
use App\Models\EmployeeModel;
use Throwable;

/**
 * Employee master data rules.
 *
 * Validation and persistence live here so controllers stay thin and every
 * entry point (web today, imports/API later) applies the same rules.
 */
final class EmployeeService
{
    private const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/';
    private const PHONE_PATTERN = '/^[0-9+()\-\s.]*$/';

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function create(array $input, int $actorId): array
    {
        $data   = $this->normalize($input);
        $errors = $this->validate($data);

        if ($errors !== []) {
            return ['ok' => false, 'id' => null, 'errors' => $errors];
        }

        try {
            $model = model(EmployeeModel::class);
            $id    = (int) $model->insert($data, true);

            service('audit')->log(
                'employee.created',
                'employee',
                $id,
                'Employee ' . $data['employee_code'] . ' created',
                null,
                $this->auditPayload($data),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Employee create failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => null,
                'errors' => ['_form' => 'The employee could not be saved. Please try again.'],
            ];
        }

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function update(int $id, array $input, int $actorId): array
    {
        $model    = model(EmployeeModel::class);
        $existing = $model->find($id);

        if ($existing === null) {
            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'Employee not found.']];
        }

        $data   = $this->normalize($input);
        $errors = $this->validate($data, $id, $existing);

        if ($errors !== []) {
            return ['ok' => false, 'id' => $id, 'errors' => $errors];
        }

        try {
            $model->update($id, $data);

            service('audit')->log(
                'employee.updated',
                'employee',
                $id,
                'Employee ' . $data['employee_code'] . ' updated',
                $this->auditPayload($existing),
                $this->auditPayload($data),
                null,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Employee update failed: {message}', ['message' => $e->getMessage()]);

            return [
                'ok'     => false,
                'id'     => $id,
                'errors' => ['_form' => 'The employee could not be updated. Please try again.'],
            ];
        }

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * Deactivate an active employee, preserving history.
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function deactivate(int $id, string $exitDate, ?string $reason, int $actorId): array
    {
        $model    = model(EmployeeModel::class);
        $existing = $model->find($id);

        if ($existing === null) {
            return ['ok' => false, 'errors' => ['_form' => 'Employee not found.']];
        }

        if ((string) $existing['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            return ['ok' => false, 'errors' => ['_form' => 'This employee is already inactive.']];
        }

        $exitDate = trim($exitDate);
        $reason   = trim((string) $reason);

        $errors = [];

        if ($exitDate === '' || ! $this->isValidDate($exitDate)) {
            $errors['exit_date'] = 'A valid exit date (YYYY-MM-DD) is required.';
        } elseif ($exitDate < (string) $existing['joining_date']) {
            $errors['exit_date'] = 'The exit date cannot be before the joining date.';
        }

        if (mb_strlen($reason) > 500) {
            $errors['reason'] = 'The reason must be 500 characters or fewer.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        try {
            $after = [
                'employment_status' => EmployeeModel::STATUS_INACTIVE,
                'exit_date'         => $exitDate,
            ];

            $model->update($id, $after);

            service('audit')->log(
                'employee.deactivated',
                'employee',
                $id,
                'Employee ' . $existing['employee_code'] . ' deactivated',
                $this->auditPayload($existing),
                array_merge($this->auditPayload($existing), $after),
                $reason === '' ? null : $reason,
                $actorId,
            );
        } catch (Throwable $e) {
            log_message('error', 'Employee deactivate failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'errors' => ['_form' => 'The employee could not be deactivated. Please try again.']];
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function normalize(array $input): array
    {
        $nullable = [
            'last_name',
            'email',
            'phone',
            'address',
            'exit_date',
        ];

        $data = [
            'employee_code'     => trim((string) ($input['employee_code'] ?? '')),
            'first_name'        => trim((string) ($input['first_name'] ?? '')),
            'department_id'     => $this->nullableInt($input['department_id'] ?? null),
            'designation_id'    => $this->nullableInt($input['designation_id'] ?? null),
            'joining_date'      => trim((string) ($input['joining_date'] ?? '')),
            'employment_status' => trim((string) ($input['employment_status'] ?? EmployeeModel::STATUS_ACTIVE)),
        ];

        foreach ($nullable as $field) {
            $value        = trim((string) ($input[$field] ?? ''));
            $data[$field] = $value === '' ? null : $value;
        }

        if ($data['email'] !== null) {
            $data['email'] = mb_strtolower($data['email']);
        }

        if ($data['employment_status'] === EmployeeModel::STATUS_ACTIVE) {
            $data['exit_date'] = null;
        }

        return $data;
    }

    /**
     * @param array<string, mixed>            $data
     * @param array<string, mixed>|null       $existing
     *
     * @return array<string, string>
     */
    private function validate(array $data, ?int $ignoreId = null, ?array $existing = null): array
    {
        $validation = service('validation', null, false);

        $rules = [
            'employee_code'     => 'required|max_length[30]',
            'first_name'        => 'required|max_length[80]',
            'last_name'         => 'permit_empty|max_length[80]',
            'email'             => 'permit_empty|valid_email|max_length[150]',
            'phone'             => 'permit_empty|max_length[40]',
            'address'           => 'permit_empty|max_length[2000]',
            'joining_date'      => 'required|valid_date[Y-m-d]',
            'employment_status' => 'required|in_list[active,inactive,resigned,terminated]',
            'exit_date'         => 'permit_empty|valid_date[Y-m-d]',
        ];

        $messages = [
            'employee_code' => [
                'required'   => 'An employee code is required.',
                'max_length' => 'The employee code must be 30 characters or fewer.',
            ],
            'first_name' => [
                'required'   => 'A first name is required.',
                'max_length' => 'The first name must be 80 characters or fewer.',
            ],
            'email' => [
                'valid_email' => 'Enter a valid email address.',
            ],
            'joining_date' => [
                'required'   => 'A joining date is required.',
                'valid_date' => 'Enter a valid joining date (YYYY-MM-DD).',
            ],
            'employment_status' => [
                'in_list' => 'Select a valid employment status.',
            ],
            'exit_date' => [
                'valid_date' => 'Enter a valid exit date (YYYY-MM-DD).',
            ],
        ];

        $validation->setRules($rules, $messages);

        if (! $validation->run($data)) {
            $errors = $validation->getErrors();
        } else {
            $errors = [];
        }

        if ($data['employee_code'] !== '' && preg_match(self::CODE_PATTERN, $data['employee_code']) !== 1) {
            $errors['employee_code'] = 'Use letters, numbers, dots, hyphens, underscores or slashes only.';
        }

        if ($data['phone'] !== null && preg_match(self::PHONE_PATTERN, $data['phone']) !== 1) {
            $errors['phone'] = 'Enter a valid phone number.';
        }

        $model = model(EmployeeModel::class);

        if ($data['employee_code'] !== '' && $model->codeExists($data['employee_code'], $ignoreId)) {
            $errors['employee_code'] = 'This employee code is already in use.';
        }

        if ($data['email'] !== null && $model->emailExists($data['email'], $ignoreId)) {
            $errors['email'] = 'This email address is already assigned to another employee.';
        }

        $departmentError = $this->referenceError(
            $data['department_id'],
            $existing['department_id'] ?? null,
            model(DepartmentModel::class),
            'department_id',
        );

        if ($departmentError !== null) {
            $errors['department_id'] = $departmentError;
        }

        $designationError = $this->referenceError(
            $data['designation_id'],
            $existing['designation_id'] ?? null,
            model(DesignationModel::class),
            'designation_id',
        );

        if ($designationError !== null) {
            $errors['designation_id'] = $designationError;
        }

        if ($data['employment_status'] !== EmployeeModel::STATUS_ACTIVE) {
            if ($data['exit_date'] === null) {
                $errors['exit_date'] = 'An exit date is required for employees who are not active.';
            } elseif ($data['joining_date'] !== '' && $this->isValidDate($data['joining_date'])
                && $data['exit_date'] < $data['joining_date']) {
                $errors['exit_date'] = 'The exit date cannot be before the joining date.';
            }
        }

        return $errors;
    }

    /**
     * @return string|null Validation error, or null when acceptable.
     */
    private function referenceError(
        ?int $value,
        mixed $currentValue,
        DepartmentModel|DesignationModel $model,
        string $field,
    ): ?string {
        if ($value === null) {
            return null;
        }

        $record = $model->find($value);

        if ($record === null) {
            return $field === 'department_id'
                ? 'Select a valid department.'
                : 'Select a valid designation.';
        }

        // An inactive reference already assigned to this employee may stay.
        if ((int) $record['is_active'] !== 1 && (int) ($currentValue ?? 0) !== $value) {
            return $field === 'department_id'
                ? 'Select an active department.'
                : 'Select an active designation.';
        }

        return null;
    }

    private function isValidDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        // Zero is not a valid primary key; keep it non-null so validation
        // rejects a malformed reference instead of silently clearing it.
        return $value === false || $value <= 0 ? 0 : (int) $value;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function auditPayload(array $data): array
    {
        $fields = [
            'employee_code',
            'first_name',
            'last_name',
            'email',
            'phone',
            'address',
            'department_id',
            'designation_id',
            'joining_date',
            'employment_status',
            'exit_date',
        ];

        $payload = [];

        foreach ($fields as $field) {
            $payload[$field] = $data[$field] ?? null;
        }

        return $payload;
    }
}
