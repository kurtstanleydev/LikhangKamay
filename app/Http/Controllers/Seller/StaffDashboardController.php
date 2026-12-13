<?php

namespace App\Http\Controllers\Seller;

use App\Casts\PostgresCompatibleBoolean;
use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Http\Controllers\Controller;
use App\Models\TeamMessage;
use App\Models\User;
use App\Services\HR\StaffHubPayloadService;
use App\Services\StaffAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffDashboardController extends Controller
{
    use InteractsWithSellerContext;

    public function __construct(
        private readonly StaffHubPayloadService $hubPayloadService
    ) {}

    public function index(Request $request, StaffAttendanceService $attendanceService): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403, 'Staff access only.');

        if (!$user->canAccessSellerWorkspace()) {
            return redirect()->route('staff.home');
        }

        $seller = $user->getEffectiveSeller();
        if (!$seller || !$seller->canAccessSellerOwnerRoutes()) {
            return redirect()->route('staff.home');
        }

        if (!$seller->hasActiveSubscription()) {
            return redirect()->route('staff.subscription.locked');
        }

        $hasOpenSession = rescue(fn () => $attendanceService->getOpenSession($user) !== null, false, false);
        if ($this->isDriverStaff($user) && $hasOpenSession) {
            return redirect()->route('staff.deliveries');
        }

        $visibleModules = $user->getSellerEntitlements()['visibleModules'] ?? [];
        $unreadTeamMessages = TeamMessage::query()
            ->where('seller_owner_id', $seller->id)
            ->where('receiver_id', $user->id)
            ->where('is_read', PostgresCompatibleBoolean::dbVal(false))
            ->count();

        return Inertia::render('Staff/Dashboard', [
            'hub' => $this->hubPayloadService->buildHubPayload($user, $seller, $visibleModules, $unreadTeamMessages),
        ]);
    }

    public function subscriptionLocked(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403, 'Staff access only.');

        $seller = $user->sellerOwner;
        if ($seller && $seller->hasActiveSubscription()) {
            return redirect()->route('staff.dashboard');
        }

        return Inertia::render('Staff/Holding', [
            'staffAccount' => [
                'name' => $user->name,
                'email' => $user->email,
                'role_preset_key' => $user->staff_role_preset_key,
                'workspace_access_enabled' => false,
                'plan_workspace_suspended' => true,
                'owner_subscription_inactive' => true,
            ],
            'sellerOwner' => [
                'id' => $user->getEffectiveSellerId(),
                'name' => $seller?->shop_name ?? $seller?->name ?? 'Workshop',
                'owner_name' => $seller?->name ?? 'Shop Owner',
                'subscription_inactive' => true,
            ],
        ]);
    }

    private function isDriverStaff(User $user): bool
    {
        if ($user->staff_role_preset_key === 'driver') {
            return true;
        }

        $role = (string) ($user->employee?->role ?? '');
        if (in_array($role, ['Logistics & Driver', 'Logistics / Driver', 'Driver', 'Courier', 'Rider'], true)) {
            return true;
        }

        $lower = strtolower($role);

        return $role !== '' && (str_contains($lower, 'driver') || str_contains($lower, 'logistics'));
    }
}
