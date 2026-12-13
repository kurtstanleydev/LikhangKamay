<?php

namespace App\Services\HR;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\StaffAttendanceSession;
use App\Models\User;
use App\Services\StaffAttendanceService;
use App\Services\StorageUrl;
use App\Support\SchemaCapabilities;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class StaffAttendanceSummaryService
{
    /**
     * @param  Collection<int, Employee>  $employees
     * @param  callable(StaffAttendanceSession): int  $resolveWorkedMinutes
     * @return array<int, array<string, mixed>>
     */
    public function buildEmployeeMonthlySummaries(
        Collection $employees,
        User $seller,
        CarbonInterface $period,
        CarbonInterface $workshopNow,
        callable $resolveWorkedMinutes
    ): array {
        $today = $workshopNow->toDateString();
        $workingDays = (int) ($seller->payroll_working_days ?? 22);
        $employeeIds = $employees->pluck('id')->filter()->values();

        $sessions = $employeeIds->isEmpty()
            ? collect()
            : StaffAttendanceSession::query()
                ->where('seller_owner_id', $seller->id)
                ->whereIn('employee_id', $employeeIds)
                ->whereBetween('attendance_date', [$period->copy()->startOfMonth()->toDateString(), $period->copy()->endOfMonth()->toDateString()])
                ->orderBy('clock_in_at')
                ->get();

        $sessionsByEmployee = $sessions->groupBy('employee_id');

        return $employees->mapWithKeys(function ($employee) use ($sessionsByEmployee, $today, $workingDays, $period, $seller, $workshopNow, $resolveWorkedMinutes) {
            return [
                $employee->id => $this->buildEmployeeSummary(
                    $employee,
                    $sessionsByEmployee->get($employee->id, collect()),
                    $today,
                    $workingDays,
                    $period,
                    $seller,
                    $workshopNow,
                    $resolveWorkedMinutes
                ),
            ];
        })->all();
    }

    public function formatWorkedHoursLabel(int $workedMinutes): string
    {
        if ($workedMinutes <= 0) {
            return '0h';
        }

        $hours = intdiv($workedMinutes, 60);
        $minutes = $workedMinutes % 60;

        if ($hours === 0) {
            return "{$minutes}m";
        }

        if ($minutes === 0) {
            return "{$hours}h";
        }

        return "{$hours}h {$minutes}m";
    }

    public function transformEmployeeRecords(Collection $employeeRecords, array $attendanceSummaries, string $monthLabel): Collection
    {
        $supportsEmployeeLoginLinks = SchemaCapabilities::hasColumn('users', 'employee_id');
        $supportsMustChangePassword = SchemaCapabilities::hasColumn('users', 'must_change_password');
        $supportsRolePresetKey = SchemaCapabilities::hasColumn('users', 'staff_role_preset_key');
        $supportsStaffModulePermissions = SchemaCapabilities::hasColumn('users', 'staff_module_permissions');

        return $employeeRecords->map(function (Employee $employee) use (
            $supportsEmployeeLoginLinks,
            $supportsMustChangePassword,
            $supportsRolePresetKey,
            $supportsStaffModulePermissions,
            $attendanceSummaries,
            $monthLabel
        ) {
            $loginAccount = $supportsEmployeeLoginLinks ? $employee->loginAccount : null;
            $attendanceSummary = $attendanceSummaries[$employee->id] ?? [
                'current_state' => 'manual',
                'latest_action' => null,
                'today_first_clock_in' => null,
                'days_worked' => 0,
                'attended_days' => 0,
                'absences_days' => 0,
                'undertime_hours' => 0,
                'overtime_hours' => 0,
                'worked_minutes' => 0,
                'has_attendance_source' => false,
                'open_session' => false,
                'month_label' => $monthLabel,
                'calendar_days' => [],
            ];

            return [
                'id' => $employee->id,
                'employee_id' => $employee->employee_id,
                'name' => $employee->name,
                'role' => $employee->role,
                'salary' => $employee->salary,
                'status' => $employee->status,
                'join_date' => $employee->join_date,
                'assigned_location_id' => $employee->assigned_location_id,
                'allow_remote_clock_in' => (bool) $employee->allow_remote_clock_in,
                'schedule_type' => $employee->schedule_type ?: 'default',
                'shift_schedule_mode' => $employee->shift_schedule_mode ?: 'uniform',
                'working_days' => $employee->working_days,
                'shift_start_time' => $employee->shift_start_time,
                'shift_end_time' => $employee->shift_end_time,
                'daily_shifts' => $employee->daily_shifts,
                'standard_workday_hours' => $employee->standard_workday_hours,
                'grace_period_minutes' => $employee->grace_period_minutes,
                'earliest_clock_in_minutes' => $employee->earliest_clock_in_minutes,
                'enforce_strict_shift_window' => $employee->enforce_strict_shift_window,
                'break_window_start' => $employee->break_window_start,
                'break_window_end' => $employee->break_window_end,
                'break_allowance_minutes' => $employee->break_allowance_minutes,
                'vehicle_type' => $employee->vehicle_type ?: 'Motorcycle',
                'vehicle_plate_number' => $employee->vehicle_plate_number,
                'driver_license_number' => $employee->driver_license_number,
                'driver_license_photo_path' => $employee->driver_license_photo_path,
                'driver_license_photo_url' => $employee->driver_license_photo_path ? StorageUrl::url($employee->driver_license_photo_path) : null,
                'documents' => $employee->relationLoaded('documents')
                    ? $employee->documents->map(fn (EmployeeDocument $doc) => $doc->serializeForHr())->values()->all()
                    : [],
                'documents_count' => (int) ($employee->documents_count ?? ($employee->relationLoaded('documents')
                    ? $employee->documents->count()
                    : 0)),
                'delivery_compensation_type' => $employee->delivery_compensation_type ?: 'salary',
                'delivery_fee_rate' => $employee->delivery_fee_rate,
                'has_login_account' => $supportsEmployeeLoginLinks && (bool) $loginAccount,
                'login_account' => $loginAccount ? [
                    'id' => $loginAccount->id,
                    'name' => $loginAccount->name,
                    'email' => $loginAccount->email,
                    'avatar' => $loginAccount->avatar,
                    'updated_at' => $loginAccount->updated_at,
                    'workspace_access_enabled' => $loginAccount->isWorkspaceAccessEnabled(),
                    'plan_workspace_suspended' => $loginAccount->isPlanWorkspaceSuspended(),
                    'is_verified' => (bool) $loginAccount->email_verified_at,
                    'must_change_password' => $supportsMustChangePassword ? (bool) $loginAccount->must_change_password : false,
                    'user_level' => $loginAccount->getStaffUserLevel(),
                    'staff_access_permission_level' => $loginAccount->getStaffAccessPermissionLevel(),
                    'role_preset_key' => $supportsRolePresetKey ? ($loginAccount->staff_role_preset_key ?: 'custom') : 'custom',
                    'module_permissions' => $supportsStaffModulePermissions ? User::stripStaffControlFlags((array) $loginAccount->staff_module_permissions) : [],
                ] : null,
                'attendance' => [
                    'current_state' => $attendanceSummary['current_state'],
                    'latest_action' => $attendanceSummary['latest_action'],
                    'today_first_clock_in' => $attendanceSummary['today_first_clock_in'],
                    'days_worked' => $attendanceSummary['days_worked'],
                    'worked_minutes' => $attendanceSummary['worked_minutes'],
                    'has_attendance_source' => $attendanceSummary['has_attendance_source'],
                    'open_session' => $attendanceSummary['open_session'],
                    'month_label' => $attendanceSummary['month_label'],
                    'calendar_days' => $attendanceSummary['calendar_days'],
                ],
                'payroll_prefill' => [
                    'absences_days' => $attendanceSummary['absences_days'],
                    'undertime_hours' => $attendanceSummary['undertime_hours'],
                    'overtime_hours' => $attendanceSummary['overtime_hours'],
                    'days_worked' => $attendanceSummary['days_worked'],
                ],
            ];
        });
    }

    /**
     * @param  Employee  $employee
     * @param  Collection<int, StaffAttendanceSession>  $employeeSessions
     * @param  callable(StaffAttendanceSession): int  $resolveWorkedMinutes
     * @return array<string, mixed>
     */
    private function buildEmployeeSummary(
        $employee,
        Collection $employeeSessions,
        string $today,
        int $workingDays,
        CarbonInterface $period,
        User $seller,
        CarbonInterface $workshopNow,
        callable $resolveWorkedMinutes
    ): array {
        $latestSession = $employeeSessions->last();
        $todaySessions = $employeeSessions->filter(
            fn (StaffAttendanceSession $session) => $session->attendance_date?->toDateString() === $today
        );
        $todayFirstClockIn = $todaySessions->sortBy('clock_in_at')->first()?->clock_in_at;

        $dailyMinutes = $employeeSessions
            ->groupBy(fn (StaffAttendanceSession $session) => $session->attendance_date?->toDateString())
            ->map(fn (Collection $sessionsForDay) => $sessionsForDay->sum($resolveWorkedMinutes));

        $daysWorked = $dailyMinutes->filter(fn ($minutes) => $minutes > 0)->count();
        $standardWorkdayMinutes = (int) ((float) $employee->getEffectiveWorkdayHours($seller) * 60);

        $undertimeMinutes = $dailyMinutes->filter(fn ($m) => $m > 0)->map(fn ($m) => max(0, $standardWorkdayMinutes - $m))->sum();
        $overtimeMinutes = $dailyMinutes->filter(fn ($m) => $m > 0)->map(fn ($m) => max(0, $m - $standardWorkdayMinutes))->sum();

        $calendarDays = [];
        $cursor = $period->copy()->startOfMonth();
        $periodEnd = $period->copy()->endOfMonth();
        $sessionsByDate = $employeeSessions->groupBy(fn (StaffAttendanceSession $session) => $session->attendance_date?->toDateString());
        $workshopTz = config('app.workshop_timezone');

        while ($cursor->lte($periodEnd)) {
            $dateKey = $cursor->toDateString();
            $workedMinutes = (int) ($dailyMinutes->get($dateKey, 0) ?? 0);
            $daySessions = $sessionsByDate->get($dateKey, collect());
            $firstSession = $daySessions->first();
            $lastSession = $daySessions->last();

            $calendarDays[] = [
                'date' => $dateKey,
                'day_number' => (int) $cursor->format('j'),
                'weekday_short' => $cursor->format('D'),
                'weekday_index' => (int) $cursor->dayOfWeek,
                'worked_minutes' => $workedMinutes,
                'worked_hours_decimal' => round($workedMinutes / 60, 2),
                'worked_hours_label' => $this->formatWorkedHoursLabel($workedMinutes),
                'has_hours' => $workedMinutes > 0,
                'is_today' => $dateKey === $today,
                'is_scheduled_workday' => $employee->isScheduledWorkingDay($cursor, $seller),
                'is_rest_day' => $employee->isRestDay($cursor, $seller),
                'is_late' => (bool) $daySessions->contains('is_late', true),
                'late_minutes' => (int) $daySessions->sum('late_minutes'),
                'is_early_departure' => (bool) $daySessions->contains('is_early_departure', true),
                'early_departure_reason' => $daySessions->where('is_early_departure', true)->pluck('early_departure_reason')->first(),
                'undertime_minutes' => (int) $daySessions->sum('undertime_minutes'),
                'total_break_minutes' => (int) $daySessions->sum('total_break_minutes'),
                'is_extended_break' => (bool) $daySessions->contains('is_extended_break', true),
                'photo_url' => $daySessions->firstWhere('clock_in_photo_path', '!=', null)?->photo_url,
                'clock_in_time' => $firstSession?->clock_in_at?->copy()->setTimezone($workshopTz)->format('h:i A'),
                'clock_out_time' => $lastSession?->clock_out_at?->copy()->setTimezone($workshopTz)->format('h:i A'),
                'sessions_count' => $daySessions->count(),
            ];

            $cursor->addDay();
        }

        $hasLinkedStaffLogin = (bool) optional($employee->loginAccount)->id;
        $latestAction = null;
        $currentState = 'manual';

        if ($hasLinkedStaffLogin) {
            if ($latestSession && !$latestSession->clock_out_at) {
                $latestAction = 'Clocked in';
                $currentState = 'clocked_in';
            } elseif ($latestSession?->close_mode === StaffAttendanceService::MODE_PAUSED) {
                $latestAction = 'Paused';
                $currentState = 'paused';
            } elseif ($latestSession?->close_mode === StaffAttendanceService::MODE_CLOCKED_OUT) {
                $latestAction = 'Clocked out';
                $currentState = 'clocked_out';
            } else {
                $latestAction = 'No attendance yet';
                $currentState = 'no_record';
            }
        }

        return [
            'current_state' => $currentState,
            'latest_action' => $latestAction,
            'today_first_clock_in' => $todayFirstClockIn ? Carbon::parse($todayFirstClockIn)->toIso8601String() : null,
            'days_worked' => $daysWorked,
            'attended_days' => $daysWorked,
            'absences_days' => $hasLinkedStaffLogin ? max(0, $workingDays - $daysWorked) : 0,
            'undertime_hours' => round($undertimeMinutes / 60, 2),
            'overtime_hours' => round($overtimeMinutes / 60, 2),
            'worked_minutes' => (int) $dailyMinutes->sum(),
            'has_attendance_source' => $hasLinkedStaffLogin,
            'open_session' => $latestSession && !$latestSession->clock_out_at,
            'month_label' => $period->format('F Y'),
            'calendar_days' => $calendarDays,
            'effective_shift_policy' => $employee->getEffectiveShiftPolicy($seller, $workshopNow),
            'schedule_type' => $employee->schedule_type ?: 'default',
            'working_days' => $employee->getEffectiveWorkingDays($seller),
        ];
    }
}
