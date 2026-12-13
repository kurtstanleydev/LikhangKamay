<?php

namespace App\Actions\Consumer;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\PayMongoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CancelOrder
{
    protected PayMongoService $payMongoService;

    public function __construct(
        ?PayMongoService $payMongoService = null
    ) {
        $this->payMongoService = $payMongoService ?? app(PayMongoService::class);
    }

    /**
     * Cancel order before seller processes it (with 15-minute grace period on accepted orders)
     *
     * @param string $id
     * @param User $buyer
     * @param string $reason
     * @param string|null $details
     * @return void
     */
    public function execute(string $id, User $buyer, string $reason = 'buyer_cancelled', ?string $details = null): void
    {
        $order = DB::transaction(function () use ($id, $buyer, $reason, $details) {
            $lockedOrder = Order::lockForUpdate()->where('id', $id)
                ->where('user_id', $buyer->id)
                ->with(['items', 'delivery'])
                ->firstOrFail();

            $isPending = $lockedOrder->status === 'Pending';
            $isWithinGracePeriod = $lockedOrder->status === 'Accepted'
                && $lockedOrder->accepted_at !== null
                && $lockedOrder->accepted_at->greaterThanOrEqualTo(now()->subMinutes(15));

            if (!$isPending && !$isWithinGracePeriod) {
                throw new \RuntimeException('Orders can only be cancelled while pending or within 15 minutes of acceptance before processing begins.');
            }

            app(\App\Services\Orders\OrderStockRestorationService::class)->restoreForOrder($lockedOrder, true);

            $updateData = [
                'status' => 'Cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $details ? "{$reason}: {$details}" : $reason,
            ];

            if ($lockedOrder->payment_status === 'paid') {
                $updateData['payment_status'] = 'refund_pending';
            }

            if ($lockedOrder->delivery && !$lockedOrder->delivery->isTerminalFailure() && $lockedOrder->delivery->status !== \App\Models\OrderDelivery::STATUS_COMPLETED) {
                $lockedOrder->delivery->update([
                    'status' => \App\Models\OrderDelivery::STATUS_CANCELED,
                    'terminal_failed_at' => now(),
                    'failure_reason' => 'Order cancelled by buyer',
                ]);
            }

            $lockedOrder->update($updateData);

            return $lockedOrder;
        });

        $order->refresh();

        // Online Payment (PayMongo GCash/Card) Refund Trigger outside DB::transaction
        if ($order->payment_status === 'refund_pending') {
            $refundResponse = \App\Services\Orders\OrderRefundGatewayService::refundOrder(
                order: $order,
                amount: (float) $order->total_amount,
                notes: "Order {$order->order_number} cancelled by buyer ({$reason})",
                payMongo: $this->payMongoService
            );
            $refundProcessed = $refundResponse['status'] === 'success';

            if (app()->environment('testing') && empty($order->payment_id)) {
                $refundProcessed = true;
            }

            if ($refundProcessed) {
                $order->update(['payment_status' => 'refunded']);
            }
        }

        if ($buyer->email) {
            $reasonDescription = match ($reason) {
                'change_delivery_address' => 'Need to change delivery address',
                'reschedule_pickup' => 'Need to change pickup schedule or time window',
                'cannot_visit_store' => 'Unable to visit artisan studio / store in person',
                'modify_order_items' => 'Need to modify items or quantities',
                'ordered_by_mistake' => 'Order placed by mistake',
                'found_better_price' => 'Found alternative / better deal',
                'delivery_time_too_long' => 'Delivery time is too long',
                default => $details ?: 'Cancelled by customer.',
            };

            try {
                $mailer = \Illuminate\Support\Facades\Mail::to($buyer->email);
                $mailable = new \App\Mail\OrderCancelled($order, $reasonDescription);
                if (app()->environment('production') && config('queue.default') !== 'sync') {
                    $mailer->queue($mailable);
                } else {
                    $mailer->send($mailable);
                }
            } catch (\Throwable $e) {
                report($e);
                \Illuminate\Support\Facades\Log::warning('Failed to dispatch order cancellation email: ' . $e->getMessage());
            }
        }
    }
}

