<?php

declare(strict_types=1);

namespace App\Controllers\Attendance;

use App\Controllers\BaseController;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Attendance\AttendanceCsvService;
use App\Services\Attendance\AttendanceService;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Daily and monthly attendance, CSV import preview/commit and export.
 */
class AttendanceController extends BaseController
{
    private const IMPORT_SESSION_KEY = 'attendance_import_preview';

    public function index(): string
    {
        $view = $this->request->getGet('view') === 'month' ? 'month' : 'day';

        $filters = [
            'q'             => mb_substr(trim((string) $this->request->getGet('q')), 0, 100),
            'department_id' => $this->positiveInt($this->request->getGet('department_id')),
            'employee_id'   => $this->positiveInt($this->request->getGet('employee_id')),
            'missing'       => $view === 'month' && $this->request->getGet('missing') === '1',
        ];

        $service   = new AttendanceService();
        $month     = AttendanceService::normalizeMonth($this->request->getGet('month'));
        $date      = AttendanceService::normalizeDate($this->request->getGet('date'));
        $dayData   = null;
        $monthData = null;

        if ($view === 'month') {
            $monthData = $service->monthView($month, $filters);
        } else {
            $dayData = $service->dayView($date, $filters);
            $month   = substr($date, 0, 7);
        }

        $selectedEmployee = null;

        if ($filters['employee_id'] !== null) {
            $selectedEmployee = model(EmployeeModel::class)->find($filters['employee_id']);
        }

        return view('attendance/index', [
            'title'            => 'Attendance',
            'view'             => $view,
            'filters'          => $filters,
            'month'            => $month,
            'date'             => $date,
            'dayData'          => $dayData,
            'monthData'        => $monthData,
            'selectedEmployee' => $selectedEmployee,
            'departments'      => model(DepartmentModel::class)->orderBy('department_name', 'ASC')->findAll(),
        ]);
    }

    public function save(): RedirectResponse
    {
        $date = trim((string) $this->request->getPost('attendance_date'));
        $entries = $this->request->getPost('entries');
        $entries = is_array($entries) ? $entries : [];

        $result = (new AttendanceService())->saveDay($date, $entries, (int) auth_id());

        $redirect = $this->attendanceUrl('day', [
            'date'          => AttendanceService::isValidDate($date) ? $date : date('Y-m-d'),
            'department_id' => $this->positiveInt($this->request->getPost('department_id')),
            'employee_id'   => $this->positiveInt($this->request->getPost('employee_id')),
            'q'             => mb_substr(trim((string) $this->request->getPost('q')), 0, 100),
        ]);

        if (! $result['ok']) {
            return redirect()->to($redirect)
                ->withInput()
                ->with('errors', $result['errors'])
                ->with('error', 'Attendance was not saved.');
        }

        $message = $result['created'] + $result['updated'] === 0
            ? 'No attendance changes were needed.'
            : sprintf(
                'Attendance saved for %s: %d created, %d updated.',
                app_date($date),
                $result['created'],
                $result['updated'],
            );

        return redirect()->to($redirect)->with('success', $message);
    }

    public function import(): string
    {
        $preview = session(self::IMPORT_SESSION_KEY);

        return view('attendance/import', [
            'title'   => 'Import attendance',
            'preview' => is_array($preview) ? $preview : null,
        ]);
    }

    public function previewImport(): RedirectResponse
    {
        // A new upload always replaces any previous preview.
        session()->remove(self::IMPORT_SESSION_KEY);

        $file = $this->request->getFile('csv_file');

        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->backToImport('Choose a CSV file to upload.');
        }

        if (! $file->isValid()) {
            return $this->backToImport('The upload failed: ' . $file->getErrorString());
        }

        if ($file->getSize() > AttendanceCsvService::MAX_FILE_BYTES) {
            return $this->backToImport('The CSV file exceeds the 2 MB upload limit.');
        }

        $extension = strtolower($file->getClientExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));

        if ($extension !== 'csv') {
            return $this->backToImport('Upload a file with the .csv extension.');
        }

        $mime = $file->getClientMimeType();

        if ($mime !== '' && ! in_array($mime, AttendanceCsvService::allowedMimeTypes(), true)) {
            return $this->backToImport('The uploaded file type is not accepted. Upload a plain CSV file.');
        }

        $result = (new AttendanceCsvService())->previewFromPath(
            $file->getTempName(),
            $file->getClientName(),
        );

        if (! $result['ok'] || $result['preview'] === null) {
            return $this->backToImport($result['errors']);
        }

        $preview          = $result['preview'];
        $preview['token'] = bin2hex(random_bytes(16));
        session()->set(self::IMPORT_SESSION_KEY, $preview);

        return redirect()->to(site_url('attendance/import'))
            ->with('success', 'CSV parsed successfully. Review the row-level preview before committing.');
    }

    public function commitImport(): RedirectResponse
    {
        $preview = session(self::IMPORT_SESSION_KEY);

        if (! is_array($preview)) {
            return $this->backToImport('There is no attendance preview. Upload a CSV file first.');
        }

        $token = (string) $this->request->getPost('token');

        if ($token === '' || ! hash_equals((string) ($preview['token'] ?? ''), $token)) {
            session()->remove(self::IMPORT_SESSION_KEY);

            return $this->backToImport('The import preview expired or was invalid. Upload the CSV file again.');
        }

        $result = (new AttendanceCsvService())->commit($preview, (int) auth_id());

        if (! $result['ok']) {
            return redirect()->to(site_url('attendance/import'))
                ->with('errors', $result['errors'])
                ->with('error', 'Attendance was not imported.');
        }

        session()->remove(self::IMPORT_SESSION_KEY);

        return redirect()
            ->to($this->attendanceUrl('month', ['month' => $result['month']]))
            ->with('success', sprintf(
                'Attendance imported: %d created, %d updated.',
                $result['created'],
                $result['updated'],
            ));
    }

    public function export(): ResponseInterface|RedirectResponse
    {
        $month          = AttendanceService::normalizeMonth($this->request->getGet('month'));
        $departmentId   = $this->positiveInt($this->request->getGet('department_id'));
        $employeeId     = $this->positiveInt($this->request->getGet('employee_id'));
        $q              = mb_substr(trim((string) $this->request->getGet('q')), 0, 100);

        $result = (new AttendanceCsvService())->export($month, $departmentId, $employeeId, $q, (int) auth_id());

        if (! $result['ok']) {
            return redirect()
                ->to($this->attendanceUrl('month', ['month' => $month]))
                ->with('errors', $result['errors'])
                ->with('error', 'Attendance export failed.');
        }

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $result['filename'] . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setHeader('Pragma', 'no-cache')
            ->setBody($result['content']);
    }

    private function attendanceUrl(string $view, array $params = []): string
    {
        $query = ['view' => $view];

        foreach ($params as $key => $value) {
            if ($value !== null && $value !== '') {
                $query[$key] = $value;
            }
        }

        return site_url('attendance') . '?' . http_build_query($query);
    }

    /**
     * @param string|list<string> $errors
     */
    private function backToImport(string|array $errors): RedirectResponse
    {
        return redirect()->to(site_url('attendance/import'))
            ->withInput()
            ->with('errors', is_array($errors) ? $errors : [$errors])
            ->with('error', 'The CSV file was not accepted.');
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }
}
