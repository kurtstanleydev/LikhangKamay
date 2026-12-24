<?php
namespace App\Services\Chat;
use App\Models\Message;
use App\Models\User;
use App\Models\Order;
use App\Services\StorageUrl;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
class DirectMessageService {
    public function getChatData(User $actor, int $userId, ?int $activeChatId, bool $sellerPerspective, ?int $beforeId = null, int $limit = 50, bool $includeConversations = true): array {
        $conversations = collect();
        if ($includeConversations) {
            $contactIds = Message::where('sender_id', $userId)
                ->orWhere('receiver_id', $userId)->selectRaw('CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END as contact_id', [$userId])->distinct()->pluck('contact_id');
            $contacts = User::whereIn('id', $contactIds)->get()->filter(fn (User $user) => $this->canAccessConversationForPerspective($actor, $user, $sellerPerspective))->values();
            $contactIds = $contacts->pluck('id');
            if ($contactIds->isEmpty()) {
                $latestMessagesQuery = collect();
                $unreadCounts = collect();
            } else {
                $latestMessagesSubquery = Message::query()
                    ->selectRaw('MAX(id) as max_id')
                    ->where(function($q) use ($userId, $contactIds) {
                        $q->where('sender_id', $userId)->whereIn('receiver_id', $contactIds);
                    })->orWhere(function($q) use ($userId, $contactIds) {
                        $q->whereIn('sender_id', $contactIds)->where('receiver_id', $userId);
                    })->groupBy(DB::raw('CASE WHEN sender_id = ' . (int)$userId . ' THEN receiver_id ELSE sender_id END'));
                $latestMessagesQuery = Message::whereIn('id', $latestMessagesSubquery)->get();
                $unreadCounts = Message::whereIn('sender_id', $contactIds)
                    ->where('receiver_id', $userId)->where('is_read', \App\Casts\PostgresCompatibleBoolean::dbVal(false))->selectRaw('sender_id, count(*) as count')->groupBy('sender_id')->pluck('count', 'sender_id');
            }
            $conversations = $contacts->map(function($user) use ($userId, $latestMessagesQuery, $unreadCounts, $sellerPerspective) {
                $lastMsg = $latestMessagesQuery->first(function($msg) use ($userId, $user) {
                    return ($msg->sender_id == $userId && $msg->receiver_id == $user->id) ||
                           ($msg->sender_id == $user->id && $msg->receiver_id == $userId);
                });
                return [
                    'id' => $user->id,
                    'name' => (!$sellerPerspective && $user->shop_name) ? $user->shop_name : $user->name,
                    'shop_name' => $user->shop_name,
                    'avatar' => $user->avatar,
                    'avatar_url' => StorageUrl::url($user->avatar),
                    'initial' => substr($user->shop_name ?: $user->name, 0, 1),
                    'premium_tier' => $user->premium_tier,
                    'role' => $user->role,
                    'lastMsg' => $lastMsg
                        ? ($lastMsg->message ?: ($lastMsg->attachment_type === 'image' ? 'Sent an image' : 'Sent an attachment'))
                        : 'Start chatting',
                    'last_message_at' => $lastMsg?->created_at?->toIso8601String(),
                    'time' => $lastMsg ? $lastMsg->created_at->shortAbsoluteDiffForHumans() : '',
                    'unread' => $unreadCounts[$user->id] ?? 0,
                    'is_online' => Cache::has('user-is-online-' . $user->id),
                ];
            });
        }
        $messages = [];
        $hasMore = false;
        $activeUser = null;
        if ($activeChatId) {
            $activeUser = User::find($activeChatId);
            if ($activeUser) {
                $this->authorizeConversationCounterpart($actor, $activeUser, $sellerPerspective);
                $readUpdated = Message::where('sender_id', $activeChatId)
                    ->where('receiver_id', $userId)->where('is_read', \App\Casts\PostgresCompatibleBoolean::dbVal(false))->update(['is_read' => \App\Casts\PostgresCompatibleBoolean::dbVal(true)]);
                if ($readUpdated > 0) {
                    try {
                        broadcast(new \App\Events\MessageSeen($activeChatId, $userId))->toOthers();
                    } catch (\Throwable $e) {
                    }
                }
                $activeUser->is_online = Cache::has('user-is-online-' . $activeUser->id);
                $activeUser->last_seen_at_iso = $activeUser->last_seen_at?->toIso8601String();
                $activeUser->last_seen = $activeUser->last_seen_at
                    ? $activeUser->last_seen_at->diffForHumans()
                    : 'Offline';
                $activeUser->is_typing = Cache::has("typing-{$activeChatId}-to-{$userId}");
                $query = Message::where(function($q) use ($userId, $activeChatId) {
                    $q->where('sender_id', $userId)->where('receiver_id', $activeChatId);
                })->orWhere(function($q) use ($userId, $activeChatId) {
                    $q->where('sender_id', $activeChatId)->where('receiver_id', $userId);
                });
                if ($beforeId) { $query->where('id', '<', $beforeId); }
                $rawMessages = $query->with('commission')->orderBy('id', 'desc')->limit($limit + 1)->get();
                $hasMore = $rawMessages->count() > $limit;
                $messages = $rawMessages->take($limit)->reverse()->values()->map(function($m) use ($userId) {
                    return $this->formatMessageItem($m, $userId);
                });
            }
        }
        return ['conversations' => $conversations, 'activeMessages' => $messages, 'hasMore' => $hasMore, 'currentChatUser' => $activeUser];
    }
    public function formatMessageItem(Message $m, int $userId): array {
        $commissionData = null;
        if ($m->commission) {
            $comm = $m->commission;
            $commissionData = [
                'id' => $comm->id,
                'commission_number' => $comm->commission_number,
                'title' => $comm->title,
                'description' => $comm->description,
                'total_amount' => (float) $comm->total_amount,
                'deposit_amount' => (float) $comm->deposit_amount,
                'balance_amount' => (float) $comm->balance_amount,
                'deposit_percentage' => $comm->deposit_percentage !== null ? (float) $comm->deposit_percentage : null,
                'status' => $comm->status,
                'deposit_payment_method' => $comm->deposit_payment_method,
                'deposit_paid_at' => $comm->deposit_paid_at?->format('M d, Y h:i A'),
                'balance_payment_method' => $comm->balance_payment_method,
                'balance_paid_at' => $comm->balance_paid_at?->format('M d, Y h:i A'),
            ];
        }
        return [
            'id' => $m->id,
            'text' => $m->message,
            'attachment_path' => $m->attachment_path,
            'attachment_url' => $m->attachment_url ?? ($m->attachment_path ? StorageUrl::url($m->attachment_path) : null),
            'attachment_type' => $m->attachment_type,
            'commission' => $commissionData,
            'sender' => $m->sender_id === $userId ? 'me' : 'other',
            'created_at' => $m->created_at?->toIso8601String(),
            'time' => $m->created_at ? $m->created_at->format('g:i A') : '',
            'is_read' => $m->is_read
        ];
    }
    public function loadOlderMessages(User $actor, int $userId, int $activeChatId, bool $sellerPerspective, int $beforeId, int $limit = 50): array {
        $activeUser = User::findOrFail($activeChatId);
        $this->authorizeConversationCounterpart($actor, $activeUser, $sellerPerspective);
        $query = Message::where(function($q) use ($userId, $activeChatId) {
            $q->where('sender_id', $userId)->where('receiver_id', $activeChatId);
        })->orWhere(function($q) use ($userId, $activeChatId) {
            $q->where('sender_id', $activeChatId)->where('receiver_id', $userId);
        })->where('id', '<', $beforeId);
        $rawMessages = $query->with('commission')->orderBy('id', 'desc')->limit($limit + 1)->get();
        $hasMore = $rawMessages->count() > $limit;
        $messages = $rawMessages->take($limit)->reverse()->values()->map(function($m) use ($userId) {
            return $this->formatMessageItem($m, $userId);
        });
        return ['messages' => $messages, 'hasMore' => $hasMore];
    }
    public function authorizeChatActor(?User $actor, bool $sellerPerspective = false): void {
        abort_unless($actor !== null, 403, 'Authentication required.');
        if ($sellerPerspective) {
            abort_unless(
                $this->isSellerWorkspaceChatActor($actor),
                403,
                'Unauthorized seller chat access.'
            );
            return;
        }
        abort_if($actor->isAdmin() || $actor->isStaff(), 403, 'Unauthorized chat access.');
    }
    public function authorizeConversationCounterpart(User $actor, User $counterpart, bool $sellerPerspective): void {
        abort_unless(
            $this->canAccessConversationForPerspective($actor, $counterpart, $sellerPerspective),
            403,
            'Unauthorized chat recipient.'
        );
    }
    public function authorizeSharedConversationCounterpart(User $actor, User $counterpart): void {
        $isAuthorized = $this->canAccessConversationForPerspective($actor, $counterpart, false)
            || $this->canAccessConversationForPerspective($actor, $counterpart, true);
        abort_unless($isAuthorized, 403, 'Unauthorized chat recipient.');
    }
    public function isSupportedConversationUser(User $user): bool { return !$user->isAdmin() && !$user->isStaff(); }
    public function canAccessConversationForPerspective(User $actor, User $counterpart, bool $sellerPerspective): bool {
        if (
            $actor->id === $counterpart->id
            || !$this->isSupportedConversationUser($counterpart)
        ) {
            return false;
        }
        if ($counterpart->banned_at !== null) {
            $sellerId = $counterpart->isArtisan() ? $counterpart->id : $this->resolveConversationUserId($actor, $sellerPerspective);
            $buyerId = $counterpart->isArtisan() ? $actor->id : $counterpart->id;
            if (!$this->hasActiveOrderRelationship($sellerId, $buyerId)) { return false; }
        }
        if ($actor->id === $counterpart->id) { return false; }
        if ($sellerPerspective) {
            $sellerOwner = $actor->getEffectiveSeller();
            $sellerUserId = $sellerOwner ? $sellerOwner->id : $actor->id;
            return $counterpart->isArtisan()
                || $this->hasOrderRelationship($sellerUserId, $counterpart->id)
                || $this->hasExistingConversation($sellerUserId, $counterpart->id);
        }
        if ($actor->isArtisan() && $counterpart->isArtisan()) { return true; }
        return $counterpart->isArtisan()
            && ($this->hasOrderRelationship($actor->id, $counterpart->id)
                || $this->hasExistingConversation($actor->id, $counterpart->id));
    }
    public function isSellerWorkspaceChatActor(?User $actor): bool {
        if (!$actor || !$actor->canAccessSellerModule('messages')) { return false; }
        if ($actor->isArtisan()) { return $actor->canAccessSellerOwnerRoutes(); }
        return $actor->isStaff() && $actor->canAccessSellerWorkspace();
    }
    public function resolveConversationUserId(User $actor, bool $sellerPerspective): int {
        if ($sellerPerspective) {
            $sellerOwner = $actor->getEffectiveSeller();
            return $sellerOwner ? $sellerOwner->id : $actor->id;
        }
        return $actor->id;
    }
    public function ensureSellerMessagingWritable(User $actor, bool $sellerPerspective): void {
        if (!$sellerPerspective) { return; }
        abort_unless(
            $actor->canEditSellerModule('messages'),
            403,
            'This capability is read-only for your account.'
        );
    }
    public function hasExistingConversation(int $firstUserId, int $secondUserId): bool {
        return Message::query()
            ->where(function ($query) use ($firstUserId, $secondUserId) {
                $query->where('sender_id', $firstUserId)->where('receiver_id', $secondUserId);
            })
            ->orWhere(function ($query) use ($firstUserId, $secondUserId) {
                $query->where('sender_id', $secondUserId)->where('receiver_id', $firstUserId);
            })->exists();
    }
    public function hasOrderRelationship(int $firstUserId, int $secondUserId): bool {
        return Order::query()
            ->where(function ($query) use ($firstUserId, $secondUserId) {
                $query->where(function ($q) use ($firstUserId, $secondUserId) {
                    $q->where('artisan_id', $firstUserId)->where('user_id', $secondUserId);
                })->orWhere(function ($q) use ($firstUserId, $secondUserId) {
                    $q->where('artisan_id', $secondUserId)->where('user_id', $firstUserId);
                });
            })->exists();
    }
    public function hasActiveOrderRelationship(int $firstUserId, int $secondUserId): bool {
        return Order::query()
            ->where(function ($query) use ($firstUserId, $secondUserId) {
                $query->where(function ($q) use ($firstUserId, $secondUserId) {
                    $q->where('artisan_id', $firstUserId)->where('user_id', $secondUserId);
                })->orWhere(function ($q) use ($firstUserId, $secondUserId) {
                    $q->where('artisan_id', $secondUserId)->where('user_id', $firstUserId);
                });
            })->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->exists();
    }
}
