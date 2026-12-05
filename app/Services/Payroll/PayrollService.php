<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\AttendanceRecordModel;
use App\Models\EmployeeModel;
use App\Models\PayrollItemLineModel;
use App\Models\PayrollItemModel;
use App\Models\PayrollPeriodModel;
use App\Models\PayrollRunModel;
use App\Models\SalaryStructureItemModel;
use App\Models\SalaryStructureModel;
use App\Services\Audit\AuditLogService;
use App\Services\Leave\LeaveService;
use App\Services\Salary\SalaryCalculator;
use App\Services\Tax\TaxService;
use Throwable;

/**
 * Payroll period and run lifecycle.
 *
 * Calculation snapshots employee identity, salary structure values, days and
 * money into payroll_items and payroll_item_lines. Once a run is finalized the
 * snapshot is locked: recalculation is refused and the period is closed.
 */
final class PayrollService
{
    private const MAX_PERIOD_CODE = 20;
    private const MAX_NOTES       = 500;

    private PayrollPeriodModel $periods;
    private PayrollRunModel $runs;
    private PayrollItemModel $items;
    private PayrollItemLineModel $lines;
    private EmployeeModel $employees;
    private SalaryStructureModel $structures;
    private SalaryStructureItemModel $structureItems;
    private AttendanceRecordModel $attendance;
    private LeaveService $leave;
    private PayrollCalculator $calculator;
    private SalaryCalculator $money;
    private TaxService $tax;
    private AuditLogService $audit;

