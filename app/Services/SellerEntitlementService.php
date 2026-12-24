<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
class SellerEntitlementService {
    protected array $entitlementsCache = [];
    protected function alwaysVisibleWorkspaceModulesFor(User $user): array {
        $seller = $user->getEffectiveSeller();
        $hasStaffCapability = $seller?->canUseFeature('staff_management') || $seller?->isPremiumTier();
        if (!$hasStaffCapability) { return []; }
        if ($user->isSellerOwner()) { return ['team_messages', 'approvals']; }
        if ($user->isStaff()) {
            $modules = ['team_messages'];
            if ($user->isStaffManager()) { $modules[] = 'approvals'; }
            return $modules;
        }
        return [];
    }
    public function getSupportedStaffModules(): array {
        return ['overview', 'products', 'vouchers', 'analytics', '3d', 'orders', 'messages', 'reviews', 'shop_settings', 'hr', 'accounting', 'procurement', 'stock_requests'];
    }
    public function getRolePresetDefaults(): array {
        return [
            'shop_manager' => ['overview', 'products', 'vouchers', 'analytics', '3d', 'orders', 'messages', 'reviews', 'shop_settings', 'hr', 'accounting', 'procurement', 'stock_requests'],
            'accountant' => ['overview', 'analytics', 'hr', 'accounting'],
            'hr' => ['overview', 'hr'],
            'stock_clerk' => ['overview', 'products', 'orders', 'procurement', 'stock_requests'],
            'customer_support' => ['overview', 'orders', 'messages', 'reviews'],
            'driver' => ['overview'],
            'custom' => [],
        ];
    }
    public function getEntitlementsFor(?User $user): ?array {
        if (!$user) { return null; }
        $seller = $user->getEffectiveSeller();
        $cacheKey = implode('|', [
            $user->id,
            $user->role ?? '',
            $user->artisan_status ?? '',
            $user->premium_tier ?? '',
            $user->pending_downgrade_tier ?? '',
            $user->subscription_expires_at?->getTimestamp() ?? '',
            $user->trial_ends_at?->getTimestamp() ?? '',
            $user->staff_plan_suspended_at?->getTimestamp() ?? '',
            $user->suspended_at?->getTimestamp() ?? '',
            $user->updated_at?->getTimestamp() ?? '',
            is_array($user->modules_enabled) ? json_encode($user->modules_enabled) : (string) $user->modules_enabled,
            is_array($user->staff_module_permissions) ? json_encode($user->staff_module_permissions) : (string) $user->staff_module_permissions,
            $seller?->id ?? '',
            $seller?->premium_tier ?? '',
            $seller?->pending_downgrade_tier ?? '',
            $seller?->subscription_expires_at?->getTimestamp() ?? '',
            $seller?->trial_ends_at?->getTimestamp() ?? '',
            $seller?->updated_at?->getTimestamp() ?? '',
            is_array($seller?->modules_enabled) ? json_encode($seller->modules_enabled) : (string) ($seller?->modules_enabled ?? ''),
        ]);
        if (array_key_exists($cacheKey, $this->entitlementsCache)) { return $this->entitlementsCache[$cacheKey]; }
        if (!$seller || !$seller->canAccessSellerOwnerRoutes()) { return $this->entitlementsCache[$cacheKey] = null; }
        $ownerEntitlements = $this->buildOwnerEntitlements($seller);
        $visibleModules = $ownerEntitlements['visibleModules'];
        if ($user->isStaff()) {
            if (!$user->isWorkspaceAccessEnabled()) { return $this->entitlementsCache[$cacheKey] = null; }
            $grantedModules = $this->getGrantedStaffModules($user);
            $visibleModules = array_values(array_filter(
                $ownerEntitlements['visibleModules'],
                fn (string $module) => in_array($module, $grantedModules, true)
            ));
        }
        $visibleModules = array_values(array_unique([...$visibleModules, ...$this->alwaysVisibleWorkspaceModulesFor($user)]));
        $canManageModuleSettings = $user->isSellerOwner() && $ownerEntitlements['showGear'];
        $canManageSubscription = $user->isSellerOwner();
        $defaultRouteName = $user->isStaff()
            ? 'staff.dashboard'
            : $this->getFirstAccessibleRouteNameFromModules($visibleModules);
        $canEditModules = collect($visibleModules)->mapWithKeys(fn (string $module) => [$module => $user->isSellerOwner() || $user->canEditSellerModule($module)])->all();
        $effectiveTier = $seller->getEffectivePremiumTier();
        $tierKey = $this->normalizeTierKey($effectiveTier);
        $result = [
            'sellerOwnerId' => $seller->id,
            'sellerOwnerName' => $seller->shop_name ?: $seller->name,
            'tierKey' => $tierKey,
            'tierLabel' => $seller->getSellerTierLabel(),
            'isPremium' => in_array($tierKey, ['premium', 'super_premium'], true),
            'canUseInHouseDispatch' => $seller->canUseInHouseDispatch(),
            'canPrintAnalyticsReport' => $seller->canPrintAnalyticsReport(),
            'canExportAnalytics' => true,
            'visibleModules' => $visibleModules,
            'canEditModules' => $canEditModules,
            'toggleableModules' => $canManageModuleSettings ? $ownerEntitlements['toggleableModules'] : [],
            'enabledToggleableModules' => $canManageModuleSettings ? $ownerEntitlements['enabledToggleableModules'] : [],
            'showGear' => $canManageModuleSettings,
            'allModulesUnlocked' => $user->isSellerOwner() ? $ownerEntitlements['allModulesUnlocked'] : false,
            'canAccessWorkspace' => !empty($visibleModules),
            'canAccessOverview' => in_array('overview', $visibleModules, true),
            'canManageSubscription' => $canManageSubscription,
            'canManageModuleSettings' => $canManageModuleSettings,
            'canManageStaffAccounts' => $user->canManageStaffAccounts(),
            'canViewPayrollData' => $this->containsAny($visibleModules, ['hr', 'accounting']),
            'showPlanPanel' => $user->isSellerOwner(),
            'rolePresetKey' => $user->isStaff() ? ($user->staff_role_preset_key ?: 'custom') : null,
            'staffUserLevel' => $user->isStaff() ? $user->getStaffUserLevel() : null,
            'actorType' => $user->isStaff() ? 'staff' : 'owner',
            'defaultRouteName' => $defaultRouteName,
        ];
        return $this->entitlementsCache[$cacheKey] = $result;
    }
    public function canAccessWorkspace(User $user): bool { return (bool) ($this->getEntitlementsFor($user)['canAccessWorkspace'] ?? false); }
    public function canAccessModule(User $user, string $module): bool {
        $entitlements = $this->getEntitlementsFor($user);
        return $entitlements
            ? in_array($module, $entitlements['visibleModules'], true)
            : false;
    }
    public function canManageModuleSettings(User $user): bool { return (bool) ($this->getEntitlementsFor($user)['canManageModuleSettings'] ?? false); }
    public function canManageSubscription(User $user): bool { return (bool) ($this->getEntitlementsFor($user)['canManageSubscription'] ?? false); }
    public function canViewPayrollData(User $user): bool { return (bool) ($this->getEntitlementsFor($user)['canViewPayrollData'] ?? false); }
    public function getFirstAccessibleRouteName(User $user): ?string { return $this->getEntitlementsFor($user)['defaultRouteName'] ?? null; }
    public function getSubscriptionPayload(?User $user): ?array {
        if (!$user) { return null; }
        $entitlements = $this->getEntitlementsFor($user);
        $seller = $user->getEffectiveSeller();
        if (!$entitlements || !$seller) { return null; }
        $expiresAt = $seller->subscription_expires_at;
        $cancelledAt = $seller->subscription_cancelled_at;
        $daysRemaining = $expiresAt ? max(0, (int) ceil(now()->diffInSeconds($expiresAt, false) / 86400)) : null;
        $tierCatalog = Cache::remember('subscription_tier_catalog_payload', 300, function () {
            $planService = app(\App\Services\SubscriptionPlanService::class);
            $tiers = ['free', 'premium', 'super_premium'];
            $defaultLimits = ['free' => 8, 'premium' => 25, 'super_premium' => 75];
            $defaultStaff = ['free' => 0, 'premium' => 3, 'super_premium' => 15];
            $defaultPrices = ['free' => 349.00, 'premium' => 699.00, 'super_premium' => 1299.00];
            $defaultBadges = ['free' => 'Foundational', 'premium' => 'Most Popular', 'super_premium' => 'Full Access'];
            $defaultDescriptions = [
                'free' => 'Essential catalog, orders, and shop operations for solo craft artisans.',
                'premium' => 'Add more shelf space and stronger operational tools for growing artisan shops.',
                'super_premium' => 'Unlock the complete seller suite, B2B wholesale access, and sponsored placements.',
            ];
            $catalog = [
                'tierLimits' => [],
                'tierStaffLimits' => [],
                'tierPrices' => [],
                'tierBadges' => [],
                'tierDescriptions' => [],
                'tierModules' => [],
                'tierFeatureLabels' => [],
                'tierCustomFeatures' => [],
                'tierFeatures' => [],
                'availablePlanModules' => array_values($planService->getAvailableModules()),
            ];
            foreach ($tiers as $t) {
                $catalog['tierLimits'][$t] = (int) \App\Facades\Settings::get("tier_{$t}_limit", $defaultLimits[$t]);
                $catalog['tierStaffLimits'][$t] = (int) \App\Facades\Settings::get("tier_{$t}_staff_limit", $defaultStaff[$t]);
                $catalog['tierPrices'][$t] = (float) \App\Facades\Settings::get("tier_{$t}_price", $defaultPrices[$t]);
                $catalog['tierBadges'][$t] = (string) \App\Facades\Settings::get("tier_{$t}_badge", $defaultBadges[$t]);
                $catalog['tierDescriptions'][$t] = (string) \App\Facades\Settings::get("tier_{$t}_description", $defaultDescriptions[$t]);
                $catalog['tierModules'][$t] = $planService->getTierModules($t);
                $catalog['tierFeatureLabels'][$t] = $planService->getTierFeatureLabels($t);
                $catalog['tierCustomFeatures'][$t] = $planService->getTierCustomFeatures($t);
                $catalog['tierFeatures'][$t] = $planService->getTierFeaturesList($t);
            }
            return $catalog;
        });
        return array_merge([
            'activeCount' => $seller->getActiveProductsCountMemo()
                ?? (isset($seller->products_count)
                    ? (int) $seller->products_count
                    : (int) Cache::remember(
                        "seller_{$seller->id}_active_products_count",
                        30,
                        fn () => $seller->products()->where('status', 'Active')->count()
                    )),
            'limit' => $seller->getActiveProductLimit(),
            'tierKey' => $entitlements['tierKey'],
            'tierLabel' => $entitlements['tierLabel'],
            'canManageSubscription' => $entitlements['canManageSubscription'],
            'showPlanPanel' => $entitlements['showPlanPanel'] ?? false,
            'canExportAnalytics' => true,
            'canPrintAnalyticsReport' => $seller->canPrintAnalyticsReport(),
            'canCustomizeModules' => $seller->canUseFeature('custom_modules'),
            'canRequestSponsorships' => $seller->canAccessSponsorships(),
            'canAccessSupplyHub' => $seller->canAccessSupplyHub(),
            'canAccessDiscounts' => $seller->canAccessDiscounts(),
            'canUseInHouseDispatch' => $seller->canUseInHouseDispatch(),
            'canUseMaterialRecipes' => $seller->canUseMaterialRecipes(),
            'canManageStaff' => $seller->canManageStaff(),
            'pendingDowngradeTier' => $seller->pending_downgrade_tier,
            'isOnTrial' => $seller->isOnTrial(),
            'trialEndsAt' => $seller->trial_ends_at?->toIso8601String(),
            'trialDaysRemaining' => $seller->getTrialDaysRemaining(),
            'subscriptionExpiresAt' => $expiresAt?->toIso8601String(),
            'subscriptionCancelledAt' => $cancelledAt?->toIso8601String(),
            'isCancelled' => $cancelledAt !== null,
            'daysRemaining' => $daysRemaining,
            'staffCount' => $seller->getActiveStaffCount(),
            'staffLimit' => $seller->getActiveStaffLimit(),
        ], $tierCatalog);
    }
    public function getGrantedStaffModules(User $staff): array {
        if ($staff->isDriver()) { return array_values(array_unique(['overview', ...$this->alwaysVisibleWorkspaceModulesFor($staff)])); }
        $granted = collect($this->getSupportedStaffModules())->mapWithKeys(fn (string $module) => [$module => false]);
        $presetKey = $staff->staff_role_preset_key ?: 'custom';
        $presetModules = $this->getRolePresetDefaults()[$presetKey] ?? [];
        foreach ($presetModules as $module) {
            if ($granted->has($module)) { $granted[$module] = true; }
        }
        foreach ($this->normalizeStaffPermissions($staff->staff_module_permissions) as $module => $allowed) {
            if ($granted->has($module)) { $granted[$module] = $allowed; }
        }
        $grantedModules = $granted->filter()->keys()->values()->all();
        $effectiveSeller = $staff->getEffectiveSeller();
        if ($effectiveSeller?->canAccessDiscounts() && in_array('products', $grantedModules, true)) { $grantedModules[] = 'discounts'; }
        return array_values(array_unique([...$grantedModules, ...$this->alwaysVisibleWorkspaceModulesFor($staff)]));
    }
    protected function buildOwnerEntitlements(User $seller): array {
        $standardModules = $seller->getStandardSellerModules();
        $canCustomizeModules = $seller->canUseFeature('custom_modules');
        $toggleableModules = $canCustomizeModules ? $seller->getToggleableSellerModules() : [];
        $enabledToggleableModules = $canCustomizeModules ? $seller->getEnabledToggleableSellerModules() : [];
        $visibleModules = $standardModules;
        if ($canCustomizeModules) {
            $visibleModules = [...$visibleModules, ...$enabledToggleableModules];
            if (in_array('procurement', $enabledToggleableModules, true)) { $visibleModules[] = 'stock_requests'; }
        }
        if ($seller->canManageStaff()) { $visibleModules[] = 'hr'; }
        if ($seller->canAccessSponsorships()) { $visibleModules[] = 'sponsorships'; }
        if ($seller->canAccessSupplyHub()) { $visibleModules[] = 'supply_hub'; }
        if ($seller->canAccessDiscounts()) { $visibleModules[] = 'discounts'; }
        if ($seller->isEliteTier()) { $visibleModules = array_merge($visibleModules, $seller->getAllSellerModules()); }
        return [
            'visibleModules' => array_values(array_unique($visibleModules)),
            'toggleableModules' => $toggleableModules,
            'enabledToggleableModules' => $enabledToggleableModules,
            'showGear' => $canCustomizeModules,
            'allModulesUnlocked' => $seller->isEliteTier(),
        ];
    }
    protected function normalizeStaffPermissions($storedPermissions): array {
        if (!is_array($storedPermissions)) { return []; }
        if (array_is_list($storedPermissions)) { return collect($storedPermissions)->filter(fn ($module) => is_string($module))->mapWithKeys(fn (string $module) => [$module => true])->all(); }
        return collect($storedPermissions)->filter(fn ($value, $module) => is_string($module))->mapWithKeys(fn ($value, $module) => [$module => User::normalizeStaffModuleAccessLevel($value) !== null])->all();
    }
    protected function normalizeTierKey(?string $tier): string {
        return match ($tier) {
            'premium' => 'premium',
            'super_premium' => 'super_premium',
            default => 'free',
        };
    }
    protected function getFirstAccessibleRouteNameFromModules(array $visibleModules): ?string {
        $routeMap = $this->moduleRouteMap();
        foreach ($this->preferredModuleOrder() as $module) {
            if (in_array($module, $visibleModules, true) && isset($routeMap[$module])) { return $routeMap[$module]; }
        }
        return null;
    }
    protected function preferredModuleOrder(): array {
        return ['overview', 'orders', 'products', 'analytics', 'reviews', 'shop_settings', 'hr', 'accounting', 'procurement', 'stock_requests', '3d', 'vouchers', 'sponsorships', 'messages', 'team_messages'];
    }
    protected function moduleRouteMap(): array {
        return [
            'overview' => 'dashboard',
            'orders' => 'orders.index',
            'products' => 'products.index',
            'analytics' => 'analytics.index',
            'reviews' => 'reviews.index',
            'shop_settings' => 'shop.settings',
            'hr' => 'hr.index',
            'accounting' => 'accounting.index',
            'procurement' => 'procurement.index',
            'stock_requests' => 'stock-requests.index',
            '3d' => '3d.index',
            'vouchers' => 'vouchers.index',
            'discounts' => 'discounts.index',
            'approvals' => 'seller.approvals.index',
            'sponsorships' => 'seller.sponsorships',
            'messages' => 'chat.index',
            'team_messages' => 'team-messages.index',
        ];
    }
    protected function containsAny(array $haystack, array $needles): bool { return !empty(array_intersect($haystack, $needles)); }
}
