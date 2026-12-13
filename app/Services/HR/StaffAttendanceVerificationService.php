<?php

namespace App\Services\HR;

use App\Mail\StaffClockInOtpMail;
use App\Models\SellerLocation;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class StaffAttendanceVerificationService
{
    public function saveClockInSelfie(User $staff, array $payload): ?string
    {
        if (empty($payload['photo_data']) || !is_string($payload['photo_data'])) {
            return null;
        }

        try {
            $photoData = $payload['photo_data'];
            if (preg_match('/^data:image\/(\w+);base64,/', $photoData, $type)) {
                $photoData = substr($photoData, strpos($photoData, ',') + 1);
                $ext = strtolower($type[1]) === 'png' ? 'png' : 'jpg';
                $decoded = base64_decode($photoData);

                if ($decoded !== false) {
                    $fileName = 'attendance/selfies/' . date('Y/m') . '/selfie_' . $staff->id . '_' . time() . '.' . $ext;
                    Storage::disk('public')->put($fileName, $decoded);

                    return $fileName;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed saving clock-in selfie: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * @return array{lat: ?float, lng: ?float, seller_location: ?SellerLocation, seller_location_id: ?int, distance_meters: ?int, is_within_geofence: bool}
     */
    public function evaluateGeofence(User $staff, array $payload): array
    {
        $lat = isset($payload['latitude']) ? (float) $payload['latitude'] : null;
        $lng = isset($payload['longitude']) ? (float) $payload['longitude'] : null;
        $sellerLocation = null;
        $sellerLocationId = null;
        $distanceMeters = null;
        $isWithinGeofence = true;

        if ($lat !== null && $lng !== null) {
            $staff->loadMissing('employee.assignedLocation');
            $sellerLocation = $staff->employee?->assignedLocation;

            if (!$sellerLocation) {
                $sellerLocation = SellerLocation::where('user_id', $staff->getEffectiveSellerId())
                    ->where('is_active', DB::raw('true'))
                    ->first();
            }

            if ($sellerLocation && $sellerLocation->latitude && $sellerLocation->longitude) {
                $sellerLocationId = $sellerLocation->id;
                $distanceMeters = $this->calculateDistanceMeters(
                    $lat,
                    $lng,
                    (float) $sellerLocation->latitude,
                    (float) $sellerLocation->longitude
                );
                $allowedRadius = (int) ($sellerLocation->radius_meters ?: 200);
                $isWithinGeofence = ($distanceMeters <= $allowedRadius);
                $isRemoteWorker = (bool) ($staff->employee?->allow_remote_clock_in ?? false);

                if (!$isWithinGeofence && !$isRemoteWorker && $sellerLocation->enforce_strict_geofence) {
                    throw ValidationException::withMessages([
                        'location' => [
                            "Clock-in blocked: You are {$distanceMeters}m away from {$sellerLocation->name}. Store location enforcement requires you to be within {$allowedRadius}m.",
                        ],
                    ]);
                }
            }
        }

        return [
            'lat' => $lat,
            'lng' => $lng,
            'seller_location' => $sellerLocation,
            'seller_location_id' => $sellerLocationId,
            'distance_meters' => $distanceMeters,
            'is_within_geofence' => $isWithinGeofence,
        ];
    }

    public function verifyFallbackCredentials(User $staff, array $payload): void
    {
        if (!empty($payload['otp_code'])) {
            $isTestPersona = ($staff->is_test || str_ends_with($staff->email ?? '', '@likhangkamay.local'));
            $isDeterministicCode = $isTestPersona && trim((string) $payload['otp_code']) === '000000';

            if (!$isDeterministicCode) {
                $cacheKey = 'staff_clockin_otp:' . $staff->id;
                $cachedData = Cache::get($cacheKey);

                if (!$cachedData || trim((string) $payload['otp_code']) !== (string) ($cachedData['code'] ?? '')) {
                    throw ValidationException::withMessages([
                        'otp_code' => ['Invalid or expired Email Security Code. Please request a new code.'],
                    ]);
                }

                Cache::forget($cacheKey);
            }
        } elseif (!empty($payload['workplace_pin'])) {
            $staff->loadMissing('employee.assignedLocation');
            $targetLocation = $staff->employee?->assignedLocation
                ?: SellerLocation::where('user_id', $staff->getEffectiveSellerId())->where('is_active', DB::raw('true'))->first();
            $expectedPin = $targetLocation?->getOrGenerateDailyPin();

            if ($expectedPin && trim((string) $payload['workplace_pin']) !== trim((string) $expectedPin)) {
                throw ValidationException::withMessages([
                    'workplace_pin' => ['Invalid 4-digit Workplace Daily PIN. Please check with your workplace manager.'],
                ]);
            }
        }
    }

    /**
     * @return array{is_late: bool, late_minutes: int, is_out_of_shift_window: bool, out_of_shift_reason: ?string}
     */
    public function evaluateShiftWindow(
        User $staff,
        ?User $sellerOwner,
        array $shiftPolicy,
        CarbonInterface $now,
        CarbonInterface $workshopNow
    ): array {
        $isLate = false;
        $lateMinutes = 0;
        $isOutOfShiftWindow = false;
        $outOfShiftReason = null;
        $isRestDay = $staff->employee ? $staff->employee->isRestDay($workshopNow, $sellerOwner) : false;

        if (!empty($shiftPolicy['shift_start_time'])) {
            try {
                $shiftStart = Carbon::parse($workshopNow->toDateString() . ' ' . $shiftPolicy['shift_start_time'], $workshopNow->getTimezone());
                $earliestBuffer = (int) ($shiftPolicy['earliest_clock_in_minutes'] ?? 30);
                $earliestAllowed = $shiftStart->copy()->subMinutes($earliestBuffer);
                $graceThreshold = $shiftStart->copy()->addMinutes((int) ($shiftPolicy['grace_period_minutes'] ?? 15));

                $shiftEnd = !empty($shiftPolicy['shift_end_time'])
                    ? Carbon::parse($workshopNow->toDateString() . ' ' . $shiftPolicy['shift_end_time'], $workshopNow->getTimezone())
                    : $shiftStart->copy()->addHours(9);
                $latestAllowed = $shiftEnd->copy()->addMinutes(60);

                if ($now->lt($earliestAllowed)) {
                    $minutesEarly = (int) $now->diffInMinutes($shiftStart);
                    if ($shiftPolicy['enforce_strict_shift_window'] ?? true) {
                        throw ValidationException::withMessages([
                            'shift' => ["Workshop is closed. Earliest allowed clock-in for your {$shiftStart->format('h:i A')} shift is {$earliestAllowed->format('h:i A')}."],
                        ]);
                    }
                    $isOutOfShiftWindow = true;
                    $outOfShiftReason = "Early Clock In ({$minutesEarly}m before shift start)";
                } elseif ($now->gt($latestAllowed)) {
                    $minutesAfter = (int) $shiftEnd->diffInMinutes($now);
                    if ($shiftPolicy['enforce_strict_shift_window'] ?? true) {
                        throw ValidationException::withMessages([
                            'shift' => ["Workshop is closed. Shift ended at {$shiftEnd->format('h:i A')}."],
                        ]);
                    }
                    $isOutOfShiftWindow = true;
                    $outOfShiftReason = "After-Hours Clock In ({$minutesAfter}m after shift end)";
                } elseif ($now->gt($graceThreshold)) {
                    $isLate = true;
                    $lateMinutes = (int) $shiftStart->diffInMinutes($now);
                }

                if ($isRestDay && !$isOutOfShiftWindow) {
                    $isOutOfShiftWindow = true;
                    $outOfShiftReason = 'Rest Day Clock In';
                }
            } catch (ValidationException $valEx) {
                throw $valEx;
            } catch (\Throwable $e) {
                // Ignore parsing errors and fallback
            }
        }

        return [
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'is_out_of_shift_window' => $isOutOfShiftWindow,
            'out_of_shift_reason' => $outOfShiftReason,
        ];
    }

    public function calculateDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return (int) round($earthRadius * $c);
    }

    /**
     * @return array{masked_email: string, expires_in_minutes: int, cooldown_seconds: int}
     */
    public function sendClockInOtp(User $staff): array
    {
        $cooldownKey = 'staff_clockin_otp_cooldown:' . $staff->id;
        if (Cache::has($cooldownKey)) {
            $timestamp = (int) Cache::get($cooldownKey);
            $secondsRemaining = max(1, $timestamp - now()->timestamp);
            if ($secondsRemaining > 0) {
                throw ValidationException::withMessages([
                    'otp' => ["Please wait {$secondsRemaining}s before requesting another verification code."],
                ]);
            }
        }

        $code = (string) random_int(100000, 999999);
        $expiresInMinutes = 10;

        Cache::put('staff_clockin_otp:' . $staff->id, [
            'code' => $code,
            'email' => $staff->email,
            'created_at' => now()->timestamp,
        ], now()->addMinutes($expiresInMinutes));

        Cache::put($cooldownKey, now()->addSeconds(60)->timestamp, now()->addSeconds(60));

        try {
            Mail::to($staff->email)->send(new StaffClockInOtpMail($staff, $code, $expiresInMinutes));
        } catch (\Throwable $e) {
            report($e);
        }

        return [
            'masked_email' => $this->maskEmail((string) $staff->email),
            'expires_in_minutes' => $expiresInMinutes,
            'cooldown_seconds' => 60,
        ];
    }

    public function maskEmail(string $email): string
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }

        [$name, $domain] = explode('@', $email, 2);
        $len = strlen($name);

        $maskedName = $len <= 2
            ? substr($name, 0, 1) . '***'
            : substr($name, 0, 2) . str_repeat('*', max(3, $len - 3)) . substr($name, -1);

        return $maskedName . '@' . $domain;
    }
}
