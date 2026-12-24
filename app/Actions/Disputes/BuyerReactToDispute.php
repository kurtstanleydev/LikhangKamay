<?php
namespace App\Actions\Disputes;
use App\Models\Order;
use App\Models\Dispute;
use App\Models\Product;
use App\Models\User;
use App\Models\SellerActivityLog;
use App\Notifications\DisputeStatusNotification;
use App\Notifications\ReplacementResolutionNotification;
use App\Services\OrderLogisticsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
class BuyerReactToDispute {
    public function execute(string $disputeId, string $actionType, ?string $escalationReason, int $buyerId): void {
        DB::transaction(function () use ($disputeId, $actionType, $escalationReason, $buyerId) {
            $dispute = Dispute::lockForUpdate()->findOrFail($disputeId);
            $order = Order::lockForUpdate()->findOrFail($dispute->order_id);
            if ($order->user_id !== $buyerId) { abort(403, 'Unauthorized.'); }
            if ($actionType === 'accept_replacement') {
                $this->handleReplacementAcceptance($dispute, $order, $buyerId);
            } elseif ($actionType === 'escalate') {
                $this->handleDisputeEscalation($dispute, $order, $escalationReason, $buyerId);
            }
        });
    }
    private function handleReplacementAcceptance(Dispute $dispute, Order $order, int $buyerId): void {
        if ($dispute->status !== 'seller_proposed_replacement') { throw new \Exception('No replacement offer exists for this dispute.'); }
        $order->load('items');
        foreach ($order->items as $item) {
            $product = Product::lockForUpdate()->find($item->product_id);
            if (!$product || $product->stock < $item->quantity) { throw new \Exception("Insufficient stock to replace " . ($product ? $product->name : 'Unknown Product') . "."); }
            $product->decrement('stock', $item->quantity);
            $product->refresh();
            if ($product->track_as_supply && $product->supply) { $product->supply->update(['quantity' => $product->stock]); }
        }
        if ($order->shipping_method === 'Delivery' && $order->delivery) { $order->delivery->update(['status' => 'CANCELLED', 'failure_reason' => 'Superseded by replacement dispatch']); }
        $order->update([
            'status' => 'Accepted',
            'accepted_at' => now(),
            'shipped_at' => null,
            'delivered_at' => null,
            'received_at' => null,
            'warranty_expires_at' => null,
            'tracking_number' => null,
            'shipping_notes' => null,
            'proof_of_delivery' => null,
            'replacement_resolution_description' => $dispute->seller_proposed_description,
            'replacement_started_at' => now(),
            'replacement_resolved_at' => null,
        ]);
        $dispute->update(['status' => 'resolved_replacement', 'resolved_at' => now()]);
        if ($order->shipping_method === 'Delivery') {
            try {
                $seller = User::withTrashed()->find($order->artisan_id);
                app(OrderLogisticsService::class)->bookLalamoveDelivery($order, $seller);
            } catch (\Throwable $e) {
                Log::warning("Failed to auto-book Lalamove: " . $e->getMessage());
            }
        }
        SellerActivityLog::recordEvent([
            'seller_owner_id' => $order->artisan_id,
            'actor_user_id' => $buyerId,
            'actor_type' => 'buyer',
            'category' => 'operations',
            'module' => 'orders',
            'event_type' => 'dispute_replacement_accepted',
            'severity' => 'info',
            'status' => 'accepted',
            'title' => 'Replacement Accepted',
            'summary' => "Buyer accepted replacement for Order #{$order->order_number}.",
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'subject_label' => $order->order_number,
            'reference' => $order->customer_name,
            'amount_label' => 'PHP ' . number_format((float) $order->total_amount, 2),
        ]);
        $seller = User::withTrashed()->find($order->artisan_id);
        if ($seller) { $seller->notify(new ReplacementResolutionNotification($order, $dispute->seller_proposed_description ?? '')); }
    }
    private function handleDisputeEscalation(Dispute $dispute, Order $order, ?string $escalationReason, int $buyerId): void {
        if (!in_array($dispute->status, ['seller_proposed_replacement', 'seller_rejected'])) { throw new \Exception('You cannot escalate this dispute yet.'); }
        $dispute->update(['status' => 'escalated', 'escalation_reason' => $escalationReason]);
        SellerActivityLog::recordEvent([
            'seller_owner_id' => $order->artisan_id,
            'actor_user_id' => $buyerId,
            'actor_type' => 'buyer',
            'category' => 'operations',
            'module' => 'orders',
            'event_type' => 'dispute_escalated',
            'severity' => 'warning',
            'status' => 'refund_return',
            'title' => 'Dispute Escalated',
            'summary' => "Buyer escalated dispute for Order #{$order->order_number}.",
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'subject_label' => $order->order_number,
            'reference' => $order->customer_name,
            'amount_label' => 'PHP ' . number_format((float) $order->total_amount, 2),
        ]);
        $admins = User::where('role', 'super_admin')->get();
        foreach ($admins as $admin) {
            $admin->notify(new DisputeStatusNotification(
                'dispute_escalated',
                'Order Review Requested',
                "Order #{$order->order_number} has been submitted for platform review.",
                route('admin.disputes.index')
            ));
            if ($admin->email) {
                try {
                    $mailer = \Illuminate\Support\Facades\Mail::to($admin->email);
                    $mailable = new \App\Mail\DisputeEscalated($order, $escalationReason ?? 'No reason provided.');
                    if (app()->environment('production') && config('queue.default') !== 'sync') {
                        $mailer->queue($mailable);
                    } else { $mailer->send($mailable); }
                } catch (\Throwable $e) {
                    report($e);
                    \Illuminate\Support\Facades\Log::warning("Failed to send dispute escalation mail to Admin: " . $e->getMessage());
                }
            }
        }
    }
}
