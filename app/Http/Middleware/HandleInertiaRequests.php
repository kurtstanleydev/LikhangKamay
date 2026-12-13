<?php

namespace App\Http\Middleware;

use App\Support\NotificationPresenter;
use App\Services\SellerEntitlementService;
use App\Services\StaffAttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session; // <--- Import Session
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function handle(Request $request, \Closure $next)
    {
        $response = parent::handle($request, $next);

        if ($response instanceof \Symfony\Component\HttpFoundation\Response) {
            $existingCacheControl = (string) $response->headers->get('Cache-Control', '');
            $isExplicitPublicOrDownload = str_contains($existingCacheControl, 'public')
                || $response->headers->has('Content-Disposition');

            if (!$isExplicitPublicOrDownload) {
                if ($request->user() !== null || !$request->isMethod('GET')) {
                    $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');
                    $response->headers->set('Pragma', 'no-cache');
                    $response->headers->set('Expires', '0');
                } else {
                    $response->headers->set('Cache-Control', 'private, no-cache, must-revalidate');
                }
            }
        }

        return $response;
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $hasAcceptedCompliance = $user
            ? ($user->isArtisan() ? $user->hasAcceptedComplianceTerms('seller_terms') : true)
            : true;

        $userUnreadCounts = null;
        $getUserUnreadCounts = function () use ($user, &$userUnreadCounts): array {
            if (!$user) {
                return ['notifications' => 0, 'messages' => 0];
            }

            if ($userUnreadCounts !== null) {
                return $userUnreadCounts;
            }

            return $userUnreadCounts = rescue(function () use ($user) {
                $notifKey = "user_{$user->id}_unread_notif_count";
                $msgKey = "user_{$user->id}_unread_msg_count";
                $cached = Cache::many([$notifKey, $msgKey]);

                $toStore = [];
                $notifCount = $cached[$notifKey] ?? null;
                if ($notifCount === null) {
                    $notifCount = $user->getUnreadNotificationsQuery()->count();
                    $toStore[$notifKey] = $notifCount;
                }

                $msgCount = $cached[$msgKey] ?? null;
                if ($msgCount === null) {
                    $msgCount = \App\Models\Message::where('receiver_id', $user->id)
                        ->where('is_read', \App\Casts\PostgresCompatibleBoolean::dbVal(false))
                        ->count();
                    $toStore[$msgKey] = $msgCount;
                }

                if (!empty($toStore)) {
                    Cache::putMany($toStore, 10);
                }

                return [
                    'notifications' => (int) $notifCount,
                    'messages' => (int) $msgCount,
                ];
            }, ['notifications' => 0, 'messages' => 0], false);
        };

        $adminBadgeCounts = null;
        $getAdminBadgeCounts = function () use ($user, &$adminBadgeCounts): array {
            if (!$user || $user->role !== 'super_admin') {
                return ['artisans' => 0, 'compliance' => 0, 'disputes' => 0];
            }

            if ($adminBadgeCounts !== null) {
                return $adminBadgeCounts;
            }

            return $adminBadgeCounts = rescue(function () {
                $keys = [
                    'admin_pending_artisan_count',
                    'admin_pending_compliance_count',
                    'admin_active_disputes_count',
                ];
                $cached = Cache::many($keys);
                $toStore = [];

                $artisans = $cached['admin_pending_artisan_count'] ?? null;
                if ($artisans === null) {
                    $artisans = \App\Models\User::whereIn('role', ['artisan', 'supplier'])
                        ->where('artisan_status', 'pending')
                        ->whereNotNull('setup_completed_at')
                        ->count();
                    $toStore['admin_pending_artisan_count'] = $artisans;
                }

                $compliance = $cached['admin_pending_compliance_count'] ?? null;
                if ($compliance === null) {
                    $compliance = \App\Models\FlaggedContent::where('status', 'pending')->count()
                        + \App\Models\ReviewDispute::whereIn('status', ['pending', 'under_review'])->count();
                    $toStore['admin_pending_compliance_count'] = $compliance;
                }

                $disputes = $cached['admin_active_disputes_count'] ?? null;
                if ($disputes === null) {
                    $disputes = \App\Models\Dispute::where('status', 'escalated')->count();
                    $toStore['admin_active_disputes_count'] = $disputes;
                }

                if (!empty($toStore)) {
                    Cache::putMany($toStore, 15);
                }

                return [
                    'artisans' => (int) $artisans,
                    'compliance' => (int) $compliance,
                    'disputes' => (int) $disputes,
                ];
            }, ['artisans' => 0, 'compliance' => 0, 'disputes' => 0], false);
        };

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? array_merge(
                    $user->only([
                        'id', 'name', 'first_name', 'last_name', 'email', 'email_verified_at', 'role', 'staff_role_preset_key',
                        'shop_name', 'shop_slug', 'bio', 'avatar', 'avatar_url', 'banner_image', 'banner_image_url',
                        'artisan_status', 'artisan_rejection_reason', 'premium_tier', 'payout_method',
                        'payout_account_name', 'approved_at', 'artisan_welcomed',
                        'street_address', 'saved_address', 'barangay', 'city', 'region', 'zip_code', 'phone_number',
                        'is_vat_registered', 'tin',
                    ]),
                    [
                        'has_payout_account' => !empty($user->payout_account_number),
                        'has_business_permit' => !empty($user->business_permit),
                        'has_dti_registration' => !empty($user->dti_registration),
                        'has_valid_id' => !empty($user->valid_id),
                        'has_tin_id' => !empty($user->tin_id),
                        'kyc_liveness_verified_at' => $user->kyc_liveness_verified_at?->toIso8601String(),
                        'kyc_selfie_url' => $user->kyc_selfie_path ? \App\Services\StorageUrl::url($user->kyc_selfie_path) : null,
                        'effective_premium_tier' => $user->isArtisan() ? $user->getEffectivePremiumTier() : ($user->premium_tier ?? 'free'),
                        'is_on_trial' => $user->isArtisan() ? $user->isOnTrial() : false,
                        'trial_ends_at' => $user->isArtisan() ? $user->trial_ends_at?->toIso8601String() : null,
                        'trial_days_remaining' => $user->isArtisan() ? $user->getTrialDaysRemaining() : 0,
                    ]
                ) : null,
                'isStaff' => $user?->isStaff() ?? false,
                'effectiveSellerId' => $user?->getEffectiveSellerId(),
                'requiresPasswordChange' => $user?->requiresStaffPasswordChange() ?? false,
                'requiresCheckoutFaceCheck' => $user?->requiresCheckoutFaceVerification() ?? false,
                'hasAcceptedCompliance' => $hasAcceptedCompliance,
            ],
            'sellerCompliancePolicies' => fn () => ($user && $user->isArtisan() && !$hasAcceptedCompliance)
                ? app(\App\Services\PolicyService::class)->getSerializedActivePolicies([
                    \App\Models\PlatformPolicy::TYPE_SELLER_AGREEMENT,
                    \App\Models\PlatformPolicy::TYPE_SELLER_PRIVACY,
                ])
                : null,

            // Declarative targeted revision schemas (scoped strictly to approval/admin review routes)
            'revisionSchemas' => fn () => ($user && ($request->is('approvals*') || $request->is('seller/approvals*') || $request->is('admin*')))
                ? \App\Support\RevisionSchemaRegistry::allSchemas()
                : null,
            
            // Lazy load subscription and sidebar to reduce DB overhead
            // Evaluate core metadata on initial visit for test compatibility
            'sellerSubscription' => fn () => $user ? app(SellerEntitlementService::class)->getSubscriptionPayload($user) : null,
            'sellerSidebar' => fn () => $user ? $user->getSellerSidebarEntitlements() : null,
            'attendance' => fn () => ($user && $user->isStaff()) ? rescue(fn () => app(StaffAttendanceService::class)->buildLogoutContext($user), null, false) : null,
            
            // Cart count from session - lightweight but still good to keep accessible
            'cartCount' => fn () => (int) array_sum(array_column(Session::get('cart', []), 'qty')),
            
            // LAZY LOADED: Notifications list (only loaded when requested/dropdown is opened)
            'notifications' => Inertia::lazy(fn () => $user ? rescue(fn () => NotificationPresenter::presentCollection($user->getNotificationsQuery()->latest()->take(10)->get(), $user), [], false) : []),
            'hasMoreNotifications' => Inertia::lazy(fn () => $user ? rescue(fn () => $user->getNotificationsQuery()->count() > 10, false, false) : false),
            
            // Shared counts evaluated on initial page load (coalesced into single cache lookups per actor)
            'unreadNotificationCount' => fn () => $getUserUnreadCounts()['notifications'],
            'unreadMessageCount' => fn () => $getUserUnreadCounts()['messages'],
            'pendingArtisanCount' => fn () => $getAdminBadgeCounts()['artisans'],
            'pendingComplianceCount' => fn () => $getAdminBadgeCounts()['compliance'],
            'activeDisputesCount' => fn () => $getAdminBadgeCounts()['disputes'],
            'pendingApprovalsCount' => fn () => $user ? rescue(function () use ($user) {
                $seller = $user->getEffectiveSeller();
                if (!$seller || !$seller->isArtisan()) {
                    return 0;
                }
                if (!$seller->canManageStaff() && !$seller->isPremiumTier()) {
                    return 0;
                }
                if ($user->isStaff() && !$user->isStaffManager()) {
                    return 0;
                }
                $cacheKey = $user->isSellerOwner()
                    ? "seller_{$seller->id}_pending_approvals_count"
                    : "seller_{$seller->id}_manager_pending_approvals_count";
                return Cache::remember($cacheKey, 15, fn () => app(\App\Services\OwnerApprovalService::class)->getPendingCount($seller, $user));
            }, 0, false) : 0,
            
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'status' => fn () => $request->session()->get('status'),
            ],
            
            // Platform branding via Settings Facade (Cached)
            'platform' => [
                'name' => \App\Facades\Settings::get('platform_name', 'LikhangKamay'),
                'logo' => \App\Services\StorageUrl::url(\App\Facades\Settings::get('platform_logo'), '/images/logo.png'),
                'favicon' => \App\Services\StorageUrl::url(\App\Facades\Settings::get('favicon'), '/favicon.ico'),
                'primaryColor' => \App\Facades\Settings::get('primary_color', '#8B4513'),
                'seo' => \App\Facades\Settings::get('seo_metadata', [
                    'title' => 'LikhangKamay | Artisan Marketplace',
                    'description' => 'A premium marketplace for Filipino artisans and handmade crafts.',
                    'keywords' => 'artisan, handmade, crafts, philippines, marketplace',
                ]),
                'contact' => \App\Facades\Settings::get('contact_info', [
                    'email' => 'likhangkamaybusiness@gmail.com',
                    'phone' => '',
                    'address' => '',
                ]),
                'socials' => \App\Facades\Settings::get('social_links', [
                    'facebook' => '',
                    'instagram' => '',
                    'twitter' => '',
                ]),
            ],
        ];
    }
}
