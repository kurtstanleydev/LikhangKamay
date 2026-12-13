<?php

namespace App\Models\Traits;

use App\Services\SellerEntitlementService;
use App\Models\UserAddress;
use App\Support\StructuredAddress;
use Illuminate\Support\Str;
use App\Models\User;

/**
 * @property array|null $modules_enabled
 * @property \Illuminate\Support\Carbon|null $subscription_expires_at
 * @property \Illuminate\Support\Carbon|null $subscription_cancelled_at
 * @property string|null $pending_downgrade_tier
 * @property-read string|null $formatted_primary_address
 * 
 * @mixin User
 * @mixin \App\Models\Traits\ManagesStaffAccountFlags
 */
trait HasArtisanSubscriptions
{
    public function isPendingApproval(): bool
    {
        return $this->isArtisan() && $this->artisan_status === 'pending' && $this->setup_completed_at !== null;
    }

    public function isApproved(): bool
    {
        return $this->artisan_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->artisan_status === 'rejected';
    }

    /** @var array<string, bool> */
    protected array $complianceTermsMemo = [];

    protected ?int $activeStaffCountMemo = null;

    protected ?int $activeProductsCountMemo = null;

    public function setActiveProductsCountMemo(int $count): void
    {
        $this->activeProductsCountMemo = $count;
    }

    public function getActiveProductsCountMemo(): ?int
    {
        return $this->activeProductsCountMemo;
    }

    public function hasAcceptedComplianceTerms(string $type = 'seller_terms'): bool
    {
        if (array_key_exists($type, $this->complianceTermsMemo)) {
            return $this->complianceTermsMemo[$type];
        }

        return $this->complianceTermsMemo[$type] = (bool) rescue(
            fn () => \Illuminate\Support\Facades\Cache::remember(
                "user_{$this->id}_compliance_{$type}",
                120,
                fn () => $this->complianceAgreements()->where('document_type', $type)->exists()
            ),
            false
        );
    }

    public function getActiveStaffCount(): int
    {
        if ($this->activeStaffCountMemo !== null) {
            return $this->activeStaffCountMemo;
        }

        if (isset($this->staff_members_count)) {
            return $this->activeStaffCountMemo = (int) $this->staff_members_count;
        }

        return $this->activeStaffCountMemo = (int) \Illuminate\Support\Facades\Cache::remember(
            "seller_{$this->id}_staff_count",
            30,
            fn () => $this->staffMembers()->count()
        );
    }

    public function canAccessDashboard(): bool
    {
        if ($this->isStaff()) {
            return $this->canAccessSellerModule('overview');
        }

        return $this->isArtisan() && $this->isApproved() && $this->setup_completed_at !== null;
    }

    public function canAccessSellerOwnerRoutes(): bool
    {
        return $this->isArtisan()
            && ($this->setup_completed_at !== null || $this->isApproved())
            && !$this->isPendingApproval()
            && !$this->isRejected();
    }

    // ========== PREMIUM TIER HELPERS ==========

    public function isOnTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    public function hasSubscriptionHistory(): bool
    {
        return rescue(fn () => \App\Models\SubscriptionTransaction::where('user_id', $this->id)->where('status', 'paid')->exists(), false);
    }

    public function getTrialDaysRemaining(): int
    {
        if (!$this->isOnTrial()) {
            return 0;
        }

        return max(0, (int) ceil(now()->diffInSeconds($this->trial_ends_at, false) / 86400));
    }

    public function getEffectivePremiumTier(): string
    {
        if ($this->subscription_expires_at !== null && $this->subscription_expires_at->isPast()) {
            return $this->pending_downgrade_tier ?? 'free';
        }

        return $this->premium_tier ?? 'free';
    }

