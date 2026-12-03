<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * Authenticated landing page.
 */
class Dashboard extends BaseController
{
    public function index(): string
    {
        $db = db_connect();

        $activeEmployees = $db->table('employees')
            ->where('employment_status', 'active')
            ->countAllResults();

        $inactiveEmployees = $db->table('employees')
            ->where('employment_status !=', 'active')
            ->countAllResults();

        $pendingLeave = $db->table('leave_records')
            ->where('status', 'pending')
            ->countAllResults();

        $attendance = null;

        if (auth_can('attendance.view')) {
            $attendance = (new \App\Services\Attendance\AttendanceService())->todaySummary();
        }

        $activeDepartments = $db->table('departments')
            ->where('is_active', 1)
            ->countAllResults();

        $currentPeriod = $db->table('payroll_periods')
            ->where('status', 'open')
            ->orderBy('period_start', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        $latestRun = $db->table('payroll_runs pr')
            ->select('pr.id, pr.status, pr.run_number, pr.run_type, pr.finalized_at, pp.period_code')
            ->join('payroll_periods pp', 'pp.id = pr.payroll_period_id')
            ->orderBy('pr.id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        return view('dashboard/index', [
            'title'             => 'Dashboard',
            'activeEmployees'   => $activeEmployees,
            'inactiveEmployees' => $inactiveEmployees,
            'pendingLeave'      => $pendingLeave,
            'attendance'        => $attendance,
            'activeDepartments' => $activeDepartments,
            'currentPeriod'     => $currentPeriod,
            'latestRun'         => $latestRun,
        ]);
    }
}
