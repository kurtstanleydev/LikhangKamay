<?php
namespace App\Http\Controllers\Seller;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionTransaction;
use App\Services\PayMongoService;
use App\Services\SubscriptionService;
use App\Actions\Seller\Subscription\InitiateSubscriptionUpgrade;
use App\Actions\Seller\Subscription\DowngradeSubscription;
use App\Actions\Seller\Subscription\VerifySubscriptionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
class SubscriptionController extends Controller {
    public function __construct(private readonly PayMongoService $payMongoService, private readonly SubscriptionService $subscriptionService, private readonly VerifySubscriptionPayment $verifyPaymentAction) {
    }
    public function index() {
        $user = Auth::user();
        $this->verifyPaymentAction->reconcilePendingUpgradesForUser($user, $this->payMongoService, $this->subscriptionService);
        $user->refresh();
        $activeProductsCount = $user->products()->where('status', 'Active')->count();
        $limit = $user->getActiveProductLimit();
        $linkedStaffCount = $user->staffMembers()->count();
        $pendingUpgrade = SubscriptionTransaction::query()->where('user_id', $user->id)->where('status', SubscriptionTransaction::STATUS_PENDING)->latest('id')->first();
        $recentTransactions = SubscriptionTransaction::query()
            ->where('user_id', $user->id)->latest('id')->limit(5)->get()->map(fn (SubscriptionTransaction $transaction) => $this->serializeSubscriptionTransactionSummary($transaction))->values()->all();
        $expiresAt = $user->subscription_expires_at;
        $cancelledAt = $user->subscription_cancelled_at;
        $daysRemaining = $expiresAt ? max(0, (int) ceil(now()->diffInSeconds($expiresAt, false) / 86400)) : null;
        $isOnTrial = $user->isOnTrial();
        $hasSubscriptionHistory = $user->hasSubscriptionHistory();
        $hasUsedTrial = (bool) $user->has_used_trial || $user->trial_ends_at !== null;
        $canStartTrial = !$hasUsedTrial && $user->subscription_expires_at === null && !$user->hasActiveSubscription();
        $isNewApprovedArtisan = !$hasSubscriptionHistory && $user->isApproved() && $canStartTrial;
        $trialDaysConfig = (int) \App\Facades\Settings::get('subscription_trial_days', 14);
        $annualDiscount = (float) \App\Facades\Settings::get('subscription_annual_discount', 20.0);
        $trialDaysRemaining = $user->getTrialDaysRemaining();
        $rawPreviousTier = \App\Models\UserTierLog::where('user_id', $user->id)->latest('id')->value('previous_tier') ?? $user->premium_tier ?? 'free';
        $previousPlanKey = match ($rawPreviousTier) {
            'super_premium', 'elite' => 'super_premium',
            'premium' => 'premium',
            default => 'free',
        };
        $resolvedCurrentPlan = $user->hasActiveSubscription()
            ? $user->getEffectivePremiumTier()
            : $previousPlanKey;
        $isExpired = $user->isSubscriptionExpired() || (!$user->hasActiveSubscription() && !$canStartTrial);
        return Inertia::render('Seller/Settings/Subscription', [
            'currentPlan' => $resolvedCurrentPlan,
            'rawPlan' => $user->premium_tier,
            'effectivePlan' => $user->getEffectivePremiumTier(),
            'activeProductsCount' => $activeProductsCount,
            'limit' => $limit,
            'linkedStaffCount' => $linkedStaffCount,
            'recentTransactions' => $recentTransactions,
            'subscriptionExpiresAt' => $expiresAt?->toIso8601String(),
            'subscriptionCancelledAt' => $cancelledAt?->toIso8601String(),
            'isCancelled' => $cancelledAt !== null,
            'isExpired' => $isExpired,
            'hasActiveSubscription' => $user->hasActiveSubscription(),
            'isPaywallMode' => !$user->hasActiveSubscription(),
            'canStartTrial' => $canStartTrial,
            'hasUsedTrial' => $hasUsedTrial,
            'previousPlanKey' => $previousPlanKey,
            'shopName' => $user->shop_name ?: $user->name,
            'shopAvatar' => $user->avatar_url ?? $user->profile_photo_url,
            'renewalPlan' => $user->pending_downgrade_tier ?: ($user->premium_tier ?? 'free'),
            'daysRemaining' => $daysRemaining,
            'isOnTrial' => $isOnTrial,
            'trialEndsAt' => $user->trial_ends_at?->toIso8601String(),
            'trialDaysRemaining' => $trialDaysRemaining,
            'hasSubscriptionHistory' => $hasSubscriptionHistory,
            'isNewApprovedArtisan' => $isNewApprovedArtisan,
            'currentBillingCycle' => $user->billing_cycle ?? 'monthly',
            'pendingDowngradeTier' => ($user->pending_downgrade_tier !== $user->premium_tier) ? $user->pending_downgrade_tier : null,
            'noRefundPolicy' => 'All subscription payments are final and non-refundable. Auto-renewal can be cancelled anytime with full benefits retained until period expiration.',
            'staffLimit' => $user->getActiveStaffLimit(),
            'canAddMoreStaff' => $user->canAddMoreStaff(),
            'planSettings' => [
                'subscription_trial_days' => $trialDaysConfig,
                'subscription_annual_discount' => $annualDiscount,
                'annual_discount_percentage' => $annualDiscount,
                'is_on_trial' => $isOnTrial,
                'can_start_trial' => $canStartTrial,
                'has_used_trial' => $hasUsedTrial,
                'trial_days_remaining' => $trialDaysRemaining,
                'has_subscription_history' => $hasSubscriptionHistory,
                'is_new_approved_artisan' => $isNewApprovedArtisan,
                'available_modules' => array_values(app(\App\Services\SubscriptionPlanService::class)->getAvailableModules()),
                'modules' => [
                    'free' => app(\App\Services\SubscriptionPlanService::class)->getTierModules('free'),
                    'premium' => app(\App\Services\SubscriptionPlanService::class)->getTierModules('premium'),
                    'super_premium' => app(\App\Services\SubscriptionPlanService::class)->getTierModules('super_premium'),
                ],
                'feature_labels' => [
                    'free' => app(\App\Services\SubscriptionPlanService::class)->getTierFeatureLabels('free'),
                    'premium' => app(\App\Services\SubscriptionPlanService::class)->getTierFeatureLabels('premium'),
                    'super_premium' => app(\App\Services\SubscriptionPlanService::class)->getTierFeatureLabels('super_premium'),
                ],
                'custom_features' => [
                    'free' => app(\App\Services\SubscriptionPlanService::class)->getTierCustomFeatures('free'),
                    'premium' => app(\App\Services\SubscriptionPlanService::class)->getTierCustomFeatures('premium'),
                    'super_premium' => app(\App\Services\SubscriptionPlanService::class)->getTierCustomFeatures('super_premium'),
                ],
                'free_price' => (float) \App\Facades\Settings::get('tier_free_price', 349),
                'free_limit' => (int) \App\Facades\Settings::get('tier_free_limit', 8),
                'free_staff_limit' => (int) \App\Facades\Settings::get('tier_free_staff_limit', 0),
                'free_badge' => (string) \App\Facades\Settings::get('tier_free_badge', 'Foundational'),
                'free_description' => (string) \App\Facades\Settings::get('tier_free_description', 'Essential catalog, orders, and shop operations for solo craft artisans.'),
                'free_features' => app(\App\Services\SubscriptionPlanService::class)->getTierFeaturesList('free'),
                'premium_price' => (float) \App\Facades\Settings::get('tier_premium_price', 699),
                'premium_limit' => (int) \App\Facades\Settings::get('tier_premium_limit', 25),
                'premium_staff_limit' => (int) \App\Facades\Settings::get('tier_premium_staff_limit', 3),
                'premium_badge' => (string) \App\Facades\Settings::get('tier_premium_badge', 'Most Popular'),
                'premium_description' => (string) \App\Facades\Settings::get('tier_premium_description', 'Add more shelf space and stronger operational tools for growing artisan shops.'),
                'premium_features' => app(\App\Services\SubscriptionPlanService::class)->getTierFeaturesList('premium'),
                'super_premium_price' => (float) \App\Facades\Settings::get('tier_super_premium_price', 1299),
                'super_premium_limit' => (int) \App\Facades\Settings::get('tier_super_premium_limit', 75),
                'super_premium_staff_limit' => (int) \App\Facades\Settings::get('tier_super_premium_staff_limit', 15),
                'super_premium_badge' => (string) \App\Facades\Settings::get('tier_super_premium_badge', 'Full Access'),
                'super_premium_description' => (string) \App\Facades\Settings::get('tier_super_premium_description', 'Unlock the complete seller suite, B2B wholesale access, and sponsored placements.'),
                'super_premium_features' => app(\App\Services\SubscriptionPlanService::class)->getTierFeaturesList('super_premium'),
            ],
            'pendingUpgrade' => $pendingUpgrade ? [
                'plan' => $pendingUpgrade->to_plan,
                'planLabel' => $this->formatPlanName($pendingUpgrade->to_plan),
                'amount' => (float) $pendingUpgrade->amount,
                'currency' => $pendingUpgrade->currency,
                'checkoutUrl' => $pendingUpgrade->metadata['checkout_url'] ?? null,
                'referenceNumber' => $pendingUpgrade->reference_number,
                'createdAt' => $pendingUpgrade->created_at?->toIso8601String(),
            ] : null,
            'activeProducts' => $user->products()->where('status', 'Active')->select('id', 'name', 'sku', 'cover_photo_path', 'price')->get(),
        ]);
    }
    public function scheduleRenewalPlan(Request $request) {
        $validated = $request->validate(['plan' => 'required|in:free,basic,premium,super_premium,elite']);
        $normalizedPlan = match ($validated['plan']) {
            'basic' => 'free',
            'elite' => 'super_premium',
            default => $validated['plan'],
        };
        $user = Auth::user();
        $targetTier = ($normalizedPlan === $user->premium_tier) ? null : $normalizedPlan;
        $user->update(['pending_downgrade_tier' => $targetTier]);
        $planName = match ($normalizedPlan) {
            'super_premium' => 'Elite',
            'premium' => 'Premium',
            default => 'Basic',
        };
        $formattedDate = $user->subscription_expires_at
            ? $user->subscription_expires_at->format('M d, Y')
            : 'your current period end';
        if ($targetTier === null) {
            return back()->with('success', "Renewal plan set to {$planName}. Your subscription will continue renewing on the {$planName} plan.");
        }
        return back()->with('success', "Renewal plan set to {$planName}. You will keep all current {$user->getSellerTierLabel()} features until {$formattedDate}, when your shop will gracefully switch to {$planName}.");
    }
    public function cancelAutoRenewal(Request $request) {
        $user = Auth::user();
        if ($user->premium_tier === 'free') { return back()->with('error', 'You do not have an active paid subscription to cancel.'); }
        $user->update(['subscription_cancelled_at' => now(), 'pending_downgrade_tier' => 'free']);
        $formattedDate = $user->subscription_expires_at
            ? $user->subscription_expires_at->format('M d, Y')
            : 'period end';
        return back()->with('success', "Subscription auto-renewal cancelled. Your {$user->getSellerTierLabel()} plan benefits remain 100% active until {$formattedDate}. All subscription payments are final and non-refundable.");
    }
    public function resumeAutoRenewal(Request $request) {
        $user = Auth::user();
        $user->update(['subscription_cancelled_at' => null, 'pending_downgrade_tier' => null]);
        return back()->with('success', 'Subscription reactivated successfully.');
    }
    public function startTrial(Request $request) {
        $user = Auth::user();
        if (!$user->isArtisan() || !$user->isApproved()) { return redirect()->route('dashboard'); }
        if ($user->has_used_trial || $user->trial_ends_at !== null) { return back()->with('error', 'You have already used your introductory trial. Please select a plan to continue.'); }
        if ($user->hasActiveSubscription()) { return redirect()->route('dashboard'); }
        $trialDays = (int) \App\Facades\Settings::get('subscription_trial_days', 14);
        $user->update([
            'premium_tier' => 'free',
            'trial_ends_at' => now()->addDays($trialDays),
            'subscription_expires_at' => now()->addDays($trialDays),
            'has_used_trial' => true,
            'subscription_cancelled_at' => null,
            'pending_downgrade_tier' => null,
            'billing_cycle' => 'monthly',
        ]);
        \App\Models\UserTierLog::create(['user_id' => $user->id, 'previous_tier' => null, 'new_tier' => 'free']);
        app(\App\Actions\Audit\RecordAuditActivity::class)->execute(
            action: 'artisan.trial_started',
            description: "Started {$trialDays}-day Basic trial for: {$user->shop_name} ({$user->name})",
            subject: $user,
            actorId: $user->id
        );
        return redirect()->route('dashboard')->with('success', "Welcome to LikhangKamay! Your {$trialDays}-day Basic trial is now active.");
    }
    public function upgrade(Request $request, InitiateSubscriptionUpgrade $action) {
        $validated = $request->validate(['plan' => 'required|in:free,basic,premium,super_premium,elite', 'billing_cycle' => 'nullable|in:monthly,yearly']);
        $user = Auth::user();
        $targetPlan = match ($validated['plan']) {
            'basic' => 'free',
            'elite' => 'super_premium',
            default => $validated['plan'],
        };
        if ($targetPlan === 'free' && !$user->has_used_trial && !$user->hasActiveSubscription()) { return $this->startTrial($request); }
        $billingCycle = $validated['billing_cycle'] ?? 'monthly';
        try {
            $checkoutUrl = $action->execute($user, $validated['plan'], $this->payMongoService, $billingCycle);
            return Inertia::location($checkoutUrl);
        } catch (\Throwable $e) {
            if ($e->getMessage() === 'downgrade_flow') { return redirect()->route('seller.subscription')->with('warning', 'Please use the downgrade flow to switch to a lower plan.'); }
            if ($e->getMessage() === 'already_on_plan') { return back()->with('error', 'You are already on this plan.'); }
            return back()->with('error', 'Subscription checkout could not be started right now. Please try again.');
        }
    }
    public function downgrade(Request $request, DowngradeSubscription $action) {
        $validated = $request->validate([
            'plan' => 'required|in:free,premium',
            'keep_active_ids' => 'nullable|array',
            'keep_active_ids.*' => ['nullable', \Illuminate\Validation\Rule::exists('products', 'id')->where('user_id', Auth::id())]
        ]);
        $user = Auth::user();
        $previousUrl = url()->previous();
        try {
            $result = $action->execute($user, $validated['plan'], $validated['keep_active_ids'] ?? null, $previousUrl);
            return redirect()->to($result['redirectTo'])->with('success', $result['successMessage']);
        } catch (\Throwable $e) {
            if (str_starts_with($e->getMessage(), 'limit_exceeded:')) {
                $limit = substr($e->getMessage(), 15);
                return back()->withErrors(['limit' => 'You selected too many products to keep active. The limit for this tier is ' . $limit]);
            }
            return back()->with('error', 'Downgrade failed. Please try again.');
        }
    }
    public function success(Request $request) {
        $transaction = SubscriptionTransaction::query()->where('reference_number', $request->query('subscription'))->firstOrFail();
        if ($transaction->status === SubscriptionTransaction::STATUS_PAID) {
            return $this->redirectAfterPaymentResolution($transaction, 'success', 'Subscription payment already verified.', 'Subscription payment was already verified. Sign in to view your active plan.');
        }
        try {
            $resolution = $this->verifyPaymentAction->verifySuccess($transaction, $this->payMongoService, $this->subscriptionService);
            return match ($resolution) {
                'already_active', 'already_paid' => $this->redirectAfterPaymentResolution(
                    $transaction->fresh(),
                    'success',
                    'Payment verified. Your selected subscription plan is already active.',
                    'Payment verified. Sign in to view your active subscription plan.'
                ),
                'higher_plan_active' => $this->redirectAfterPaymentResolution(
                    $transaction->fresh(),
                    'success',
                    'Payment verified. No plan change was needed because your shop already has a higher plan.',
                    'Payment verified. Sign in to view your active subscription plan.'
                ),
                default => $this->redirectAfterPaymentResolution(
                    $transaction->fresh(),
                    'success',
                    'Subscription upgraded successfully after payment verification.',
                    'Payment verified successfully. Sign in to view your upgraded subscription plan.'
                ),
            };
        } catch (\Throwable $e) {
            if ($e->getMessage() === 'missing_session_id') {
                return $this->redirectAfterPaymentResolution($transaction, 'error', 'Subscription verification could not be completed.', 'Subscription verification could not be completed. Sign in and try again.');
            }
            if ($e->getMessage() === 'not_paid') {
                return $this->redirectAfterPaymentResolution($transaction, 'error', 'Subscription payment is not yet confirmed.', 'Subscription payment is not yet confirmed. Sign in later to check your plan.');
            }
            return $this->redirectAfterPaymentResolution($transaction, 'error', 'Subscription verification failed. Please contact support.', 'Subscription verification failed. Sign in and contact support if you were charged.');
        }
    }
    public function cancel(Request $request) {
        $transaction = SubscriptionTransaction::query()->where('reference_number', $request->query('subscription'))->firstOrFail();
        $this->verifyPaymentAction->verifyCancel($transaction);
        return $this->redirectAfterPaymentResolution($transaction, 'error', 'Subscription payment was cancelled.', 'Subscription payment was cancelled. Sign in to continue.');
    }
    private function formatPlanName(?string $plan): string {
        return match ($plan) {
            'premium' => 'Premium',
            'super_premium', 'elite' => 'Elite',
            default => 'Basic',
        };
    }
    private function redirectAfterPaymentResolution(SubscriptionTransaction $transaction, string $flashKey, string $ownerMessage, string $guestMessage) {
        if (Auth::id() === $transaction->user_id) { return redirect()->route('seller.subscription')->with($flashKey, $ownerMessage); }
        if (!Auth::check()) { return redirect()->route('login')->with('status', $guestMessage); }
        return redirect('/')->with($flashKey, $guestMessage);
    }
    private function serializeSubscriptionTransactionSummary(SubscriptionTransaction $transaction): array {
        $metadata = $transaction->metadata ?? [];
        return [
            'id' => $transaction->id,
            'referenceNumber' => $transaction->reference_number,
            'fromPlan' => $transaction->from_plan,
            'fromPlanLabel' => $this->formatPlanName($transaction->from_plan),
            'toPlan' => $transaction->to_plan,
            'toPlanLabel' => $this->formatPlanName($transaction->to_plan),
            'amount' => (float) $transaction->amount,
            'currency' => $transaction->currency,
            'status' => $transaction->status,
            'checkoutUrl' => $metadata['checkout_url'] ?? null,
            'paymentStatus' => $metadata['payment_status'] ?? null,
            'sessionStatus' => $metadata['session_status'] ?? null,
            'result' => $metadata['plan_change_result'] ?? null,
            'error' => $metadata['error'] ?? null,
            'createdAt' => $transaction->created_at?->toIso8601String(),
            'paidAt' => $transaction->paid_at?->toIso8601String(),
            'cancelledAt' => $transaction->cancelled_at?->toIso8601String(),
            'updatedAt' => $transaction->updated_at?->toIso8601String(),
        ];
    }
}
