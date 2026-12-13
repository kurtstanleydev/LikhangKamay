<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CancelUnpaidOrders extends Command
{
    protected $signature = 'orders:cancel-unpaid';
    protected $description = 'Cancel unpaid online orders older than 2 hours';

    public function handle()
    {
        $this->info('Checking for unpaid orders...');
        $deadline = hrtime(true) + 8_000_000_000;
        $cancelledCount = 0;

        // Find non-COD orders that are still pending and older than 2 hours.
        \App\Models\Order::with(['items.product.supply', 'user'])
            ->where('status', 'Pending')
            ->where('payment_status', 'pending')
            ->where('payment_method', '!=', 'COD') // Only affects non-COD
            ->where('created_at', '<', now()->subHours(2))
            ->chunkById(50, function ($orders) use ($deadline, &$cancelledCount) {
                foreach ($orders as $order) {
                    if (hrtime(true) >= $deadline) {
                        return false;
                    }

                    /** @var \App\Models\Order $order */
                    \Illuminate\Support\Facades\DB::transaction(function () use ($order) {
                        // 1. Restore Stock & Promotions
                        foreach ($order->items as $item) {
                            $product = $item->product;
                            if ($product) {
                                $product->increment('stock', $item->quantity);

                                if ($product->track_as_supply && $product->supply) {
                                    $product->supply->update(['quantity' => $product->fresh()->stock]);
                                }

                                $targetDiscountId = $item->discount_id ?: ($product->has_discount && $product->discount_info ? ($product->discount_info['id'] ?? null) : null);
                                if ($targetDiscountId) {
                                    $discount = \App\Models\Discount::find($targetDiscountId);
                                    $maxLimit = $discount?->max_purchase_limit ?? ($product->discount_info['max_purchase_limit'] ?? null);
                                    $promoCount = ($maxLimit !== null && $maxLimit > 0) ? min($item->quantity, $maxLimit) : $item->quantity;
                                    if ($promoCount > 0) {
                                        \App\Models\Discount::where('id', $targetDiscountId)
                                            ->where('promo_sold', '>=', $promoCount)
                                            ->decrement('promo_sold', $promoCount);
                                    }
                                }
                            }
                        }

                        // 2. Mark as Cancelled
                        $order->update([
                            'status' => 'Cancelled',
                            'shipping_notes' => 'Auto-cancelled due to non-payment.',
                        ]);
                    });

                    // 3. Queue email notification outside of transaction
                    if ($order->user && $order->user->email) {
                        try {
                            \Illuminate\Support\Facades\Mail::to($order->user->email)->queue(new \App\Mail\OrderCancelled($order, 'Auto-cancelled due to non-payment.'));
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::error('Failed to queue auto-cancellation email: ' . $e->getMessage(), [
                                'order_id' => $order->id,
                            ]);
                        }
                    }

                    $cancelledCount++;
                    $this->info("Cancelled Order #{$order->order_number}");
                }

                return true;
            });

        if ($cancelledCount === 0) {
            $this->info('No unpaid orders to cancel.');
            return;
        }

        $this->info('Done.');
    }
}