    /**
     * Enforce graceful downgrade on-the-fly if artisan subscription has expired.
     */
    public function enforceSubscriptionExpirationIfDue(): bool
    {
        if (
            $this->isArtisan()
            && $this->subscription_expires_at !== null
            && $this->subscription_expires_at->isPast()
            && in_array($this->premium_tier, ['premium', 'super_premium'], true)
        ) {
            try {
                $targetTier = $this->pending_downgrade_tier ?? 'free';
                if (!in_array($targetTier, ['free', 'premium'], true) || $targetTier === $this->premium_tier) {
                    $targetTier = 'free';
                }

                $downgradeAction = app(\App\Actions\Seller\Subscription\DowngradeSubscription::class);
                $fallbackUrl = rescue(fn() => request()?->url(), null) ?: route('dashboard');

                $downgradeAction->execute(
                    $this,
                    $targetTier,
                    null,
                    $fallbackUrl
                );

                $this->refresh();
                return true;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Failed JIT subscription downgrade for artisan {$this->id}: " . $e->getMessage(), [
                    'exception' => $e,
                ]);
            }
        }

        return false;
    }

    public function isSubscriptionExpired(): bool
    {
        return $this->subscription_expires_at !== null && $this->subscription_expires_at->isPast();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->isOnTrial() || ($this->subscription_expires_at !== null && $this->subscription_expires_at->isFuture());
    }

    public function scopeActiveSubscription($query)
    {
        return $query->where(function ($q) {
            $q->where('subscription_expires_at', '>', now())
              ->orWhere('trial_ends_at', '>', now());
        });
    }

    public function getActiveProductLimit(): int
    {
        return match($this->getEffectivePremiumTier()) {
            'super_premium' => (int) \App\Facades\Settings::get('tier_super_premium_limit', 75),
            'premium' => (int) \App\Facades\Settings::get('tier_premium_limit', 25),
            default => (int) \App\Facades\Settings::get('tier_free_limit', 8),
        };
    }

    public function canAddMoreProducts(): bool
    {
        $activeCount = $this->products()->where('status', 'Active')->count();
        return $activeCount < $this->getActiveProductLimit();
    }

    public function getActiveStaffLimit(): int
    {
        return match($this->getEffectivePremiumTier()) {
            'super_premium' => (int) \App\Facades\Settings::get('tier_super_premium_staff_limit', 15),
            'premium' => (int) \App\Facades\Settings::get('tier_premium_staff_limit', 3),
            default => (int) \App\Facades\Settings::get('tier_free_staff_limit', 0),
        };
    }

    public function canAddMoreStaff(): bool
    {
        if (!$this->canManageStaff()) {
            return false;
        }

        return $this->getActiveStaffCount() < $this->getActiveStaffLimit();
    }

    public function canUseFeature(string $featureKey): bool
    {
        return app(\App\Services\SubscriptionPlanService::class)->isFeatureEnabledForUser($this, $featureKey);
    }

    public function canAccessSupplyHub(): bool
    {
        if ($this->isSupplier()) {
            return true;
        }

        return $this->canUseFeature('b2b_supply_hub');
    }

    public function canUseInHouseDispatch(): bool
    {
        return $this->canUseFeature('in_house_dispatch');
    }

    public function canAccessDiscounts(): bool
    {
        return $this->canUseFeature('discounts');
    }

    public function getActiveVoucherLimit(): ?int
    {
        if ($this->isEliteTier()) {
            return null;
        }

        return (int) \App\Facades\Settings::get('tier_standard_voucher_limit', 3);
    }

    public function getActiveVoucherCount(): int
    {
        return (int) rescue(fn () => \App\Models\Voucher::where('shop_id', $this->id)
            ->where('is_active', \Illuminate\Support\Facades\DB::raw('true'))
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })
            ->count(), 0);
    }

    public function canCreateMoreVouchers(): bool
    {
        $limit = $this->getActiveVoucherLimit();
        if ($limit === null) {
            return true;
        }

        return $this->getActiveVoucherCount() < $limit;
    }

    public function canUseMaterialRecipes(): bool
    {
        return $this->canUseFeature('material_recipes');
    }

    public function canExportAnalytics(): bool
    {
        return true;
    }

    public function canPrintAnalyticsReport(): bool
    {
        return $this->canUseFeature('analytics_export');
    }

    public function canAccessSponsorships(): bool
    {
        return $this->canUseFeature('sponsorships');
    }

    public function canManageStaff(): bool
    {
        return $this->canUseFeature('staff_management');
    }

    public function isPremiumTier(): bool
    {
        return in_array($this->getEffectivePremiumTier(), ['premium', 'super_premium'], true);
    }

    public function isEliteTier(): bool
    {
        return $this->getEffectivePremiumTier() === 'super_premium';
    }

    public function getSellerTierLabel(): string
    {
        return match($this->getEffectivePremiumTier()) {
            'super_premium' => 'Elite',
            'premium' => 'Premium',
            default => 'Basic',
        };
    }

    /**
     * Standard modules available to every seller tier.
     *
     * @return array<int, string>
     */
    public function getStandardSellerModules(): array
    {
        return [
            'overview',
            'products',
            'vouchers',
            'analytics',
            '3d',
            'orders',
            'messages',
            'reviews',
            'shop_settings',
        ];
    }

    /**
     * Toggleable modules that can be managed from module settings.
     *
     * @return array<int, string>
     */
    public function getToggleableSellerModules(): array
    {
        return ['hr', 'accounting', 'procurement'];
    }

    /**
     * All known seller modules in the current system.
     *
     * @return array<int, string>
     */
    public function getAllSellerModules(): array
    {
        return [
            ...$this->getStandardSellerModules(),
            'sponsorships',
            'hr',
            'accounting',
            'procurement',
            'stock_requests',
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function getNormalizedModuleToggles(): array
    {
        $saved = is_array($this->modules_enabled) ? $this->modules_enabled : [];

        return [
            'hr' => (bool) ($saved['hr'] ?? false),
            'accounting' => (bool) ($saved['accounting'] ?? false),
            // Procurement remains always enabled due inventory dependencies.
            'procurement' => true,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function getEnabledToggleableSellerModules(): array
    {
        if (!$this->isPremiumTier()) {
            return [];
        }

        if ($this->isEliteTier()) {
            return $this->getToggleableSellerModules();
        }

        return collect($this->getNormalizedModuleToggles())
            ->filter()
            ->keys()
            ->values()
            ->all();
    }

    public function canAccessSellerModule(string $module): bool
    {
        return app(SellerEntitlementService::class)->canAccessModule($this, $module);
    }

    public function canEditSellerModule(string $module): bool
    {
        if ($this->isSellerOwner()) {
            return true;
        }

        if (!$this->isWorkspaceAccessEnabled()) {
            return false;
        }

        return in_array($module, app(SellerEntitlementService::class)->getGrantedStaffModules($this), true)
            && $this->getStaffModuleAccessLevel($module) === User::STAFF_ACCESS_PERMISSION_CAN_EDIT;
    }

    public function canAccessSellerWorkspace(): bool
    {
        return app(SellerEntitlementService::class)->canAccessWorkspace($this);
    }

    public function canManageSellerModuleSettings(): bool
    {
        return app(SellerEntitlementService::class)->canManageModuleSettings($this);
    }

    public function canManageSellerSubscription(): bool
    {
        return app(SellerEntitlementService::class)->canManageSubscription($this);
    }

    public function canViewSellerPayrollData(): bool
    {
        return app(SellerEntitlementService::class)->canViewPayrollData($this);
    }

    public function canManageStaffAccounts(): bool
    {
        return $this->canUpdateStaffAccounts();
    }

    public function canUpdateStaffAccounts(): bool
    {
        if ($this->isSellerOwner()) {
            return true;
        }

        if (!$this->isWorkspaceAccessEnabled()) {
            return false;
        }

        return in_array('hr', app(SellerEntitlementService::class)->getGrantedStaffModules($this), true)
            && $this->getStaffModuleAccessLevel('hr') === User::STAFF_ACCESS_PERMISSION_CAN_EDIT;
    }

    public function canCreateStaffAccounts(): bool
    {
        return $this->canUpdateStaffAccounts();
    }

    public function canDeleteStaffAccounts(): bool
    {
        return $this->canCreateStaffAccounts();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSellerEntitlements(): ?array
    {
        return app(SellerEntitlementService::class)->getEntitlementsFor($this);
    }

    public function getFirstAccessibleSellerRouteName(): ?string
    {
        return app(SellerEntitlementService::class)->getFirstAccessibleRouteName($this);
    }

    public function getDefaultAddress(): ?UserAddress
    {
        if ($this->relationLoaded('addresses')) {
            $addresses = $this->getRelation('addresses');

            return $addresses->firstWhere('is_default', true)
                ?? $addresses->sortByDesc('id')->first();
        }

        return $this->addresses()
            ->orderByDesc('is_default')
            ->latest('id')
            ->first();
    }

    public function getPreferredCourierPickupAddress(): ?string
    {
        /** @var UserAddress|null $defaultAddress */
        $defaultAddress = $this->getDefaultAddress();
        $address = trim((string) ($defaultAddress?->full_address ?? ''));

        if ($address === '' && $defaultAddress) {
            $address = StructuredAddress::formatPhilippineAddress([
                'street_address' => $defaultAddress->street_address,
                'barangay' => $defaultAddress->barangay,
                'city' => $defaultAddress->city,
                'region' => $defaultAddress->region,
                'postal_code' => $defaultAddress->postal_code,
            ]);
        }

        if ($address !== '') {
            return $address;
        }

        $primaryParts = StructuredAddress::formatPhilippineAddress([
            'street_address' => $this->street_address,
            'barangay' => $this->barangay,
            'city' => $this->city,
            'region' => $this->region,
            'postal_code' => $this->zip_code,
        ]);

        return $primaryParts !== '' ? $primaryParts : null;
    }

    /**
     * @return array<int, string>
     */
    public function getCourierPickupAddressCandidates(): array
    {
        /** @var UserAddress|null $defaultAddress */
        $defaultAddress = $this->getDefaultAddress();
        $candidates = [];
        /** @var array<string, bool> $seen */
        $seen = [];

        $pushCandidate = function (array $parts) use (&$candidates, &$seen): void {
            $normalizedParts = [];

            foreach ($parts as $part) {
                $value = trim((string) $part);
                if ($value === '') {
                    continue;
                }

                $normalizedParts[] = $value;
            }

            if (empty($normalizedParts)) {
                return;
            }

            $address = implode(', ', $normalizedParts);
            $fingerprint = Str::lower(Str::ascii($address));

            if (isset($seen[$fingerprint])) {
                return;
            }

            $seen[$fingerprint] = true;
            $candidates[] = $address;
        };

        if ($defaultAddress) {
            $pushCandidate([
                StructuredAddress::formatPhilippineAddress([
                    'street_address' => $defaultAddress->street_address,
                    'barangay' => $defaultAddress->barangay,
                    'city' => $defaultAddress->city,
                    'region' => $defaultAddress->region,
                    'postal_code' => $defaultAddress->postal_code,
                ]),
            ]);
            $pushCandidate([$defaultAddress->full_address]);
        }

        $pushCandidate([
            StructuredAddress::formatPhilippineAddress([
                'street_address' => $this->street_address,
                'barangay' => $this->barangay,
                'city' => $this->city,
                'region' => $this->region,
                'postal_code' => $this->zip_code,
            ]),
        ]);

        $pushCandidate([$this->formatted_primary_address]);

        return $candidates;
    }

    public function getFormattedPrimaryAddressAttribute(): ?string
    {
        $address = StructuredAddress::formatPhilippineAddress([
            'street_address' => $this->street_address,
            'barangay' => $this->barangay,
            'city' => $this->city,
            'region' => $this->region,
            'postal_code' => $this->zip_code,
        ]);

        return $address !== '' ? $address : null;
    }

    public function getPreferredCourierContactPhone(): ?string
    {
        $primaryPhone = trim((string) $this->phone_number);

        if ($primaryPhone !== '') {
            return $primaryPhone;
        }

        $defaultAddressPhone = trim((string) ($this->getDefaultAddress()?->phone_number ?? ''));

        return $defaultAddressPhone !== '' ? $defaultAddressPhone : null;
    }

    /**
     * Entitlements used by seller sidebar and server-side module access checks.
     *
     * @return array<string, mixed>|null
     */
    public function getSellerSidebarEntitlements(): ?array
    {
        return $this->getSellerEntitlements();
    }
}
