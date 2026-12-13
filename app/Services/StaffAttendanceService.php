<?php

namespace App\Services;

use App\Models\SellerActivityLog;
use App\Models\SellerLocation;
use App\Models\StaffAttendanceSession;
use App\Models\User;
use App\Notifications\OffSiteClockInNotification;
use App\Services\HR\StaffAttendanceSummaryService;
use App\Services\HR\StaffAttendanceVerificationService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StaffAttendanceService
{
    public const MODE_PAUSED = 'paused';
    public const MODE_CLOCKED_OUT = 'clocked_out';
    public const CLOSE_REASON_MANUAL_PAUSE = 'manual_pause';
    public const CLOSE_REASON_MANUAL_CLOCK_OUT = 'manual_clock_out';
    public const CLOSE_REASON_INACTIVITY_TIMEOUT = 'inactivity_timeout';
    public const HEARTBEAT_INTERVAL_SECONDS = 60;
    public const INACTIVITY_TIMEOUT_MINUTES = 10;

    private StaffAttendanceVerificationService $verificationService;
    private StaffAttendanceSummaryService $summaryService;

    public function __construct(
        ?StaffAttendanceVerificationService $verificationService = null,
        ?StaffAttendanceSummaryService $summaryService = null
    ) {
        $this->verificationService = $verificationService ?? app(StaffAttendanceVerificationService::class);
        $this->summaryService = $summaryService ?? app(StaffAttendanceSummaryService::class);
    }

    public function ensureClockedIn(User $staff, array $payload = []): ?StaffAttendanceSession
    {
        if (!$staff->isStaff()) {
            return null;
        }

        if ($staff->isSuspended()) {
            throw ValidationException::withMessages([
                'attendance' => 'Your staff access is temporarily paused until ' . $staff->suspended_until->format('M d, Y') . ' due to: ' . ($staff->suspension_reason ?: 'Policy review') . '.',
            ]);
        }

        if ($openSession = $this->getOpenSession($staff)) {
            return $openSession;
        }

        $now = $this->now();
        $workshopNow = $this->workshopTime($now);
        $photoPath = $this->verificationService->saveClockInSelfie($staff, $payload);
        $geo = $this->verificationService->evaluateGeofence($staff, $payload);
        $this->verificationService->verifyFallbackCredentials($staff, $payload);

        $staff->loadMissing('employee');
        $sellerOwner = User::find($staff->getEffectiveSellerId());
        $employee = $staff->employee;
        $shiftPolicy = $employee
            ? $employee->getEffectiveShiftPolicy($sellerOwner, $workshopNow)
            : ($sellerOwner ? $sellerOwner->getEffectiveShiftPolicy($workshopNow) : [
                'shift_start_time' => '08:00',
                'shift_end_time' => '17:00',
                'grace_period_minutes' => 15,
                'earliest_clock_in_minutes' => 30,
                'enforce_strict_shift_window' => true,
                'break_allowance_minutes' => 60,
                'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            ]);

        $shiftEval = $this->verificationService->evaluateShiftWindow($staff, $sellerOwner, $shiftPolicy, $now, $workshopNow);

        $latestSession = $this->getLatestSession($staff);
        $totalBreakMinutes = 0;
        $isExtendedBreak = false;
        if ($latestSession && $latestSession->close_mode === self::MODE_PAUSED && $latestSession->clock_out_at) {
            $totalBreakMinutes = (int) $latestSession->clock_out_at->diffInMinutes($now);
            $breakAllowance = (int) ($shiftPolicy['break_allowance_minutes'] ?? ($sellerOwner?->break_allowance_minutes ?? 60));
            if ($breakAllowance > 0 && $totalBreakMinutes > $breakAllowance) {
                $isExtendedBreak = true;
            }
        }

        $hasPhoto = !empty($photoPath);
        if (!empty($payload['liveness_verified']) && !$hasPhoto) {
            throw ValidationException::withMessages([
                'photo_data' => ['Face verification requires a valid captured photo proof.'],
            ]);
        }

        $livenessVerified = !empty($payload['liveness_verified']) && $hasPhoto;
        $isRemoteWorker = (bool) ($staff->employee?->allow_remote_clock_in ?? false);
        $isGeofenceViolation = !$geo['is_within_geofence'] && !$isRemoteWorker;
        $requiresPhoto = (bool) ($shiftPolicy['require_clock_in_photo'] ?? ($sellerOwner?->require_clock_in_photo ?? false));
        $isMissingRequiredPhoto = $requiresPhoto && !$hasPhoto;

        $isFlagged = $isGeofenceViolation || $shiftEval['is_out_of_shift_window'] || $isMissingRequiredPhoto;
        $flagReasons = [];
        if ($isGeofenceViolation) {
            $flagReasons[] = "Off-Site Clock In ({$geo['distance_meters']}m from assigned workplace)";
        }
        if ($shiftEval['is_out_of_shift_window'] && $shiftEval['out_of_shift_reason']) {
            $flagReasons[] = $shiftEval['out_of_shift_reason'];
        }
        if ($isMissingRequiredPhoto) {
            $flagReasons[] = 'Missing Required Clock-In Photo';
        }

        $session = StaffAttendanceSession::create([
            'staff_user_id' => $staff->id,
            'seller_owner_id' => $staff->getEffectiveSellerId(),
            'employee_id' => $staff->employee_id,
            'attendance_date' => $workshopNow->toDateString(),
            'clock_in_at' => $now,
            'last_heartbeat_at' => $now,
            'last_activity_at' => $now,
            'worked_minutes' => 0,
            'clock_in_photo_path' => $photoPath,
            'clock_in_latitude' => $geo['lat'],
            'clock_in_longitude' => $geo['lng'],
            'seller_location_id' => $geo['seller_location_id'],
            'distance_meters' => $geo['distance_meters'],
            'is_within_geofence' => $geo['is_within_geofence'],
            'is_late' => $shiftEval['is_late'],
            'late_minutes' => $shiftEval['late_minutes'],
            'total_break_minutes' => $totalBreakMinutes,
            'is_extended_break' => $isExtendedBreak,
            'liveness_verified' => $livenessVerified,
            'is_flagged' => $isFlagged,
            'flag_reason' => !empty($flagReasons) ? implode(' • ', $flagReasons) : null,
            'approval_status' => $isFlagged ? 'pending' : 'approved',
        ]);

        if ($isFlagged && $geo['seller_location'] && $sellerOwner) {
            rescue(function () use ($sellerOwner, $staff, $session, $geo) {
                $url = route('hr.employees.time-card', ['employee' => $staff->employee_id ?: $staff->id]);
                $sellerOwner->notify(new OffSiteClockInNotification(
                    $session,
                    $staff->name,
                    $geo['seller_location']->name,
                    (int) $geo['distance_meters'],
                    $url
                ));
            }, report: false);
        }

        return $session;
    }

    public function approveSession(StaffAttendanceSession $session, User $manager): StaffAttendanceSession
    {
        $session->update([
            'approval_status' => 'approved',
            'approved_by_user_id' => $manager->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        $session->loadMissing('staffUser', 'employee');
        $staffName = $session->staffUser?->name ?: ($session->employee?->name ?: 'Staff Member');
        $sellerOwnerId = $session->seller_owner_id ?: ($session->staffUser?->getEffectiveSellerId() ?? $manager->getEffectiveSellerId());

        SellerActivityLog::recordEvent([
            'seller_owner_id' => $sellerOwnerId,
            'actor_user_id' => $manager->id,
            'actor_type' => SellerActivityLog::resolveActorType($manager, 'owner'),
            'category' => 'staff',
            'module' => 'attendance',
            'event_type' => 'attendance_approved',
            'severity' => 'success',
            'status' => 'approved',
            'title' => 'Attendance Session Approved',
            'summary' => "Manager {$manager->name} approved work session for {$staffName}.",
            'subject_type' => StaffAttendanceSession::class,
            'subject_id' => $session->id,
            'subject_label' => "{$staffName} Attendance",
            'reference' => 'ATT-' . $session->id,
            'details' => [
                'staff_user_id' => $session->staff_user_id,
                'attendance_date' => optional($session->attendance_date)->toDateString(),
                'worked_minutes' => $session->worked_minutes,
            ],
            'target_url' => route('hr.index', ['tab' => 'attendance']),
            'target_label' => 'View Attendance',
        ]);

        return $session;
    }

    public function rejectSession(StaffAttendanceSession $session, User $manager, ?string $reason = null): StaffAttendanceSession
    {
        $session->update([
            'approval_status' => 'rejected',
            'approved_by_user_id' => $manager->id,
            'approved_at' => now(),
            'rejection_reason' => $reason ?: 'Declined by manager',
        ]);

        $session->loadMissing('staffUser', 'employee');
        $staffName = $session->staffUser?->name ?: ($session->employee?->name ?: 'Staff Member');
        $sellerOwnerId = $session->seller_owner_id ?: ($session->staffUser?->getEffectiveSellerId() ?? $manager->getEffectiveSellerId());

        SellerActivityLog::recordEvent([
            'seller_owner_id' => $sellerOwnerId,
            'actor_user_id' => $manager->id,
            'actor_type' => SellerActivityLog::resolveActorType($manager, 'owner'),
            'category' => 'staff',
            'module' => 'attendance',
            'event_type' => 'attendance_rejected',
            'severity' => 'warning',
            'status' => 'rejected',
            'title' => 'Attendance Session Declined',
            'summary' => "Manager {$manager->name} declined work session for {$staffName}" . ($reason ? ": {$reason}" : '.'),
            'subject_type' => StaffAttendanceSession::class,
            'subject_id' => $session->id,
            'subject_label' => "{$staffName} Attendance",
            'reference' => 'ATT-' . $session->id,
            'details' => [
                'staff_user_id' => $session->staff_user_id,
                'attendance_date' => optional($session->attendance_date)->toDateString(),
                'rejection_reason' => $reason,
            ],
            'target_url' => route('hr.index', ['tab' => 'attendance']),
            'target_label' => 'View Attendance',
        ]);

        return $session;
    }

    public function calculateDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        return $this->verificationService->calculateDistanceMeters($lat1, $lon1, $lat2, $lon2);
    }

    public function closeOpenSession(
        User $staff,
        string $mode,
        ?string $reason = null,
        ?CarbonInterface $closedAt = null
    ): ?StaffAttendanceSession {
        if (!$staff->isStaff()) {
            return null;
        }

        if (!in_array($mode, [self::MODE_PAUSED, self::MODE_CLOCKED_OUT], true)) {
            throw new \InvalidArgumentException('Unsupported attendance close mode.');
        }

        $openSession = $this->getOpenSession($staff);
        if (!$openSession) {
            return null;
        }

        $now = $closedAt ? Carbon::parse($closedAt) : $this->now();
        $clockIn = $openSession->clock_in_at ? Carbon::parse($openSession->clock_in_at) : $now;
        $workedMinutes = max(0, $clockIn->diffInMinutes($now));
        $resolvedReason = $reason ?: $this->defaultCloseReasonFor($mode);

        $isEarlyDeparture = false;
        $undertimeMinutes = 0;
        $earlyDepartureReason = null;

        if ($mode === self::MODE_CLOCKED_OUT) {
            $staff->loadMissing('employee');
            $sellerOwner = User::find($staff->getEffectiveSellerId());
            $workshopClockIn = $this->workshopTime($clockIn);
            $shiftPolicy = $staff->employee
                ? $staff->employee->getEffectiveShiftPolicy($sellerOwner, $workshopClockIn)
                : ($sellerOwner ? $sellerOwner->getEffectiveShiftPolicy($workshopClockIn) : [
                    'shift_start_time' => '08:00',
                    'shift_end_time' => '17:00',
                ]);

            if (!empty($shiftPolicy['shift_end_time']) && $openSession->clock_in_at) {
                try {
                    $shiftDateStr = $workshopClockIn->toDateString();
                    $shiftStart = Carbon::parse($shiftDateStr . ' ' . ($shiftPolicy['shift_start_time'] ?? '08:00'), $workshopClockIn->getTimezone());
                    $shiftEnd = Carbon::parse($shiftDateStr . ' ' . $shiftPolicy['shift_end_time'], $workshopClockIn->getTimezone());

                    if ($now->gte($shiftStart->copy()->subHours(2)) && $now->lt($shiftEnd)) {
                        $isEarlyDeparture = true;
                        $undertimeMinutes = (int) $now->diffInMinutes($shiftEnd);
                        $earlyDepartureReason = $reason ?: 'Early Departure';
                    }
                } catch (\Throwable $e) {
                    // Safe fallback
                }
            }
        }

        $openSession->update([
            'clock_out_at' => $now,
            'last_heartbeat_at' => $openSession->last_heartbeat_at ?: $now,
            'close_mode' => $mode,
            'close_reason' => $resolvedReason,
            'worked_minutes' => $workedMinutes,
            'is_early_departure' => $isEarlyDeparture,
            'early_departure_reason' => $earlyDepartureReason,
            'undertime_minutes' => $undertimeMinutes,
        ]);

        return $openSession->fresh();
    }

    public function touchHeartbeat(User $staff): ?StaffAttendanceSession
    {
        if (!$staff->isStaff()) {
            return null;
        }

        $openSession = $this->getOpenSession($staff);
        if (!$openSession) {
            return null;
        }

        $openSession->forceFill(['last_heartbeat_at' => $this->now()])->save();

        return $openSession->fresh();
    }

    public function requiresResumePrompt(User $staff): bool
    {
        if (!$staff->isStaff() || $this->getOpenSession($staff)) {
            return false;
        }

        $latestSession = $this->getLatestSession($staff);

        return $latestSession && $latestSession->close_mode === self::MODE_PAUSED;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildResumeContext(User $staff): array
    {
        $latestSession = $this->getLatestSession($staff);
        $workedMinutes = $latestSession ? $this->resolveWorkedMinutes($latestSession) : 0;

        return [
            'requires_resume' => $this->requiresResumePrompt($staff),
            'timeout_minutes' => self::INACTIVITY_TIMEOUT_MINUTES,
            'heartbeat_interval_seconds' => self::HEARTBEAT_INTERVAL_SECONDS,
            'attendance_date' => $latestSession?->attendance_date?->toDateString(),
            'clock_in_at' => $latestSession?->clock_in_at?->toIso8601String(),
            'timed_out_at' => $latestSession?->clock_out_at?->toIso8601String(),
            'worked_minutes' => $workedMinutes,
            'worked_hours_label' => $this->formatWorkedHoursLabel($workedMinutes),
            'close_reason' => $latestSession?->close_reason,
        ];
    }

    public function autoPauseInactiveSessions(?CarbonInterface $referenceTime = null, ?int $sellerOwnerId = null): int
    {
        try {
            $now = $referenceTime ? Carbon::parse($referenceTime) : $this->now();
            $timeoutMinutes = 120;

            $sessions = StaffAttendanceSession::query()
                ->when($sellerOwnerId !== null, fn ($q) => $q->where('seller_owner_id', $sellerOwnerId))
                ->whereNull('clock_out_at')
                ->get();

            $closedCount = 0;

            foreach ($sessions as $session) {
                try {
                    $clockIn = $session->clock_in_at ? Carbon::parse($session->clock_in_at) : null;
                    if (!$clockIn) {
                        continue;
                    }
                    $lastSignOfLife = $clockIn->copy();
                    if ($session->last_heartbeat_at) {
                        $hb = Carbon::parse($session->last_heartbeat_at);
                        if ($hb->gt($lastSignOfLife)) {
                            $lastSignOfLife = $hb;
                        }
                    }
                    if ($session->last_activity_at) {
                        $act = Carbon::parse($session->last_activity_at);
                        if ($act->gt($lastSignOfLife)) {
                            $lastSignOfLife = $act;
                        }
                    }

                    $minutesSilent = $lastSignOfLife->diffInMinutes($now);
                    $attDate = $session->attendance_date ? Carbon::parse($session->attendance_date) : null;
                    $isPastDay = $attDate ? ($attDate->toDateString() < $this->workshopTime($now)->toDateString()) : false;

                    if ($minutesSilent >= $timeoutMinutes || ($isPastDay && $minutesSilent >= 60)) {
                        $closedAt = $lastSignOfLife->copy()->addMinutes(15);
                        if ($closedAt->gt($now)) {
                            $closedAt = $now->copy();
                        }

                        $session->update([
                            'clock_out_at' => $closedAt,
                            'last_heartbeat_at' => $session->last_heartbeat_at && Carbon::parse($session->last_heartbeat_at)->gt($closedAt) ? Carbon::parse($session->last_heartbeat_at) : $closedAt,
                            'last_activity_at' => $session->last_activity_at && Carbon::parse($session->last_activity_at)->gt($closedAt) ? Carbon::parse($session->last_activity_at) : $closedAt,
                            'close_mode' => self::MODE_PAUSED,
                            'close_reason' => self::CLOSE_REASON_INACTIVITY_TIMEOUT,
                            'worked_minutes' => max(0, $clockIn->diffInMinutes($closedAt)),
                        ]);

                        $closedCount++;
                    }
                } catch (\Throwable $sessionEx) {
                    Log::warning("autoPauseInactiveSessions error on session #{$session->id}: " . $sessionEx->getMessage());
                }
            }

            return $closedCount;
        } catch (\Throwable $e) {
            Log::error('autoPauseInactiveSessions fatal: ' . $e->getMessage());
            return 0;
        }
    }

    public function getOpenSession(User $staff): ?StaffAttendanceSession
    {
        try {
            $session = StaffAttendanceSession::query()
                ->where('staff_user_id', $staff->id)
                ->whereNull('clock_out_at')
                ->latest('clock_in_at')
                ->first();

            if ($session && $session->attendance_date) {
                $attDate = Carbon::parse($session->attendance_date);
                if ($attDate->toDateString() < $this->workshopTime()->toDateString()) {
                    $this->autoPauseInactiveSessions(null, $staff->getEffectiveSellerId());

                    return StaffAttendanceSession::query()
                        ->where('staff_user_id', $staff->id)
                        ->whereNull('clock_out_at')
                        ->whereDate('attendance_date', $this->workshopTime()->toDateString())
                        ->latest('clock_in_at')
                        ->first();
                }
            }

            return $session;
        } catch (\Throwable $e) {
            Log::warning('getOpenSession error: ' . $e->getMessage());
            return null;
        }
    }

    public function getLatestSession(User $staff): ?StaffAttendanceSession
    {
        return StaffAttendanceSession::query()
            ->where('staff_user_id', $staff->id)
            ->latest('clock_in_at')
            ->first();
    }

    /**
     * @param  Collection<int, \App\Models\Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    public function buildEmployeeMonthlySummaries(Collection $employees, User $seller, ?CarbonInterface $month = null): array
    {
        $this->autoPauseInactiveSessions(null, $seller->id);

        return $this->summaryService->buildEmployeeMonthlySummaries(
            $employees,
            $seller,
            $this->resolveMonth($month),
            $this->workshopTime(),
            fn (StaffAttendanceSession $session) => $this->resolveWorkedMinutes($session)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function buildLogoutContext(User $staff): array
    {
        try {
            $openSession = $this->getOpenSession($staff);
            $latestSession = $openSession ?: $this->getLatestSession($staff);
            $currentState = 'no_record';
            $todaySessions = $this->getTodaySessions($staff);
            $todayFirstClockIn = $todaySessions->sortBy('clock_in_at')->first()?->clock_in_at;
            $todayWorkedMinutes = (int) $todaySessions->sum(fn (StaffAttendanceSession $s) => $this->resolveWorkedMinutes($s));
            $todayCompletedWorkedSeconds = (int) $todaySessions
                ->filter(fn (StaffAttendanceSession $s) => (bool) $s->clock_out_at)
                ->sum(fn (StaffAttendanceSession $s) => max(0, (int) $s->worked_minutes) * 60);

            if ($openSession) {
                $currentState = 'clocked_in';
            } elseif ($latestSession?->close_mode === self::MODE_PAUSED) {
                $currentState = 'paused';
            } elseif ($latestSession?->close_mode === self::MODE_CLOCKED_OUT) {
                $currentState = 'clocked_out';
            }

            $staff->loadMissing(['employee.assignedLocation', 'sellerOwner']);
            $assignedLocation = $staff->employee?->assignedLocation
                ?: SellerLocation::where('user_id', $staff->getEffectiveSellerId())->where('is_active', DB::raw('true'))->first();

            $sellerOwner = $staff->isStaff() ? $staff->sellerOwner : $staff;
            $employee = $staff->employee;
            $workshopNow = $this->workshopTime();
            $shiftPolicy = $employee
                ? $employee->getEffectiveShiftPolicy($sellerOwner, $workshopNow)
                : ($sellerOwner ? $sellerOwner->getEffectiveShiftPolicy($workshopNow) : [
                    'schedule_type' => 'default',
                    'is_custom' => false,
                    'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
                    'shift_start_time' => '08:00',
                    'shift_end_time' => '17:00',
                    'grace_period_minutes' => 15,
                    'earliest_clock_in_minutes' => 30,
                    'enforce_strict_shift_window' => true,
                    'break_window_start' => '11:30',
                    'break_window_end' => '13:30',
                    'break_allowance_minutes' => 60,
                    'standard_workday_hours' => 8.0,
                ]);

            $shiftPolicy['is_today_scheduled_workday'] = $employee ? $employee->isScheduledWorkingDay($workshopNow, $sellerOwner) : true;
            $shiftPolicy['is_today_rest_day'] = $employee ? $employee->isRestDay($workshopNow, $sellerOwner) : false;

            return [
                'has_open_session' => (bool) $openSession,
                'clock_in_at' => $openSession?->clock_in_at ? Carbon::parse($openSession->clock_in_at)->toIso8601String() : null,
                'attendance_date' => $openSession?->attendance_date ? Carbon::parse($openSession->attendance_date)->toDateString() : null,
                'current_state' => $currentState,
                'latest_action_at' => $latestSession?->clock_out_at ? Carbon::parse($latestSession->clock_out_at)->toIso8601String() : null,
                'today_first_clock_in' => $todayFirstClockIn ? Carbon::parse($todayFirstClockIn)->toIso8601String() : null,
                'today_worked_minutes' => $todayWorkedMinutes,
                'today_worked_seconds_base' => $todayCompletedWorkedSeconds,
                'active_session_started_at' => $openSession?->clock_in_at ? Carbon::parse($openSession->clock_in_at)->toIso8601String() : null,
                'break_started_at' => ($currentState === 'paused' && $latestSession?->clock_out_at)
                    ? Carbon::parse($latestSession->clock_out_at)->toIso8601String()
                    : null,
                'staff_email' => $staff->email,
                'masked_email' => $this->maskEmail((string) $staff->email),
                'allow_remote_clock_in' => (bool) ($staff->employee?->allow_remote_clock_in ?? false),
                'shift_policy' => $shiftPolicy,
                'server_time' => $this->now()->toIso8601String(),
                'server_timestamp' => $this->now()->timestamp,
                'assigned_location' => $assignedLocation ? [
                    'id' => $assignedLocation->id,
                    'name' => $assignedLocation->name,
                    'latitude' => (float) $assignedLocation->latitude,
                    'longitude' => (float) $assignedLocation->longitude,
                    'radius_meters' => (int) ($assignedLocation->radius_meters ?: 200),
                    'enforce_strict_geofence' => (bool) $assignedLocation->enforce_strict_geofence,
                    'daily_workplace_pin' => rescue(fn () => $assignedLocation->getOrGenerateDailyPin(), '0000', false),
                ] : null,
            ];
        } catch (\Throwable $e) {
            Log::warning('buildLogoutContext fallback: ' . $e->getMessage());
            return [
                'has_open_session' => false,
                'clock_in_at' => null,
                'attendance_date' => null,
                'current_state' => 'paused',
                'latest_action_at' => null,
                'today_first_clock_in' => null,
                'today_worked_minutes' => 0,
                'today_worked_seconds_base' => 0,
                'active_session_started_at' => null,
                'break_started_at' => null,
                'staff_email' => $staff->email,
                'masked_email' => $this->maskEmail((string) $staff->email),
                'shift_policy' => [],
                'server_time' => $this->now()->toIso8601String(),
                'server_timestamp' => $this->now()->timestamp,
                'assigned_location' => null,
            ];
        }
    }

    /**
     * @return array{masked_email: string, expires_in_minutes: int, cooldown_seconds: int}
     */
    public function sendClockInOtp(User $staff): array
    {
        return $this->verificationService->sendClockInOtp($staff);
    }

    public function maskEmail(string $email): string
    {
        return $this->verificationService->maskEmail($email);
    }

    /**
     * @return Collection<int, StaffAttendanceSession>
     */
    protected function getTodaySessions(User $staff): Collection
    {
        return StaffAttendanceSession::query()
            ->where('staff_user_id', $staff->id)
            ->whereDate('attendance_date', $this->workshopTime()->toDateString())
            ->orderBy('clock_in_at')
            ->get();
    }

    protected function resolveWorkedMinutes(StaffAttendanceSession $session): int
    {
        try {
            if ($session->clock_out_at) {
                return max(0, (int) $session->worked_minutes);
            }

            $now = $this->now();
            $attDate = $session->attendance_date ? Carbon::parse($session->attendance_date) : null;
            $isPastDay = $attDate ? ($attDate->toDateString() < $this->workshopTime($now)->toDateString()) : false;

            $clockIn = $session->clock_in_at ? Carbon::parse($session->clock_in_at) : null;
            if (!$clockIn) {
                return 0;
            }

            if ($isPastDay) {
                $lastActive = $session->last_activity_at
                    ? Carbon::parse($session->last_activity_at)
                    : ($session->last_heartbeat_at ? Carbon::parse($session->last_heartbeat_at) : $clockIn);

                return max(0, $clockIn->diffInMinutes($lastActive));
            }

            return min(960, max(0, $clockIn->diffInMinutes($now)));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    protected function resolveMonth(?CarbonInterface $month = null): CarbonInterface
    {
        return ($month ? Carbon::parse($month, config('app.workshop_timezone')) : $this->workshopTime())->startOfMonth();
    }

    protected function defaultCloseReasonFor(string $mode): string
    {
        return match ($mode) {
            self::MODE_PAUSED => self::CLOSE_REASON_MANUAL_PAUSE,
            self::MODE_CLOCKED_OUT => self::CLOSE_REASON_MANUAL_CLOCK_OUT,
            default => throw new \InvalidArgumentException('Unsupported attendance close mode.'),
        };
    }

    protected function now(): CarbonInterface
    {
        return now(config('app.timezone'));
    }

    private function workshopTime(?CarbonInterface $time = null): CarbonInterface
    {
        return ($time ?? $this->now())->copy()->setTimezone(config('app.workshop_timezone'));
    }

    protected function formatWorkedHoursLabel(int $workedMinutes): string
    {
        return $this->summaryService->formatWorkedHoursLabel($workedMinutes);
    }

    public function attendanceMonthLabel(): string
    {
        return $this->workshopTime()->format('F Y');
    }

    public function transformEmployeeRecords(Collection $employeeRecords, array $attendanceSummaries): Collection
    {
        return $this->summaryService->transformEmployeeRecords($employeeRecords, $attendanceSummaries, $this->attendanceMonthLabel());
    }
}
