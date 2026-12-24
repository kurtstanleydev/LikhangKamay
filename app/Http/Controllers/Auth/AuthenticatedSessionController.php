<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuthRedirectService;
use App\Services\StaffAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
class AuthenticatedSessionController extends Controller {
    public function create(Request $request): Response {
        $this->rememberSafePreviousUrl($request);
        return Inertia::render('Auth/Login', ['canResetPassword' => Route::has('password.request'), 'status' => session('status')]);
    }
    public function store(LoginRequest $request, AuthRedirectService $authRedirectService): RedirectResponse {
        $request->authenticate();
        $request->session()->regenerate();
        $user = $request->user();
        if ($user) { $user->update(['current_session_id' => $request->session()->getId()]); }
        return $authRedirectService->redirectAfterLogin($user);
    }
    public function destroyStaff(Request $request, StaffAttendanceService $attendanceService): RedirectResponse {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403, 'Staff access only.');
        $validated = $request->validate([
            'action' => ['required', 'in:pause,clock_out'],
            'early_departure_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $attendanceService->closeOpenSession($user, $validated['action'] === 'pause' ? StaffAttendanceService::MODE_PAUSED : StaffAttendanceService::MODE_CLOCKED_OUT, $validated['early_departure_reason'] ?? null);
        return $this->performLogout($request);
    }
    public function destroy(Request $request): RedirectResponse {
        $user = $request->user();
        if (
            $user?->isStaff()
            && $user->canAccessSellerWorkspace()
            && $user->hasCompletedStaffSecurityGate()
            && $request->route()?->getName() !== 'staff.logout.direct'
        ) {
            $request->session()->put('staff.logout.intent', true);
            return redirect()->route('staff.logout.confirm');
        }
        return $this->performLogout($request);
    }
    private function performLogout(Request $request): RedirectResponse {
        $cart = $request->session()->get('cart', []);
        Auth::guard('web')->logout();
        $request->session()->forget(['social_auth', 'social_auth_role', 'social_auth_remember', 'staff.logout.intent']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if (!empty($cart)) { $request->session()->put('cart', $cart); }
        return redirect('/');
    }
    private function rememberSafePreviousUrl(Request $request): void {
        if ($request->session()->has('url.intended')) { return; }
        $referer = $request->headers->get('referer');
        if (!is_string($referer) || $referer === '') { return; }
        $refererParts = parse_url($referer);
        if (!is_array($refererParts)) { return; }
        $currentOrigin = sprintf('%s://%s', $request->getScheme(), $request->getHttpHost());
        $refererOrigin = isset($refererParts['scheme'], $refererParts['host'])
            ? sprintf(
                '%s://%s%s',
                $refererParts['scheme'],
                $refererParts['host'],
                isset($refererParts['port']) ? ':' . $refererParts['port'] : ''
            )
            : null;
        if ($refererOrigin !== $currentOrigin) { return; }
        $refererPath = $refererParts['path'] ?? '/';
        if ($refererPath === $request->getPathInfo()) { return; }
        $blockedPrefixes = ['/login', '/register', '/forgot-password', '/reset-password', '/auth/', '/verify-email', '/confirm-password', '/logout'];
        foreach ($blockedPrefixes as $prefix) {
            if (Str::startsWith($refererPath, $prefix)) { return; }
        }
        $intendedUrl = $refererPath;
        if (!empty($refererParts['query'])) { $intendedUrl .= '?' . $refererParts['query']; }
        $request->session()->put('url.intended', $intendedUrl);
    }
}
