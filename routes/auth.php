<?php
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\StaffSecurityController;
use App\Http\Controllers\Auth\VerifyEmailCodeController;
use Illuminate\Support\Facades\Route;
Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1');
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:3,1')->name('password.email');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});
Route::middleware(['auth', 'staff.security'])->group(function () {
    Route::get('staff', [StaffSecurityController::class, 'home'])->name('staff.home');
    Route::get('staff/logout', [StaffSecurityController::class, 'confirmLogout'])->name('staff.logout.confirm');
    Route::post('staff/logout', [AuthenticatedSessionController::class, 'destroyStaff'])->name('staff.logout');
    Route::post('staff/logout/direct', [AuthenticatedSessionController::class, 'destroy'])->name('staff.logout.direct');
    Route::get('staff/password', [StaffSecurityController::class, 'editPassword'])->name('staff.password.edit');
    Route::put('staff/password', [StaffSecurityController::class, 'updatePassword'])->name('staff.password.update');
    Route::get('staff/attendance/resume', [StaffSecurityController::class, 'showResumePrompt'])->name('staff.attendance.resume-prompt');
    Route::post('staff/attendance/resume', [StaffSecurityController::class, 'resumeAttendance'])->name('staff.attendance.resume');
    Route::post('staff/attendance/otp', [StaffSecurityController::class, 'requestOtp'])->name('staff.attendance.otp');
    Route::post('staff/attendance/break', [StaffSecurityController::class, 'pauseAttendance'])->name('staff.attendance.break');
    Route::post('staff/attendance/heartbeat', [StaffSecurityController::class, 'heartbeat'])->middleware('throttle:60,1')->name('staff.attendance.heartbeat');
    Route::get('verify-email', EmailVerificationPromptController::class)->name('verification.notice');
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])->middleware('throttle:6,1')->name('verification.send');
    Route::post('verify-email/code', [VerifyEmailCodeController::class, 'store'])->middleware('throttle:10,1')->name('verification.code');
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:5,1');
    Route::post('confirm-password-ajax', function (\Illuminate\Http\Request $request) {
        if (! \Illuminate\Support\Facades\Hash::check($request->password, $request->user()->password)) { return response()->json(['valid' => false, 'message' => __('auth.password')], 422); }
        return response()->json(['valid' => true]);
    })->middleware('throttle:5,1')->name('password.confirm.ajax');
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
