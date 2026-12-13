<?php

namespace App\Actions\Consumer;

use App\Models\Order;
use App\Models\User;
use App\Mail\OrderDelivered;
use App\Services\OrderFinanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ReceiveOrder
{
    private OrderFinanceService $orderFinanceService;

    public function __construct(OrderFinanceService $orderFinanceService)
    {
        $this->orderFinanceService = $orderFinanceService;
    }

    /**
     * Confirm buyer order receipt
     *
     * @param string $id Order ID (database id)
     * @param User $buyer
     * @return string Success message
     */
    public function execute(string $id, User $buyer): string
    {
        $successMessage = '';

        DB::transaction(function () use ($id, $buyer, &$successMessage) {
            $order = Order::lockForUpdate()
                ->where(function ($q) use ($id) {
                    if (is_numeric($id)) {
                        $q->where('order_number', (string) $id)->orWhere('id', (int) $id);
                    } else {
                        $q->where('order_number', (string) $id);
                    }
                })
                ->where('user_id', $buyer->id)
                ->firstOrFail();

            if ($order->status !== 'Delivered') {
                throw new \RuntimeException('You can confirm receipt only after the order is marked as delivered.');
            }

            if ($order->payment_method !== 'COD' && $order->payment_status !== 'paid') {
                throw new \RuntimeException('Cannot confirm receipt until payment is completed.');
            }

            $resolvedWindowHours = app(\App\Services\PolicyService::class)->resolveDeliveryWindowHoursForOrder($order);
            $updateData = [
                'status' => 'Completed',
                'received_at' => now(),
                'warranty_expires_at' => now()->addHours($resolvedWindowHours),
            ];

            if ($order->replacement_started_at !== null && $order->replacement_resolved_at === null) {
                $updateData['replacement_resolved_at'] = now();
            }

            if ($order->payment_method === 'COD') {
                $updateData['payment_status'] = 'paid';
            }

            $order->update($updateData);
            $order->refresh();

            foreach ($order->items as $item) {
                $product = \App\Models\Product::lockForUpdate()->find($item->product_id);
                if ($product) {
                    $product->increment('sold', $item->quantity);
                    $product->refresh();
                }
            }

            $this->orderFinanceService->settleCompletedOrder($order);

            // Auto-restock purchasing artisan's studio supply inventory for B2B materials
            app(\App\Actions\Seller\Procurement\SyncDeliveredB2BSupplies::class)->execute($order, $buyer);

            $order->load('items');
            if ($buyer->email) {
                \App\Support\SafeMailer::sendSilently(
                    $buyer->email,
                    new OrderDelivered($order),
                    'order_delivered',
                    ['order_id' => $order->id, 'order_number' => $order->order_number]
                );
            }

            $windowLabel = $resolvedWindowHours % 24 === 0
                ? (($resolvedWindowHours / 24) === 1 ? '1 day' : ($resolvedWindowHours / 24) . ' days')
                : "{$resolvedWindowHours} hours";
            $successMessage = $order->replacement_started_at !== null && $order->replacement_resolved_at !== null
                ? 'Replacement received and order marked as completed.'
                : "Order marked as received! You have {$windowLabel} to request a return if needed.";
        });
        try {
            $freshOrder = Order::where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('order_number', (string) $id)->orWhere('id', (int) $id);
                } else {
                    $q->where('order_number', (string) $id);
                }
            })->first();
            if ($freshOrder && $freshOrder->status === 'Completed') {
                app(\App\Actions\Seller\Chat\SendOrderCompletionAutoReply::class)->execute($freshOrder);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $successMessage;
    }
}
