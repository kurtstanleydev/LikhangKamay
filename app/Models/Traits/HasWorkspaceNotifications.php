<?php
namespace App\Models\Traits;
use Illuminate\Notifications\DatabaseNotification;
use App\Models\UserNotificationState;
/**
 * @mixin \App\Models\User
 */
trait HasWorkspaceNotifications {
    public function getNotificationsQuery() {
        $query = DatabaseNotification::where('notifiable_type', $this->getMorphClass());
        if ($this->isStaff()) {
            $ownerId = $this->getEffectiveSellerId();
            if ($ownerId && $ownerId !== $this->id) {
                $allowedTypes = ['general'];
                if ($this->canAccessSellerModule('orders')) {
                    $allowedTypes = array_merge($allowedTypes, [
                        'new_order', 'delivery_update', 'replacement_resolution', 'payment_confirmed',
                        'dispute_accepted', 'dispute_replacement_proposed', 'dispute_rejected',
                        'dispute_arbitrated_refund', 'dispute_arbitrated_rejected', 'dispute_escalated',
                        'refund_request', 'shipment_deadline'
                    ]);
                }
                if ($this->canAccessSellerModule('products')) { $allowedTypes = array_merge($allowedTypes, ['low_stock', 'low_stock_warning', 'product_moderation']); }
                if ($this->canAccessSellerModule('procurement')) { $allowedTypes = array_merge($allowedTypes, ['supply_depleted', 'accounting_request']); }
                if ($this->canAccessSellerModule('accounting')) { $allowedTypes = array_merge($allowedTypes, ['accounting_rejected']); }
                if ($this->canAccessSellerModule('messages')) { $allowedTypes = array_merge($allowedTypes, ['new_message']); }
                if ($this->canAccessSellerModule('team_messages')) { $allowedTypes = array_merge($allowedTypes, ['team_message', 'team_channel_message', 'team_mention']); }
                if ($this->canAccessSellerModule('approvals')) { $allowedTypes = array_merge($allowedTypes, ['owner_approval_request', 'owner_approval_decision']); }
                if ($this->canAccessSellerModule('reviews')) { $allowedTypes = array_merge($allowedTypes, ['new_review', 'review_moderation_status']); }
                if ($this->canAccessSellerModule('hr')) { $allowedTypes = array_merge($allowedTypes, ['off_site_clock_in']); }
                $query->where(function ($q) use ($ownerId, $allowedTypes) {
                    $q->where('notifiable_id', $this->id)
                      ->orWhere(function ($sq) use ($ownerId, $allowedTypes) {
                          $sq->where('notifiable_id', $ownerId)
                             ->where(function ($jsonQ) use ($allowedTypes) {
                                 $jsonQ->whereIn('data->type', $allowedTypes)->orWhereNull('data->type');
                             });
                      });
                });
            } else { $query->where('notifiable_id', $this->id); }
        } else {
            $query->where('notifiable_id', $this->id);
            if ($this->isArtisan()) {
                if (!$this->canUseFeature('staff_management') && !$this->isPremiumTier()) {
                    $query->where(function ($q) {
                        $q->whereNull('data->type')->orWhereNotIn('data->type', [
                              'off_site_clock_in',
                              'accounting_request',
                              'accounting_rejected',
                              'owner_approval_request',
                              'owner_approval_decision',
                              'team_message',
                              'team_channel_message',
                              'team_mention',
                          ]);
                    });
                }
            }
        }
        try {
            $deletedIds = UserNotificationState::where('user_id', $this->id)->whereNotNull('deleted_at')->pluck('notification_id');
            if ($deletedIds->isNotEmpty()) { $query->whereNotIn('id', $deletedIds); }
        } catch (\Throwable $e) {
        }
        return $query;
    }
    public function getUnreadNotificationsQuery() {
        $userId = $this->id;
        try {
            $userReadIds = UserNotificationState::where('user_id', $userId)->whereNotNull('read_at')->pluck('notification_id');
            $userUnreadIds = UserNotificationState::where('user_id', $userId)->whereNull('read_at')->pluck('notification_id');
            return $this->getNotificationsQuery()
                ->where(function ($q) use ($userId, $userReadIds, $userUnreadIds) {
                    if ($userUnreadIds->isNotEmpty()) { $q->whereIn('id', $userUnreadIds); }
                    $q->orWhere(function ($sq) use ($userId, $userReadIds) {
                        if ($userReadIds->isNotEmpty()) { $sq->whereNotIn('id', $userReadIds); }
                        $sq->where(function ($ownerQ) use ($userId) {
                            $ownerQ->where(function ($directQ) use ($userId) {
                                $directQ->where('notifiable_id', $userId)->whereNull('read_at');
                            })->orWhere('notifiable_id', '!=', $userId);
                        });
                    });
                });
        } catch (\Throwable $e) {
            return $this->getNotificationsQuery()->whereNull('read_at');
        }
    }
    public function markWorkspaceNotificationAsRead(string $id): void {
        $notification = $this->getNotificationsQuery()->find($id);
        if (!$notification) return;
        if ($notification->notifiable_id == $this->id) { $notification->markAsRead(); }
        try {
            UserNotificationState::updateOrCreate(
                ['user_id' => $this->id, 'notification_id' => $id],
                ['read_at' => now()]
            );
        } catch (\Throwable $e) {
        }
    }
    public function markWorkspaceNotificationAsUnread(string $id): void {
        $notification = $this->getNotificationsQuery()->find($id);
        if (!$notification) return;
        if ($notification->notifiable_id == $this->id) { $notification->markAsUnread(); }
        try {
            UserNotificationState::updateOrCreate(['user_id' => $this->id, 'notification_id' => $id], ['read_at' => null]);
        } catch (\Throwable $e) {
        }
    }
    public function markAllWorkspaceNotificationsAsRead(): void {
        $unreadNotifications = $this->getUnreadNotificationsQuery()->get();
        $now = now();
        foreach ($unreadNotifications as $notification) {
            if ($notification->notifiable_id == $this->id) { $notification->markAsRead(); }
            try {
                UserNotificationState::updateOrCreate(['user_id' => $this->id, 'notification_id' => $notification->id], ['read_at' => $now]);
            } catch (\Throwable $e) {
            }
        }
    }
    public function deleteWorkspaceNotification(string $id): void {
        $notification = $this->getNotificationsQuery()->find($id);
        if (!$notification) return;
        if ($notification->notifiable_id == $this->id) { $notification->delete(); }
        try {
            UserNotificationState::updateOrCreate(
                ['user_id' => $this->id, 'notification_id' => $id],
                ['deleted_at' => now()]
            );
        } catch (\Throwable $e) {
        }
    }
    public function deleteAllWorkspaceNotifications(): void {
        $allNotifications = $this->getNotificationsQuery()->get();
        $now = now();
        foreach ($allNotifications as $notification) {
            if ($notification->notifiable_id == $this->id) { $notification->delete(); }
            try {
                UserNotificationState::updateOrCreate(['user_id' => $this->id, 'notification_id' => $notification->id], ['deleted_at' => $now]);
            } catch (\Throwable $e) {
            }
        }
    }
    public function notifySellerWorkspace($notification, ?string $requiredModule = null): void {
        $target = ($this->isStaff() && $this->sellerOwner) ? $this->sellerOwner : $this;
        $target->notify($notification);
    }
}
