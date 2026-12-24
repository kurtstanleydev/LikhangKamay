<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class EnsureStaffSecurityGate {
    protected array $verificationRoutes = [
        'verification.notice', 'verification.code', 'verification.send', 'staff.attendance.resume-prompt', 'staff.attendance.resume',
        'staff.attendance.otp', 'staff.attendance.break', 'staff.attendance.heartbeat', 'staff.logout.direct', 'logout',
    ];
    protected array $passwordChangeRoutes = [
        'staff.password.edit', 'staff.password.update', 'staff.attendance.resume-prompt', 'staff.attendance.resume', 'staff.attendance.otp',
        'staff.attendance.break', 'staff.attendance.heartbeat', 'staff.logout.direct', 'logout',
    ];
    protected array $holdingRoutes = [
        'staff.home', 'staff.subscription.locked', 'staff.attendance.resume-prompt', 'staff.attendance.resume', 'staff.attendance.otp',
        'staff.attendance.break', 'staff.attendance.heartbeat', 'staff.logout.direct', 'staff.logout.confirm', 'staff.logout', 'logout',
    ];
    protected array $completedRoutePrefixes = [
        'staff.dashboard', 'staff.subscription.locked', 'staff.deliveries', 'deliveries.', 'team-messages.', 'profile.', 'notifications.',
        'chat.', 'orders.', 'analytics.', 'products.', 'discounts.', 'vouchers.', '3d.', 'shop.settings', 'reviews.', 'hr.', 'procurement.',
        'supplies.', 'stock-requests.', 'accounting.', 'audit-log.', 'seller.approvals.', 'seller.pos.', 'api.global-search',
    ];
    public function handle(Request $request, Closure $next): Response {
        $user = $request->user();
        if (!$user || !$user->isStaff()) { return $next($request); }
        $routeName = $request->route()?->getName();
        if (!$user->hasVerifiedEmail()) {
            if (in_array($routeName, $this->verificationRoutes, true)) { return $next($request); }
            return redirect()->route('verification.notice');
        }
        if ($user->requiresStaffPasswordChange()) {
            if (in_array($routeName, $this->passwordChangeRoutes, true)) { return $next($request); }
            return redirect()->route('staff.password.edit');
        }
        if ($this->isCompletedRouteAllowed($routeName)) { return $next($request); }
        return redirect()->route('staff.home');
    }
    protected function isCompletedRouteAllowed(?string $routeName): bool {
        if (!$routeName) { return false; }
        if (
            $routeName === 'dashboard'
            || $routeName === 'staff.dashboard'
            || in_array($routeName, $this->holdingRoutes, true)
        ) {
            return true;
        }
        foreach ($this->completedRoutePrefixes as $prefix) {
            if (str_starts_with($routeName, $prefix)) { return true; }
        }
        return false;
    }
}
