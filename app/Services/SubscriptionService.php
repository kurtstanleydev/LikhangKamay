<?php
namespace App\Services;
use App\Models\SubscriptionTransaction;
use App\Models\UserTierLog;
use App\Mail\SubscriptionBillingReceiptMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
class SubscriptionService {
    public function activateSubscription(SubscriptionTransaction $transaction, ?array $sessionData = null): string {
        $resolution = 'applied';
        DB::transaction(function () use ($transaction, $sessionData, &$resolution) {
            $lockedTransaction = SubscriptionTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($lockedTransaction->status === SubscriptionTransaction::STATUS_PAID) {
                $resolution = 'already_paid';
                return;
            }
            $user = $lockedTransaction->user()->firstOrFail();
            $currentPlan = $this->normalizeTier($user->premium_tier);
            $targetPlan = $this->normalizeTier($lockedTransaction->to_plan);
            $currentLevel = $this->getTierLevel($currentPlan);
            $targetLevel = $this->getTierLevel($targetPlan);
            $billingCycle = $lockedTransaction->metadata['billing_cycle'] ?? 'monthly';
            $daysToAdd = ($billingCycle === 'yearly') ? 365 : 30;
            $isExpiredOrInactive = !$user->hasActiveSubscription();
            if ($targetLevel > $currentLevel || ($targetLevel === $currentLevel && ($user->isOnTrial() || $isExpiredOrInactive))) {
                UserTierLog::create(['user_id' => $user->id, 'previous_tier' => $currentPlan, 'new_tier' => $targetPlan]);
                $user->update([
                    'premium_tier' => $targetPlan,
                    'subscription_expires_at' => now()->addDays($daysToAdd),
                    'subscription_cancelled_at' => null,
                    'pending_downgrade_tier' => null,
                    'billing_cycle' => $billingCycle,
                    'trial_ends_at' => null,
                ]);
                $user->staffMembers()->whereNotNull('staff_plan_suspended_at')->update(['staff_plan_suspended_at' => null]);
                $resolution = 'applied';
            } elseif ($targetLevel === $currentLevel) {
                $baseDate = ($user->subscription_expires_at && $user->subscription_expires_at->isFuture())
                    ? $user->subscription_expires_at
                    : now();
                $user->update([
                    'premium_tier' => $targetPlan,
                    'subscription_expires_at' => $baseDate->copy()->addDays($daysToAdd),
                    'subscription_cancelled_at' => null,
                    'pending_downgrade_tier' => null,
                    'billing_cycle' => $billingCycle,
                    'trial_ends_at' => null,
                ]);
                $user->staffMembers()->whereNotNull('staff_plan_suspended_at')->update(['staff_plan_suspended_at' => null]);
                UserTierLog::create(['user_id' => $user->id, 'previous_tier' => $currentPlan, 'new_tier' => $targetPlan]);
                $resolution = 'renewed';
            } elseif ($isExpiredOrInactive && $targetLevel < $currentLevel) {
                app(\App\Actions\Seller\Subscription\DowngradeSubscription::class)->execute(
                    $user,
                    $targetPlan,
                    null,
                    route('dashboard')
                );
                $user->update([
                    'premium_tier' => $targetPlan,
                    'subscription_expires_at' => now()->addDays($daysToAdd),
                    'subscription_cancelled_at' => null,
                    'pending_downgrade_tier' => null,
                    'billing_cycle' => $billingCycle,
                    'trial_ends_at' => null,
                ]);
                if ($targetPlan !== 'free') { $user->staffMembers()->whereNotNull('staff_plan_suspended_at')->update(['staff_plan_suspended_at' => null]); }
                $resolution = 'applied';
            } else { $resolution = 'higher_plan_active'; }
            $updateData = ['status' => SubscriptionTransaction::STATUS_PAID, 'paid_at' => $lockedTransaction->paid_at ?? now()];
            if ($sessionData) {
                $updateData['metadata'] = array_filter([
                    ...($lockedTransaction->metadata ?? []),
                    'payment_status' => $sessionData['attributes']['payment_status'] ?? null,
                    'session_status' => $sessionData['attributes']['status'] ?? null,
                    'plan_change_result' => $resolution,
                ], fn ($value) => $value !== null);
            } else {
                $updateData['metadata'] = array_filter([
                    ...($lockedTransaction->metadata ?? []),
                    'plan_change_result' => $resolution,
                ], fn ($value) => $value !== null);
            }
            $lockedTransaction->update($updateData);
        });
        $transaction->refresh();
        $user = $transaction->user;
        if ($user && !empty($user->email)) {
            try {
                $mailer = Mail::to($user->email);
                $mailable = new SubscriptionBillingReceiptMail(
                    user: $user,
                    transaction: $transaction,
                    tierLabel: $user->getSellerTierLabel(),
                    amountPaid: (float) $transaction->amount
                );
                if (app()->environment('production') && config('queue.default') !== 'sync') {
                    $mailer->queue($mailable);
                } else { $mailer->send($mailable); }
            } catch (\Throwable $e) {
                report($e);
                Log::error('Failed to send subscription billing receipt: ' . $e->getMessage(), ['transaction_id' => $transaction->id, 'user_id' => $user->id]);
            }
        }
        return $resolution;
    }
    public function failSubscription(SubscriptionTransaction $transaction, ?array $failureData = null): void {
        DB::transaction(function () use ($transaction, $failureData) {
            $lockedTransaction = SubscriptionTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($lockedTransaction->status === SubscriptionTransaction::STATUS_PAID) { return; }
            $metadata = $lockedTransaction->metadata ?? [];
            if ($failureData) {
                $failureReason = $failureData['attributes']['failed_code']
                    ?? ($failureData['attributes']['failure_message'] ?? 'Payment failed');
                $metadata = array_merge($metadata, ['failure_reason' => $failureReason, 'failed_at' => now()->toIso8601String()]);
            }
            $lockedTransaction->update(['status' => SubscriptionTransaction::STATUS_FAILED, 'metadata' => $metadata]);
            $user = $lockedTransaction->user;
            if ($user) {
                \App\Models\SellerActivityLog::recordEvent([
                    'seller_owner_id' => $user->id,
                    'actor_user_id' => $user->id,
                    'actor_type' => 'system',
                    'category' => 'operations',
                    'module' => 'shop_settings',
                    'event_type' => 'subscription_payment_failed',
                    'severity' => 'warning',
                    'status' => 'failed',
                    'title' => 'Subscription Payment Failed',
                    'summary' => "Payment for {$lockedTransaction->to_plan} subscription failed.",
                    'subject_type' => SubscriptionTransaction::class,
                    'subject_id' => $lockedTransaction->id,
                    'reference' => $lockedTransaction->reference_number,
                    'target_url' => route('seller.subscription'),
                    'target_label' => 'Review Subscription',
                ]);
            }
        });
    }
    private function normalizeTier(?string $tier): string {
        return match ($tier) {
            'premium' => 'premium',
            'super_premium' => 'super_premium',
            default => 'free',
        };
    }
    private function getTierLevel(string $tier): int {
        return match ($tier) {
            'free', 'artisan' => 1,
            'premium' => 2,
            'super_premium' => 3,
            default => 1,
        };
    }
}