    public function __construct(
        ?PayrollPeriodModel $periods = null,
        ?PayrollRunModel $runs = null,
        ?PayrollItemModel $items = null,
        ?PayrollItemLineModel $lines = null,
        ?EmployeeModel $employees = null,
        ?SalaryStructureModel $structures = null,
        ?SalaryStructureItemModel $structureItems = null,
        ?AttendanceRecordModel $attendance = null,
        ?LeaveService $leave = null,
        ?PayrollCalculator $calculator = null,
        ?TaxService $tax = null,
    ) {
        $this->periods        = $periods ?? model(PayrollPeriodModel::class);
        $this->runs           = $runs ?? model(PayrollRunModel::class);
        $this->items          = $items ?? model(PayrollItemModel::class);
        $this->lines          = $lines ?? model(PayrollItemLineModel::class);
        $this->employees      = $employees ?? model(EmployeeModel::class);
        $this->structures     = $structures ?? model(SalaryStructureModel::class);
        $this->structureItems = $structureItems ?? model(SalaryStructureItemModel::class);
        $this->attendance     = $attendance ?? model(AttendanceRecordModel::class);
        $this->leave          = $leave ?? new LeaveService();
        $this->calculator     = $calculator ?? new PayrollCalculator();
        $this->tax            = $tax ?? new TaxService();
        $this->money          = new SalaryCalculator();
        $this->audit          = new AuditLogService();
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function createPeriod(array $input, int $actorId): array
    {
        $errors = [];
        $start  = trim((string) ($input['period_start'] ?? ''));
        $end    = trim((string) ($input['period_end'] ?? ''));
        $cutoff = trim((string) ($input['attendance_cutoff_date'] ?? ''));
        $code   = trim((string) ($input['period_code'] ?? ''));

        if (! LeaveService::isValidDate($start)) {
            $errors['period_start'] = 'Enter a valid period start date (YYYY-MM-DD).';
        }

        if (! LeaveService::isValidDate($end)) {
            $errors['period_end'] = 'Enter a valid period end date (YYYY-MM-DD).';
        }

        if ($cutoff === '') {
            $cutoff = $end;
        } elseif (! LeaveService::isValidDate($cutoff)) {
            $errors['attendance_cutoff_date'] = 'Enter a valid attendance cutoff date (YYYY-MM-DD).';
        }

        if ($errors === [] && $end < $start) {
            $errors['period_end'] = 'The period end date cannot be before the start date.';
        }

        if ($errors === [] && ($cutoff < $start || $cutoff > $end)) {
            $errors['attendance_cutoff_date'] = 'The attendance cutoff must fall inside the payroll period.';
        }

        if ($code === '' && LeaveService::isValidDate($start)) {
            $code = substr($start, 0, 7);
        }

        if ($code === '' || mb_strlen($code) > self::MAX_PERIOD_CODE) {
            $errors['period_code'] = sprintf('Enter a period code of %d characters or fewer.', self::MAX_PERIOD_CODE);
        } elseif ($this->periods->codeExists($code)) {
            $errors['period_code'] = 'A payroll period with this code already exists.';
        }

        if ($errors === [] && $this->periods->overlaps($start, $end)) {
            $errors['_form'] = 'This period overlaps an existing payroll period.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'id' => null, 'errors' => $errors];
        }

        try {
            $id = (int) $this->periods->insert([
                'period_code'            => $code,
                'period_start'           => $start,
                'period_end'             => $end,
                'attendance_cutoff_date' => $cutoff,
                'status'                 => PayrollPeriodModel::STATUS_OPEN,
                'created_by'             => $actorId,
            ], true);

            if ($id <= 0) {
                throw new \RuntimeException('Period insert did not return an id.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Payroll period create failed: {message}', ['message' => $e->getMessage()]);

            return ['ok' => false, 'id' => null, 'errors' => ['_form' => 'The payroll period could not be created. Please try again.']];
        }

        $this->audit->log(
            'payroll_period.created',
            'payroll_period',
            $id,
            sprintf('Payroll period %s created for %s to %s.', $code, $start, $end),
            null,
            ['period_code' => $code, 'period_start' => $start, 'period_end' => $end, 'attendance_cutoff_date' => $cutoff],
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * @return array{ok: bool, id: int|null, errors: array<string, string>}
     */
    public function createRun(int $periodId, string $notes, int $actorId): array
    {
        $period = $this->periods->find($periodId);

        if ($period === null) {
            return $this->failure('Payroll period not found.');
        }

        if ((string) $period['status'] !== PayrollPeriodModel::STATUS_OPEN) {
            return $this->failure('This payroll period is closed. Reopen it by reversing the finalized run first.');
        }

        $existing = $this->runs->existingForPeriod($periodId);

        if ($existing !== null) {
            return $this->failure(sprintf(
                'Payroll run #%d already exists for this period in %s state. Open it instead of creating a duplicate.',
                (int) $existing['run_number'],
                (string) $existing['status'],
            ));
        }

        $notes = trim($notes);

        if (mb_strlen($notes) > self::MAX_NOTES) {
            return ['ok' => false, 'id' => null, 'errors' => ['notes' => 'Notes must be 500 characters or fewer.']];
        }

        $maxRunNumber = $this->runs
            ->selectMax('run_number', 'max_run_number')
            ->where('payroll_period_id', $periodId)
            ->first();
        $runNumber = max(1, (int) ($maxRunNumber['max_run_number'] ?? 0) + 1);

        try {
            $id = (int) $this->runs->insert([
                'payroll_period_id' => $periodId,
                'run_number'        => $runNumber,
                'run_type'          => PayrollRunModel::TYPE_REGULAR,
                'status'            => PayrollRunModel::STATUS_DRAFT,
                'notes'             => $notes === '' ? null : $notes,
                'created_by'        => $actorId,
            ], true);

            if ($id <= 0) {
                throw new \RuntimeException('Run insert did not return an id.');
            }
        } catch (Throwable $e) {
            log_message('error', 'Payroll run create failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The payroll run could not be created. Please try again.');
        }

        $this->audit->log(
            'payroll_run.created',
            'payroll_run',
            $id,
            sprintf('Payroll run #%d created for period %s.', $runNumber, (string) $period['period_code']),
            null,
            ['payroll_period_id' => $periodId, 'run_number' => $runNumber],
            null,
            $actorId,
        );

        return ['ok' => true, 'id' => $id, 'errors' => []];
    }

    /**
     * Recalculate a draft, calculated or reviewed run.
     *
     * @return array{ok: bool, errors: array<string, string>, employees: int, warnings: int}
     */
    public function calculateRun(int $runId, int $actorId): array
    {
        $run = $this->runs->findWithPeriod($runId);

        if ($run === null) {
            return $this->calculationFailure('Payroll run not found.');
        }

        if (in_array((string) $run['status'], PayrollRunModel::LOCKED_STATUSES, true)) {
            return $this->calculationFailure('Finalized payroll is locked and cannot be recalculated.');
        }

        if ((string) $run['period_status'] !== PayrollPeriodModel::STATUS_OPEN) {
            return $this->calculationFailure('The payroll period is closed.');
        }

        $start  = (string) $run['period_start'];
        $end    = (string) $run['period_end'];
        $cutoff = (string) $run['attendance_cutoff_date'];
        $policy = (string) (company_setting('payroll_day_policy') ?? 'calendar_days');

        $taxResolution = $this->tax->resolveForPeriod($start, $end);
        $taxRuleSet    = $taxResolution['rule_set'];

        $employees = $this->employees->eligibleForPeriod($start, $end);
        $employeeIds = array_map(static fn (array $row): int => (int) $row['id'], $employees);

        $structures = $this->structures->effectiveForPeriod($start, $end, $employeeIds);
        $structureByEmployee = [];

        foreach ($structures as $structure) {
            $employeeId = (int) $structure['employee_id'];

            // effectiveForPeriod orders by effective_from DESC, so the first
            // row is the structure in force latest in the period.
            if (! isset($structureByEmployee[$employeeId])) {
                $structureByEmployee[$employeeId] = $structure;
            }
        }

        $structureItems = $this->structureItems->forStructures(array_values(array_map(
            static fn (array $structure): int => (int) $structure['id'],
            $structureByEmployee,
        )));

        $attendanceByEmployee = [];

        foreach ($this->attendance->forRange($start, $end, $employeeIds) as $row) {
            $attendanceByEmployee[(int) $row['employee_id']][(string) $row['attendance_date']] = $row;
        }

        $leaveByEmployee = $this->leave->approvedDailyMapForPeriod($start, $end, $employeeIds);

        $prepared    = [];
        $warnings    = [];
        $itemWarnings = 0;

        foreach ($taxResolution['warnings'] as $taxWarning) {
            $warnings[] = $taxWarning;
        }

        if ($employees === []) {
            $warnings[] = [
                'code'    => 'no_eligible_employees',
                'message' => 'No employees are eligible for this payroll period.',
            ];
        }

        foreach ($employees as $employee) {
            $employeeId = (int) $employee['id'];
            $label      = trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? ''));
            $structure  = $structureByEmployee[$employeeId] ?? null;

            if ($structure === null) {
                $warnings[] = [
                    'code'          => 'missing_salary_structure',
                    'message'       => sprintf(
                        '%s (%s) has no effective salary structure for this period and was excluded.',
                        $label,
                        (string) $employee['employee_code'],
                    ),
                    'employee_id'   => $employeeId,
                    'employee_code' => (string) $employee['employee_code'],
                    'employee_name' => $label,
                ];

                continue;
            }

            try {
                $result = $this->calculator->calculate(
                    $start,
                    $end,
                    $cutoff,
                    (string) $employee['joining_date'],
                    $employee['exit_date'] === null ? null : (string) $employee['exit_date'],
                    (string) $structure['basic_salary'],
                    $structureItems[(int) $structure['id']] ?? [],
                    $attendanceByEmployee[$employeeId] ?? [],
                    $leaveByEmployee[$employeeId] ?? [],
                    $policy,
                    $taxRuleSet,
                );
            } catch (Throwable $e) {
                log_message('error', 'Payroll calculation failed for employee {employee}: {message}', [
                    'employee' => $employeeId,
                    'message'  => $e->getMessage(),
                ]);

                $warnings[] = [
                    'code'          => 'calculation_error',
                    'message'       => sprintf(
                        '%s (%s) could not be calculated: %s',
                        $label,
                        (string) $employee['employee_code'],
                        $e->getMessage(),
                    ),
                    'employee_id'   => $employeeId,
                    'employee_code' => (string) $employee['employee_code'],
                    'employee_name' => $label,
                ];

                continue;
            }

            foreach ($result['warnings'] as $warning) {
                $itemWarnings++;
                $warnings[] = $warning + [
                    'employee_id'   => $employeeId,
                    'employee_code' => (string) $employee['employee_code'],
                    'employee_name' => $label,
                ];
            }

            $prepared[] = [
                'employee'   => $employee,
                'structure'  => $structure,
                'result'     => $result,
            ];
        }

        if ($prepared === []) {
            $warnings[] = [
                'code'    => 'no_payroll_items',
                'message' => 'No payroll items were produced. Add salary structures and attendance data, then recalculate.',
            ];
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $this->items->deleteForRun($runId);

            foreach ($prepared as $row) {
                $employee = $row['employee'];
                $result   = $row['result'];
                $itemId   = (int) $this->items->insert([
                    'payroll_run_id'          => $runId,
                    'employee_id'             => (int) $employee['id'],
                    'salary_structure_id'     => (int) $row['structure']['id'],
                    'attendance_days'         => number_format((float) $result['attendance_days'], 2, '.', ''),
                    'paid_days'               => number_format((float) $result['paid_days'], 2, '.', ''),
                    'unpaid_days'             => number_format((float) $result['unpaid_days'], 2, '.', ''),
                    'basic_salary_snapshot'   => $result['basic_salary_snapshot'],
                    'gross_earnings'          => $result['gross_earnings'],
                    'total_deductions'        => $result['total_deductions'],
                    'income_tax'              => $result['income_tax'],
                    'net_salary'              => $result['net_salary'],
                    'employee_code_snapshot'  => (string) $employee['employee_code'],
                    'employee_name_snapshot'  => trim((string) $employee['first_name'] . ' ' . (string) ($employee['last_name'] ?? '')),
                    'department_snapshot'     => $employee['department_name'] === null ? null : (string) $employee['department_name'],
                    'designation_snapshot'    => $employee['designation_name'] === null ? null : (string) $employee['designation_name'],
                    'tax_snapshot_json'       => $this->encodeTaxSnapshot($taxRuleSet, $result['tax_result']),
                    'tax_override_reason'     => null,
                    'tax_override_amount'     => null,
                    'tax_override_by'         => null,
                    'tax_override_at'         => null,
                    'warnings_json'           => json_encode($result['warnings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'payment_status'          => 'unpaid',
                ], true);

                if ($itemId <= 0) {
                    throw new \RuntimeException('Payroll item insert did not return an id.');
                }

                foreach ($result['lines'] as $line) {
                    $this->lines->insert([
                        'payroll_item_id'         => $itemId,
                        'line_type'               => (string) $line['line_type'],
                        'component_code_snapshot' => (string) $line['component_code_snapshot'],
                        'component_name_snapshot' => (string) $line['component_name_snapshot'],
                        'amount'                  => $this->money->formatMinor((int) $line['amount_minor']),
                        'taxable_snapshot'        => (int) ($line['taxable_snapshot'] ?? 0),
                        'calculation_details'     => json_encode($line['calculation_details'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'display_order'           => (int) ($line['display_order'] ?? 0),
                    ]);
                }
            }

            $this->runs->update($runId, [
                'status'          => PayrollRunModel::STATUS_CALCULATED,
                'tax_rule_set_id' => $taxRuleSet === null ? null : (int) $taxRuleSet['id'],
                'calculated_at'   => date('Y-m-d H:i:s'),
                'reviewed_by'     => null,
                'reviewed_at'     => null,
                'warnings_json'   => json_encode($warnings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            if (! $db->transStatus()) {
                throw new \RuntimeException('Payroll calculation transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Payroll calculation transaction failed: {message}', ['message' => $e->getMessage()]);

            return $this->calculationFailure('The payroll run could not be calculated. No changes were saved.');
        }

        $this->audit->log(
            'payroll_run.calculated',
            'payroll_run',
            $runId,
            sprintf(
                'Payroll run #%d calculated for %s: %d employee(s), %d warning(s).',
                (int) $run['run_number'],
                (string) $run['period_code'],
                count($prepared),
                count($warnings),
            ),
            null,
            [
                'employees'       => count($prepared),
                'warnings'        => count($warnings),
                'tax_rule_set_id' => $taxRuleSet === null ? null : (int) $taxRuleSet['id'],
            ],
            null,
            $actorId,
        );

        return [
            'ok'        => true,
            'errors'    => [],
            'employees' => count($prepared),
            'warnings'  => count($warnings),
        ];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function markReviewed(int $runId, int $actorId): array
    {
        $run = $this->runs->find($runId);

        if ($run === null) {
            return $this->failure('Payroll run not found.');
        }

        if ((string) $run['status'] !== PayrollRunModel::STATUS_CALCULATED) {
            return $this->failure('Only a calculated payroll run can be marked reviewed.');
        }

        if ($this->items->where('payroll_run_id', $runId)->countAllResults() === 0) {
            return $this->failure('This run has no payroll items. Calculate it successfully before review.');
        }

        try {
            $this->runs->update($runId, [
                'status'      => PayrollRunModel::STATUS_REVIEWED,
                'reviewed_by' => $actorId,
                'reviewed_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Payroll review failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The payroll run could not be marked reviewed.');
        }

        $this->audit->log(
            'payroll_run.reviewed',
            'payroll_run',
            $runId,
            sprintf('Payroll run #%d marked reviewed.', (int) $run['run_number']),
            ['status' => $run['status']],
            ['status' => PayrollRunModel::STATUS_REVIEWED],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function finalizeRun(int $runId, bool $confirmed, int $actorId): array
    {
        if (! $confirmed) {
            return $this->failure('Confirm the payroll totals before finalizing this run.');
        }

        $run = $this->runs->findWithPeriod($runId);

        if ($run === null) {
            return $this->failure('Payroll run not found.');
        }

        if ((string) $run['status'] !== PayrollRunModel::STATUS_REVIEWED) {
            return $this->failure('Mark the payroll run reviewed before finalizing it.');
        }

        if ($this->items->where('payroll_run_id', $runId)->countAllResults() === 0) {
            return $this->failure('This run has no payroll items and cannot be finalized.');
        }

        $otherFinalized = $this->runs
            ->where('payroll_period_id', (int) $run['payroll_period_id'])
            ->where('id !=', $runId)
            ->whereIn('status', [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED])
            ->countAllResults();

        if ($otherFinalized > 0) {
            return $this->failure('Another finalized payroll run already exists for this period.');
        }

        $totals = $this->runs->totals($runId);
        $db     = db_connect();
        $db->transBegin();

        try {
            $this->runs->update($runId, [
                'status'       => PayrollRunModel::STATUS_FINALIZED,
                'finalized_by' => $actorId,
                'finalized_at' => date('Y-m-d H:i:s'),
            ]);

            $this->periods->update((int) $run['payroll_period_id'], [
                'status' => PayrollPeriodModel::STATUS_CLOSED,
            ]);

            if (! $db->transStatus()) {
                throw new \RuntimeException('Payroll finalization transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Payroll finalization failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The payroll run could not be finalized. No changes were saved.');
        }

        $this->audit->log(
            'payroll_run.finalized',
            'payroll_run',
            $runId,
            sprintf(
                'Payroll run #%d finalized for %s: %d employee(s), net %s.',
                (int) $run['run_number'],
                (string) $run['period_code'],
                $totals['employee_count'],
                $totals['net_total'],
            ),
            ['status' => $run['status'], 'period_status' => $run['period_status']],
            ['status' => PayrollRunModel::STATUS_FINALIZED, 'period_status' => PayrollPeriodModel::STATUS_CLOSED],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function publishRun(int $runId, int $actorId): array
    {
        $run = $this->runs->find($runId);

        if ($run === null) {
            return $this->failure('Payroll run not found.');
        }

        if ((string) $run['status'] !== PayrollRunModel::STATUS_FINALIZED) {
            return $this->failure('Only a finalized payroll run can be published.');
        }

        try {
            $this->runs->update($runId, [
                'status'       => PayrollRunModel::STATUS_PUBLISHED,
                'published_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'Payroll publish failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The payroll run could not be published.');
        }

        $this->audit->log(
            'payroll_run.published',
            'payroll_run',
            $runId,
            sprintf('Payroll run #%d published.', (int) $run['run_number']),
            ['status' => $run['status']],
            ['status' => PayrollRunModel::STATUS_PUBLISHED],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function reverseRun(int $runId, string $reason, int $actorId): array
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            return ['ok' => false, 'errors' => ['reversal_reason' => 'Enter a reversal reason between 5 and 500 characters.']];
        }

        $run = $this->runs->findWithPeriod($runId);

        if ($run === null) {
            return $this->failure('Payroll run not found.');
        }

        if (! in_array((string) $run['status'], [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED], true)) {
            return $this->failure('Only a finalized or published payroll run can be reversed.');
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $this->runs->update($runId, [
                'status'          => PayrollRunModel::STATUS_REVERSED,
                'reversed_by'     => $actorId,
                'reversed_at'     => date('Y-m-d H:i:s'),
                'reversal_reason' => $reason,
            ]);

            $this->periods->update((int) $run['payroll_period_id'], [
                'status' => PayrollPeriodModel::STATUS_OPEN,
            ]);

            if (! $db->transStatus()) {
                throw new \RuntimeException('Payroll reversal transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Payroll reversal failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The payroll run could not be reversed. No changes were saved.');
        }

        $this->audit->log(
            'payroll_run.reversed',
            'payroll_run',
            $runId,
            sprintf('Payroll run #%d reversed: %s', (int) $run['run_number'], $reason),
            ['status' => $run['status']],
            ['status' => PayrollRunModel::STATUS_REVERSED, 'reversal_reason' => $reason],
            $reason,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Apply a reviewed tax override to one calculated payroll item.
     *
     * Overrides are permission-gated at the route and audited with a mandatory
     * reason. If the run was already reviewed, the review is invalidated so the
     * changed totals must be reviewed again before finalization.
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function overrideItemTax(int $runId, int $itemId, string $amountInput, string $reason, int $actorId): array
    {
        $taxMinor = $this->money->toMinor(trim($amountInput));
        $reason   = trim($reason);
        $errors   = [];

        if ($taxMinor === null) {
            $errors['tax_amount'] = 'Enter a valid tax amount of 0.00 or more.';
        }

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            $errors['override_reason'] = 'Enter a reason between 5 and 255 characters.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $run = $this->runs->find($runId);

        if ($run === null) {
            return $this->failure('Payroll run not found.');
        }

        if (in_array((string) $run['status'], PayrollRunModel::LOCKED_STATUSES, true)) {
            return $this->failure('Finalized payroll is locked. Reverse the run before changing tax.');
        }

        if (! in_array((string) $run['status'], [PayrollRunModel::STATUS_CALCULATED, PayrollRunModel::STATUS_REVIEWED], true)) {
            return $this->failure('Calculate the payroll run before overriding tax.');
        }

        $item = $this->items->where('id', $itemId)
            ->where('payroll_run_id', $runId)
            ->first();

        if ($item === null) {
            return $this->failure('Payroll item not found for this run.');
        }

        $grossMinor      = $this->money->toMinor($item['gross_earnings']);
        $deductionsMinor = $this->money->toMinor($item['total_deductions']);

        if ($grossMinor === null || $deductionsMinor === null) {
            return $this->failure('The payroll item amounts are invalid and cannot be overridden.');
        }

        if ($taxMinor > $grossMinor - $deductionsMinor) {
            return ['ok' => false, 'errors' => [
                'tax_amount' => 'Tax cannot exceed earnings after deductions; this would make net salary negative.',
            ]];
        }

        $netMinor = $grossMinor - $deductionsMinor - $taxMinor;
        $before   = [
            'income_tax' => (string) $item['income_tax'],
            'net_salary' => (string) $item['net_salary'],
            'status'     => (string) $run['status'],
        ];

        $db = db_connect();
        $db->transBegin();

        try {
            $this->items->update($itemId, [
                'income_tax'          => $this->money->formatMinor($taxMinor),
                'net_salary'          => $this->money->formatMinor($netMinor),
                'tax_override_reason' => $reason,
                'tax_override_amount' => $this->money->formatMinor($taxMinor),
                'tax_override_by'     => $actorId,
                'tax_override_at'     => date('Y-m-d H:i:s'),
            ]);

            if ((string) $run['status'] === PayrollRunModel::STATUS_REVIEWED) {
                $this->runs->update($runId, [
                    'status'      => PayrollRunModel::STATUS_CALCULATED,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);
            }

            if (! $db->transStatus()) {
                throw new \RuntimeException('Tax override transaction failed.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Payroll tax override failed: {message}', ['message' => $e->getMessage()]);

            return $this->failure('The tax override could not be saved. No changes were saved.');
        }

        $this->audit->log(
            'payroll_item.tax_overridden',
            'payroll_item',
            $itemId,
            sprintf(
                'Income tax for %s (%s) overridden to %s.',
                (string) $item['employee_name_snapshot'],
                (string) $item['employee_code_snapshot'],
                $this->money->formatMinor($taxMinor),
            ),
            $before,
            [
                'income_tax'       => $this->money->formatMinor($taxMinor),
                'net_salary'       => $this->money->formatMinor($netMinor),
                'tax_override'     => $this->money->formatMinor($taxMinor),
                'run_status'       => (string) $run['status'] === PayrollRunModel::STATUS_REVIEWED
                    ? PayrollRunModel::STATUS_CALCULATED
                    : (string) $run['status'],
            ],
            $reason,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Record manual payment status for a finalized/published payroll item.
     *
     * Payment status is operational metadata; salary snapshots are unchanged.
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function updatePaymentStatus(
        int $runId,
        int $itemId,
        string $status,
        ?string $paymentDate,
        int $actorId,
    ): array {
        $run = $this->runs->find($runId);

        if ($run === null) {
            return $this->failure('Payroll run not found.');
        }

        if (! in_array((string) $run['status'], [PayrollRunModel::STATUS_FINALIZED, PayrollRunModel::STATUS_PUBLISHED], true)) {
            return $this->failure('Payment status can only be updated after the payroll run is finalized.');
        }

        $item = $this->items->where('id', $itemId)
            ->where('payroll_run_id', $runId)
            ->first();

        if ($item === null) {
            return $this->failure('Payroll item not found for this run.');
        }

        $status      = strtolower(trim($status));
        $paymentDate = $paymentDate === null ? null : trim($paymentDate);
        $errors      = [];

        if (! in_array($status, PayrollItemModel::PAYMENT_STATUSES, true)) {
            $errors['payment_status'] = 'Choose a valid payment status.';
        }

        if ($status === PayrollItemModel::PAYMENT_PAID) {
            if ($paymentDate === null || $paymentDate === '') {
                $errors['payment_date'] = 'Enter the payment date when marking an item paid.';
            } elseif (! LeaveService::isValidDate($paymentDate)) {
                $errors['payment_date'] = 'Enter a valid payment date (YYYY-MM-DD).';
            }
        } else {
            $paymentDate = null;
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $before = [
            'payment_status' => (string) $item['payment_status'],
            'payment_date'   => $item['payment_date'],
        ];

        $this->items->update($itemId, [
            'payment_status' => $status,
            'payment_date'   => $paymentDate,
        ]);

        $this->audit->log(
            'payroll_item.payment_updated',
            'payroll_item',
            $itemId,
            sprintf(
                'Payment status for %s (%s) set to %s.',
                (string) $item['employee_name_snapshot'],
                (string) $item['employee_code_snapshot'],
                PayrollItemModel::paymentLabel($status),
            ),
            $before,
            [
                'payment_status' => $status,
                'payment_date'   => $paymentDate,
            ],
            null,
            $actorId,
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRun(int $runId): ?array
    {
        return $this->runs->findWithPeriod($runId);
    }

    /**
     * @param array<string, mixed>|null $taxRuleSet
     * @param array<string, mixed>|null $taxResult
     */
    private function encodeTaxSnapshot(?array $taxRuleSet, ?array $taxResult): ?string
    {
        if ($taxRuleSet === null || $taxResult === null) {
            return null;
        }

        $snapshot = [
            'tax_rule_set_id' => (int) $taxRuleSet['id'],
            'version_label'   => (string) $taxRuleSet['version_label'],
            'tax_year'        => (string) $taxRuleSet['tax_year'],
            'effective_from'  => (string) $taxRuleSet['effective_from'],
            'effective_to'    => $taxRuleSet['effective_to'] === null ? null : (string) $taxRuleSet['effective_to'],
            'is_placeholder'  => (int) $taxRuleSet['is_placeholder'],
            'slabs'           => array_map(
                static fn (array $slab): array => [
                    'lower_limit'   => (string) $slab['lower_limit'],
                    'upper_limit'   => $slab['upper_limit'] === null ? null : (string) $slab['upper_limit'],
                    'rate_percent'  => (string) $slab['rate_percent'],
                    'display_order' => (int) $slab['display_order'],
                ],
                $taxRuleSet['slabs'] ?? [],
            ),
            'exemptions'      => array_map(
                static fn (array $rule): array => [
                    'rule_code'    => (string) $rule['rule_code'],
                    'description'  => (string) $rule['description'],
                    'rule_type'    => (string) $rule['rule_type'],
                    'amount'       => $rule['amount'] === null ? null : (string) $rule['amount'],
                    'percentage'   => $rule['percentage'] === null ? null : (string) $rule['percentage'],
                    'limit_amount' => $rule['limit_amount'] === null ? null : (string) $rule['limit_amount'],
                ],
                $taxRuleSet['exemptions'] ?? [],
            ),
            'calculation'     => $taxResult,
        ];

        $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? null : $encoded;
    }

    /**
     * @return array{ok: bool, id: null, errors: array<string, string>}
     */
    private function failure(string $message): array
    {
        return ['ok' => false, 'id' => null, 'errors' => ['_form' => $message]];
    }

    /**
     * @return array{ok: bool, errors: array<string, string>, employees: int, warnings: int}
     */
    private function calculationFailure(string $message): array
    {
        return ['ok' => false, 'errors' => ['_form' => $message], 'employees' => 0, 'warnings' => 0];
    }
}
