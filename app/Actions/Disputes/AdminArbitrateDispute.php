<?php

namespace App\Actions\Disputes;

use App\Models\Order;
use App\Models\Dispute;
use App\Models\User;
use App\Models\SellerActivityLog;
use App\Models\PlatformActivity;
use App\Notifications\DisputeStatusNotification;
use App\Mail\RefundProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;

class AdminArbitrateDispute
{
    /**
     * Execute admin arbitration.
     *
     * @param string $disputeId
     * @param string $decision
     * @param string $adminNotes
     * @param User $actor
     * @return void
     * @throws \Exception
     */
    public function execute(string $disputeId, string $decision, string $adminNotes, User $actor): void
    {
        Gate::authorize('admin-action');

        $arbitrationData = DB::transaction(function () use ($disputeId, $decision, $adminNotes) {
            $dispute = Dispute::lockForUpdate()->findOrFail($disputeId);
            $order = Order::lockForUpdate()->findOrFail($dispute->order_id);

            if ($dispute->status !== 'escalated') {
                throw new \Exception('This dispute is not escalated for arbitration.');
            }

            $wasOnlinePayment = $order->payment_id || ($order->payment_status === 'paid' && $order->payment_method !== 'COD');

            if ($decision === 'refund' || $decision === 'partial_refund') {
                $isPartial = $decision === 'partial_refund';

                // Refund order
                $dispute->update([
                    'status' => 'resolved_refunded',
                    'admin_decision' => $decision,
                    'admin_notes' => $adminNotes,
                    'resolved_at' => now(),
                ]);

                if ($isPartial) {
                    $halfSellerNet = round(((float) $order->seller_net_amount) * 0.5, 2);
                    $order->update([
                        'status' => 'Completed',
                        'payment_status' => 'partially_refunded',
                        'seller_net_amount' => $halfSellerNet,
                    ]);
                } else {
                    $order->update([
                        'status' => 'Refunded',
                        'payment_status' => 'refunded',
                    ]);
                }
            } elseif ($decision === 'reject') {
                // Reject claim, restore order status back to Completed
                $dispute->update([
                    'status' => 'resolved_rejected',
                    'admin_decision' => 'reject',
                    'admin_notes' => $adminNotes,
                    'resolved_at' => now(),
                ]);

                $order->update([
                    'status' => 'Completed',
                ]);
            }

            return [$dispute, $order, $wasOnlinePayment];
        });

        /** @var Dispute $dispute */
        /** @var Order $order */
        [$dispute, $order, $wasOnlinePayment] = $arbitrationData;

        $dispute->refresh();
        $order->refresh();
        $order->loadMissing('user');

        $refundGatewayStatus = 'skipped';
        $refundGatewayId = null;

        if ($decision === 'refund' || $decision === 'partial_refund') {
            $isPartial = $decision === 'partial_refund';
            $refundMultiplier = $isPartial ? 0.5 : 1.0;
            $targetRefundAmount = round(((float) $order->total_amount) * $refundMultiplier, 2);

            // Trigger PayMongo automated refund for online payment outside DB::transaction
            if ($order->payment_id || $wasOnlinePayment) {
                $refundResponse = \App\Services\Orders\OrderRefundGatewayService::refundOrder(
                    order: $order,
                    amount: $targetRefundAmount,
                    notes: "Order {$order->order_number} arbitrated " . ($isPartial ? "partial (50%) refund" : "full refund") . " approved by admin: {$adminNotes}"
                );
                $refundGatewayStatus = $refundResponse['status'];
                $refundGatewayId = $refundResponse['refund_id'];
            }

            // Notify buyer and seller
            $buyer = $order->user;
            if ($buyer) {
                $noticeTitle = $isPartial ? "Partial Refund Approved: Order #{$order->order_number}" : "Refund Approved: Order #{$order->order_number}";
                $noticeMsg = $isPartial 
                    ? "Platform support approved a 50% partial refund (PHP " . number_format($targetRefundAmount, 2) . ") for Order #{$order->order_number}. Funds will return to your account."
                    : "Platform support approved a full refund for Order #{$order->order_number}. Funds will be refunded to your original payment method.";
                $buyer->notify(new DisputeStatusNotification(
                    'dispute_arbitrated_refund',
                    $noticeTitle,
                    $noticeMsg,
                    route('my-orders.index')
                ));
                \App\Support\SafeMailer::sendSilently($buyer->email, new RefundProcessed($order));
            }

            $seller = User::withTrashed()->find($order->artisan_id);
            if ($seller) {
                $sellerNoticeTitle = $isPartial ? "Dispute Settled: Partial Refund (PHP " . number_format($targetRefundAmount, 2) . ")" : "Refund Issued: Order #{$order->order_number}";
                $sellerNoticeMsg = $isPartial
                    ? "Platform support settled the dispute for Order #{$order->order_number} with a 50% split. PHP " . number_format($targetRefundAmount, 2) . " has been released to your shop."
                    : "Platform support approved a full refund for Order #{$order->order_number}. Escrow funds have been returned to the customer.";
                $seller->notify(new DisputeStatusNotification(
                    'dispute_arbitrated_refund',
                    $sellerNoticeTitle,
                    $sellerNoticeMsg,
                    route('orders.index')
                ));
            }

            // Log activity
            SellerActivityLog::recordEvent([
                'seller_owner_id' => $order->artisan_id,
                'actor_user_id' => $actor->id,
                'actor_type' => 'system',
                'category' => 'operations',
                'module' => 'orders',
                'event_type' => $isPartial ? 'dispute_arbitrated_partial_refund' : 'dispute_arbitrated_refund',
                'severity' => 'warning',
                'status' => 'refunded',
                'title' => $isPartial ? 'Partial Refund Settled' : 'Refund Approved',
                'summary' => "Platform support approved " . ($isPartial ? "a 50% partial refund" : "a full refund") . " for Order #{$order->order_number}.",
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'subject_label' => $order->order_number,
                'reference' => $order->customer_name,
                'amount_label' => 'PHP ' . number_format($targetRefundAmount, 2),
            ]);
        } elseif ($decision === 'reject') {
            // Reject claim, restore order status back to Completed
            // Notify buyer and seller
            $buyer = $order->user;
            if ($buyer) {
                $buyer->notify(new DisputeStatusNotification(
                    'dispute_arbitrated_rejected',
                    "Return Request Closed: Order #{$order->order_number}",
                    "Platform support reviewed Order #{$order->order_number} and concluded the return request. Funds have been released to the artisan.",
                    route('my-orders.index')
                ));
                \App\Support\SafeMailer::sendSilently($buyer->email, new \App\Mail\DisputeArbitratedSellerWins($order, $adminNotes));
            }

            $seller = User::withTrashed()->find($order->artisan_id);
            if ($seller) {
                $seller->notify(new DisputeStatusNotification(
                    'dispute_arbitrated_rejected',
                    "Return Review Concluded: Funds Released",
                    "Platform support closed the return review for Order #{$order->order_number} in your favor. Funds have been released to your shop balance.",
                    route('orders.index')
                ));
            }

            // Log activity
            SellerActivityLog::recordEvent([
                'seller_owner_id' => $order->artisan_id,
                'actor_user_id' => $actor->id,
                'actor_type' => 'system',
                'category' => 'operations',
                'module' => 'orders',
                'event_type' => 'dispute_arbitrated_rejected',
                'severity' => 'info',
                'status' => 'completed',
                'title' => 'Dispute Closed (Funds Released)',
                'summary' => "Platform support closed the dispute for Order #{$order->order_number} and released escrow funds to the shop.",
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'subject_label' => $order->order_number,
                'reference' => $order->customer_name,
                'amount_label' => 'PHP ' . number_format((float) $order->total_amount, 2),
            ]);
        }

        PlatformActivity::create([
            'user_id' => $actor->id,
            'action' => 'dispute_arbitrated',
            'description' => "Super Admin arbitrated dispute #{$disputeId} with decision '{$decision}' for Order #{$order->order_number}.",
            'metadata' => [
                'dispute_id' => $disputeId,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'decision' => $decision,
                'refund_gateway_status' => $refundGatewayStatus,
                'refund_gateway_id' => $refundGatewayId,
            ],
        ]);
    }
}
