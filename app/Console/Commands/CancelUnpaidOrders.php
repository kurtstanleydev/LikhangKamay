<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
class CancelUnpaidOrders extends Command {
    protected $signature = 'orders:cancel-unpaid';
    protected $description = 'Cancel unpaid online orders older than 2 hours';
    public function handle() {
        $this->info('Checking for unpaid orders...');
        $deadline = hrtime(true) + 8_000_000_000;
        $cancelledCount = 0;
        \App\Models\Order::with(['items.product.supply', 'user'])
            ->where('status', 'Pending')
            ->where('payment_status', 'pending')
            ->where('payment_method', '!=', 'COD')
            ->where('created_at', '<', now()->subHours(2))
            ->chunkById(50, function ($orders) use ($deadline, &$cancelledCount) {
                foreach ($orders as $order) {
                    if (hrtime(true) >= $deadline) { return false; }
                    \Illuminate\Support\Facades\DB::transaction(function () use ($order) {
                        app(\App\Services\Orders\OrderStockRestorationService::class)->restoreForOrder($order, false);
                        $order->update(['status' => 'Cancelled', 'shipping_notes' => 'Auto-cancelled due to non-payment.']);
                    });
                    if ($order->user && $order->user->email) {
                        try {
                            \Illuminate\Support\Facades\Mail::to($order->user->email)->queue(new \App\Mail\OrderCancelled($order, 'Auto-cancelled due to non-payment.'));
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::error('Failed to queue auto-cancellation email: ' . $e->getMessage(), ['order_id' => $order->id]);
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
