<?php
namespace App\Actions\Seller\Chat;
use App\Events\MessageSent;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
class SendOrderCompletionAutoReply {
    public const DEFAULT_TEMPLATE = "Thank you for your purchase! Your order #{order_number} is now complete. We hope you enjoy your handcrafted items! Feel free to leave a review or reach out if you need anything else.";
    public function execute(Order $order): ?Message {
        if ($order->status !== 'Completed') { return null; }
        $sellerId = $order->artisan_id ?? $order->seller_id;
        $seller = User::find($sellerId);
        if (!$seller) { return null; }
        if (!$seller->canUseFeature('chat_auto_reply')) { return null; }
        $isEnabled = $seller->auto_reply_on_completion ?? true;
        if (!$isEnabled) { return null; }
        $cacheKey = "order_completion_auto_reply_{$order->id}";
        if (Cache::has($cacheKey)) { return null; }
        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
        $existingMessage = Message::query()
            ->where('sender_id', $seller->id)
            ->where('receiver_id', $order->user_id)
            ->where('message', $like, "%#{$order->order_number}%")->where('message', $like, "%complete%")->first();
        if ($existingMessage) {
            Cache::put($cacheKey, true, now()->addDays(30));
            return null;
        }
        $buyer = User::withTrashed()->find($order->user_id);
        $buyerName = $buyer ? ($buyer->first_name ?: $buyer->name) : 'Valued Customer';
        $shopName = $seller->shop_name ?: $seller->name;
        $template = !empty($seller->auto_reply_completion_message)
            ? $seller->auto_reply_completion_message
            : self::DEFAULT_TEMPLATE;
        $messageText = str_replace(
            ['{order_number}', '{buyer_name}', '{shop_name}'],
            [$order->order_number, $buyerName, $shopName],
            $template
        );
        $message = Message::create(['sender_id' => $seller->id, 'receiver_id' => $order->user_id, 'message' => $messageText]);
        Cache::put($cacheKey, true, now()->addDays(30));
        if ($buyer) {
            try {
                $isPgsql = $buyer->unreadNotifications()->getConnection()->getDriverName() === 'pgsql';
                $buyer->unreadNotifications()
                    ->where('type', NewMessageNotification::class)
                    ->where(function ($q) use ($seller, $isPgsql) {
                        if ($isPgsql) {
                            $q->where('data->sender_id', (string) $seller->id);
                        } else { $q->where('data->sender_id', (string) $seller->id)->orWhere('data->sender_id', (int) $seller->id); }
                    })->delete();
            } catch (\Throwable $e) {
                report($e);
            }
            try {
                $buyer->notify(new NewMessageNotification($message, $shopName));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        try {
            broadcast(new MessageSent($message))->toOthers();
        } catch (\Throwable $e) {
            report($e);
        }
        return $message;
    }
}
