<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Models\Order;
use App\Services\PayMongoService;
use Illuminate\Support\Facades\Log;

class OrderRefundGatewayService
{
    /**
     * Resolve payment_id from checkout session if missing, then execute PayMongo refund outside DB::transaction.
     *
     * @return array{status: string, refund_id: ?string}
     */
    public static function refundOrder(
        Order $order,
        float $amount,
        string $notes,
        ?PayMongoService $payMongo = null,
        string $reason = 'requested_by_customer'
    ): array {
        $payMongo ??= app(PayMongoService::class);

        if (empty($order->payment_id) && !empty($order->paymongo_session_id)) {
            try {
                $session = $payMongo->retrieveCheckoutSession($order->paymongo_session_id);
                $payments = $session['attributes']['payments'] ?? [];
                if (is_array($payments) && !empty($payments)) {
                    $firstPayment = reset($payments);
                    $resolvedPaymentId = $firstPayment['id'] ?? ($firstPayment['attributes']['id'] ?? null);
                    if ($resolvedPaymentId) {
                        $order->payment_id = $resolvedPaymentId;
                        $order->save();
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Failed resolving PayMongo payment_id from session {$order->paymongo_session_id}: " . $e->getMessage());
            }
        }

        if (empty($order->payment_id)) {
            return ['status' => 'skipped', 'refund_id' => null];
        }

        try {
            $amountInCents = (int) round($amount * 100);
            $refundResult = $payMongo->createRefund(
                paymentId: (string) $order->payment_id,
                amountInCents: $amountInCents,
                reason: $reason,
                notes: $notes
            );

            if ($refundResult) {
                $refundId = $refundResult['id'] ?? null;
                Log::info("PayMongo refund created for order {$order->id}", ['refund_id' => $refundId]);
                return ['status' => 'success', 'refund_id' => $refundId];
            }

            Log::warning("PayMongo refund returned empty/failed for order {$order->id}");
            return ['status' => 'failed', 'refund_id' => null];
        } catch (\Throwable $e) {
            Log::warning("PayMongo automated refund exception for order {$order->id}: " . $e->getMessage());
            return ['status' => 'failed', 'refund_id' => null];
        }
    }
}
