<?php
namespace App\Actions\Consumer;
use App\Models\Order;
use App\Models\User;
use App\Models\Review;
use App\Services\OrderPaymentReconciliationService;
use App\Services\PayMongoService;
use App\Services\OrderLogisticsService;
use App\Services\StorageUrl;
use App\Support\OrderWorkflowHelper;
use Illuminate\Support\Collection;
class GetBuyerOrders {
    private PayMongoService $payMongoService;
    private OrderLogisticsService $orderLogisticsService;
    private OrderPaymentReconciliationService $reconciliationService;
    public function __construct(PayMongoService $payMongoService, OrderLogisticsService $orderLogisticsService, OrderPaymentReconciliationService $reconciliationService) {
        $this->payMongoService = $payMongoService;
        $this->orderLogisticsService = $orderLogisticsService;
        $this->reconciliationService = $reconciliationService;
    }
    public function execute(User $buyer): Collection {
        $this->reconcilePendingOnlinePaymentsForUser($buyer);
        $rawOrders = Order::where('user_id', $buyer->id)->with([
                'items',
                'artisan:id,name,shop_name,city,barangay,street_address',
                'artisan.addresses',
                'delivery.driverEmployee.loginAccount',
                'delivery.driverUser',
                'dispute',
            ])->latest()->get();
        $rawOrders->each(fn ($order) => $order->setRelation('user', $buyer));
        $this->orderLogisticsService->syncVisibleDeliveries($rawOrders->pluck('delivery')->filter());
        $reviewsByProduct = $this->getBuyerReviewsByProduct($buyer->id, $rawOrders);
        $defaultReturnWindowHours = app(\App\Services\PolicyService::class)->getReturnWindowHours();
        return $rawOrders->map(function ($order) use ($reviewsByProduct, $defaultReturnWindowHours) {
            return $this->serializeOrderForBuyer($order, $reviewsByProduct, $defaultReturnWindowHours);
        });
    }
    private function reconcilePendingOnlinePaymentsForUser(User $user): void { $this->reconciliationService->reconcilePendingOrdersForBuyer($user); }
    private function getBuyerReviewsByProduct(int $userId, Collection $orders): Collection {
        $productIds = $orders->flatMap(fn ($order) => $order->items->pluck('product_id'))->filter()->unique()->values();
        if ($productIds->isEmpty()) { return collect(); }
        return Review::query()->where('user_id', $userId)->whereIn('product_id', $productIds)->get()->keyBy('product_id');
    }
    private function serializeOrderForBuyer(Order $order, Collection $reviewsByProduct, int $defaultReturnWindowHours): array {
        $canReturn = false;
        if ($order->status === 'Completed' && $order->warranty_expires_at) { $canReturn = now()->lessThanOrEqualTo($order->warranty_expires_at); }
        $returnWindowHours = $defaultReturnWindowHours;
        if ($order->delivered_at && $order->warranty_expires_at && $order->warranty_expires_at->greaterThan($order->delivered_at)) {
            $diffHours = (int) round($order->delivered_at->diffInMinutes($order->warranty_expires_at) / 60);
            if ($diffHours >= 1) { $returnWindowHours = $diffHours; }
        }
        $replacementInProgress = $order->replacement_started_at !== null && $order->replacement_resolved_at === null;
        $artisanAddress = $order->artisan?->getDefaultAddress();
        $artisanLat = $artisanAddress?->latitude !== null ? (float) $artisanAddress->latitude : null;
        $artisanLng = $artisanAddress?->longitude !== null ? (float) $artisanAddress->longitude : null;
        if ((!$artisanLat || !$artisanLng) && $order->artisan?->city) {
            $cityCentroid = \App\Support\CaviteAddress::getCityCoordinates($order->artisan->city);
            if ($cityCentroid) {
                $artisanLat = $artisanLat ?: (float) $cityCentroid['lat'];
                $artisanLng = $artisanLng ?: (float) $cityCentroid['lng'];
            }
        }
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'date' => $order->created_at->format('M d, Y'),
            'total' => number_format($order->total_amount, 2),
            'status' => $order->status,
            'payment_status' => $order->payment_status ?? 'pending',
            'has_payment_session' => filled($order->paymongo_session_id),
            'payment_method' => $order->payment_method,
            'shipping_method' => $order->shipping_method,
            'pickup_date' => $order->pickup_date?->format('M d, Y') ?? ($order->pickup_date ? (string) $order->pickup_date : null),
            'pickup_time_slot' => $order->pickup_time_slot,
            'pickup_pin' => $order->pickup_pin,
            'pickup_location_snapshot' => $order->pickup_location_snapshot,
            'shipping_address' => $order->shipping_address,
            'shipping_address_type' => $order->shipping_address_type,
            'shipping_latitude' => $order->shipping_latitude !== null ? (float) $order->shipping_latitude : null,
            'shipping_longitude' => $order->shipping_longitude !== null ? (float) $order->shipping_longitude : null,
            'shipping_recipient_name' => $order->shipping_recipient_name,
            'shipping_contact_phone' => $order->shipping_contact_phone,
            'merchandise_subtotal' => number_format((float) $order->merchandise_subtotal, 2),
            'voucher_code' => $order->voucher_code,
            'voucher_discount_amount' => number_format((float) ($order->voucher_discount_amount ?? 0), 2),
            'convenience_fee_amount' => number_format((float) $order->convenience_fee_amount, 2),
            'shipping_fee_amount' => number_format($order->getResolvedShippingFeeAmount(), 2),
            'platform_commission_amount' => number_format($order->getResolvedPlatformCommissionAmount(), 2),
            'seller_net_amount' => number_format($order->getResolvedSellerNetAmount(), 2),
            'vat_type' => $order->vat_type ?? 'vat_exempt',
            'vatable_sales' => (float) ($order->vatable_sales ?? 0.00),
            'vat_amount' => (float) ($order->vat_amount ?? 0.00),
            'vat_exempt_sales' => (float) ($order->vat_exempt_sales ?? 0.00),
            'vat_rate' => (float) ($order->vat_rate ?? 12.00),
            'proof_of_delivery' => StorageUrl::url($order->proof_of_delivery),
            'seller_id' => $order->artisan_id,
            'seller_name' => $order->artisan?->shop_name ?? $order->artisan?->name ?? 'Shop',
            'seller_address' => $order->artisan ? trim(($order->artisan->street_address ? $order->artisan->street_address . ', ' : '') . ($order->artisan->city ?: '')) : null,
            'seller_latitude' => $artisanLat,
            'seller_longitude' => $artisanLng,
            'artisan' => $order->artisan ? [
                'id' => $order->artisan->id,
                'name' => $order->artisan->name,
                'shop_name' => $order->artisan->shop_name,
                'latitude' => $artisanLat,
                'longitude' => $artisanLng,
                'address' => trim(($order->artisan->street_address ? $order->artisan->street_address . ', ' : '') . ($order->artisan->city ?: '')),
            ] : null,
            'receipt_url' => route('my-orders.receipt', $order->id),
            'tracking_number' => $order->tracking_number,
            'shipping_notes' => $order->shipping_notes,
            'delivery' => $order->status === 'Pending' ? null : OrderWorkflowHelper::serializeDelivery($order->delivery, $order->status, $order),
            'cancelled_at' => $order->cancelled_at?->format('M d, Y h:i A'),
            'cancellation_reason' => $order->cancellation_reason,
            'received_at' => $order->received_at?->format('M d, Y h:i A'),
            'warranty_expires_at' => $order->warranty_expires_at?->format('M d, Y h:i A'),
            'warranty_expires_iso' => $order->warranty_expires_at?->toIso8601String(),
            'dispute' => $order->dispute ? [
                'id' => $order->dispute->id,
                'status' => $order->dispute->status,
                'reason' => $order->dispute->reason,
                'damage_reason_code' => $order->dispute->damage_reason_code,
                'policy_version' => $order->dispute->policy_version,
                'criteria_checklist' => $order->dispute->criteria_checklist ?? [],
                'photo_angles' => $order->dispute->photo_angles ?? [],
                'proof_photos' => collect($order->dispute->proof_photos ?? [])->map(fn($p) => StorageUrl::url($p))->filter()->values()->toArray(),
                'seller_response_type' => $order->dispute->seller_response_type,
                'seller_explanation' => $order->dispute->seller_explanation,
                'seller_proposed_description' => $order->dispute->seller_proposed_description,
                'escalation_reason' => $order->dispute->escalation_reason,
                'admin_notes' => $order->dispute->admin_notes,
                'admin_decision' => $order->dispute->admin_decision,
                'resolved_at' => $order->dispute->resolved_at?->format('M d, Y h:i A'),
            ] : null,
            'replacement_resolution_description' => $order->replacement_resolution_description,
            'replacement_started_at' => $order->replacement_started_at?->format('M d, Y h:i A'),
            'replacement_resolved_at' => $order->replacement_resolved_at?->format('M d, Y h:i A'),
            'replacement_in_progress' => $replacementInProgress,
            'created_at_raw' => $order->created_at?->format('M d, Y h:i A'),
            'accepted_at' => $order->accepted_at?->format('M d, Y h:i A'),
            'shipped_at' => $order->shipped_at?->format('M d, Y h:i A'),
            'delivered_at' => $order->delivered_at?->format('M d, Y h:i A'),
            'items' => $order->items->map(function ($item) use ($reviewsByProduct) {
                $existingReview = $reviewsByProduct->get($item->product_id);
                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'is_rated' => $existingReview !== null,
                    'name' => $item->product_name,
                    'img' => StorageUrl::url($item->product_img, '/images/placeholder.svg'),
                    'price' => $item->price,
                    'qty' => $item->quantity,
                    'variant' => $item->variant ?? 'Standard',
                    'review' => $existingReview ? [
                        'id' => $existingReview->id,
                        'rating' => $existingReview->rating,
                        'comment' => $existingReview->comment,
                        'photos' => collect($existingReview->photos ?? [])->map(fn ($photo) => StorageUrl::url($photo))->filter()->values()->all(),
                        'can_manage_review' => true,
                    ] : null,
                ];
            }),
            'can_return' => $canReturn,
            'return_window_hours' => $returnWindowHours,
            'can_cancel' => $order->status === 'Pending' || ($order->status === 'Accepted' && $order->accepted_at && $order->accepted_at->greaterThanOrEqualTo(now()->subMinutes(15))),
            'cancellation_grace_expires_at' => ($order->status === 'Accepted' && $order->accepted_at)
                ? $order->accepted_at->copy()->addMinutes(15)->toIso8601String()
                : null,
        ];
    }
}
