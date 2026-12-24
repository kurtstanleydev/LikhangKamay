<?php
namespace App\Actions\Seller\Orders;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\User;
use App\Services\AccountingLedgerService;
use App\Services\OrderLogisticsService;
use App\Services\OrderPaymentReconciliationService;
use App\Services\StorageUrl;
use App\Services\VehicleTypeResolver;
use App\Support\OrderWorkflowHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class ListSellerOrders {
    private OrderLogisticsService $orderLogisticsService;
    private OrderPaymentReconciliationService $reconciliationService;
    public function __construct(OrderLogisticsService $orderLogisticsService, OrderPaymentReconciliationService $reconciliationService) {
        $this->orderLogisticsService = $orderLogisticsService;
        $this->reconciliationService = $reconciliationService;
    }
    public function execute(int $sellerId, ?User $seller, array $filters): array {
        $this->reconciliationService->reconcilePendingOrdersForSeller($sellerId);
        $seller?->loadMissing('addresses');
        $hasB2BSupport = \App\Support\SchemaCapabilities::hasTable('order_items')
            && \App\Support\SchemaCapabilities::hasColumn('order_items', 'is_b2b_supply');
        $query = Order::where('artisan_id', $sellerId)->with(array_filter(['items.product.recipes.supply', 'user', 'processedBy:id,name', 'delivery.events', 'dispute', $seller ? null : 'artisan']));
        if ($hasB2BSupport) {
            if (isset($filters['type']) && $filters['type'] === 'b2b') {
                $query->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')));
            } else { $query->whereDoesntHave('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true'))); }
        } elseif (isset($filters['type']) && $filters['type'] === 'b2b') {
            $query->whereRaw('1 = 0');
        }
        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
        $applySearchFilter = function ($q) use ($filters, $like) {
            if (empty($filters['search']) || !is_scalar($filters['search'])) { return; }
            $search = trim((string) $filters['search']);
            if ($search === '') { return; }
            $cleanSearch = preg_replace('/^ORD-/i', '', $search);
            $q->where(function ($sub) use ($search, $cleanSearch, $like) {
                $sub->where('order_number', $like, "%{$search}%")
                    ->orWhere('order_number', $like, "%{$cleanSearch}%")
                    ->orWhere('customer_name', $like, "%{$search}%")
                    ->orWhere('shipping_recipient_name', $like, "%{$search}%")
                    ->orWhere('shipping_contact_phone', $like, "%{$search}%")
                    ->orWhere('shipping_address', $like, "%{$search}%")
                    ->orWhere('tracking_number', $like, "%{$search}%")
                    ->orWhereHas('items', function ($itemQuery) use ($search, $like) {
                        $itemQuery->where('product_name', $like, "%{$search}%")
                                  ->orWhere('variant', $like, "%{$search}%");
                    })
                    ->orWhereHas('user', function ($userQuery) use ($search, $like) {
                        $userQuery->where('name', $like, "%{$search}%")
                                  ->orWhere('email', $like, "%{$search}%")
                                  ->orWhere('phone_number', $like, "%{$search}%");
                    });
            });
        };
        $applySearchFilter($query);
        $startDate = AccountingLedgerService::normalizeCalendarDate($filters['start_date'] ?? null);
        $endDate = AccountingLedgerService::normalizeCalendarDate($filters['end_date'] ?? null);
        if ($startDate !== '') { $query->whereDate('created_at', '>=', $startDate); }
        if ($endDate !== '') { $query->whereDate('created_at', '<=', $endDate); }
        $countsQuery = Order::where('artisan_id', $sellerId);
        if ($hasB2BSupport) { $countsQuery->whereDoesntHave('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true'))); }
        $applySearchFilter($countsQuery);
        if ($startDate !== '') { $countsQuery->whereDate('created_at', '>=', $startDate); }
        if ($endDate !== '') { $countsQuery->whereDate('created_at', '<=', $endDate); }
        $statusRows = $countsQuery->select(['status', DB::raw('COUNT(*) as count'), DB::raw("SUM(CASE WHEN order_type = '" . Order::TYPE_POS_WALKIN . "' THEN 1 ELSE 0 END) as walkin_count")])->groupBy('status')->get();
        $statusCounts = [];
        $walkInCount = 0;
        foreach ($statusRows as $row) {
            $statusCounts[$row->status] = (int) $row->count;
            $walkInCount += (int) ($row->walkin_count ?? 0);
        }
        $tabCounts = [
            'Pending' => $statusCounts['Pending'] ?? 0,
            'Accepted' => $statusCounts['Accepted'] ?? 0,
            'Processing' => $statusCounts['Processing'] ?? 0,
            'Shipped' => $statusCounts['Shipped'] ?? 0,
            'To Pickup' => $statusCounts['Ready for Pickup'] ?? 0,
            'Walk-In' => $walkInCount,
            'Delivered' => $statusCounts['Delivered'] ?? 0,
            'Returns' => $statusCounts['Refund/Return'] ?? 0,
            'Completed' => $statusCounts['Completed'] ?? 0,
            'Cancelled' => ($statusCounts['Cancelled'] ?? 0) + ($statusCounts['Rejected'] ?? 0),
            'paymentHoldCount' => Order::where('artisan_id', $sellerId)
                ->when($hasB2BSupport, fn($q) => $q->whereDoesntHave('items', fn($iq) => $iq->where('is_b2b_supply', DB::raw('true'))))
                ->where('payment_method', '!=', 'COD')->where('payment_status', '!=', 'paid')->where('status', 'Accepted')->count(),
            'hasActiveCourierTracking' => Order::where('artisan_id', $sellerId)
                ->when($hasB2BSupport, fn($q) => $q->whereDoesntHave('items', fn($iq) => $iq->where('is_b2b_supply', DB::raw('true'))))
                ->where('shipping_method', 'Delivery')
                ->whereHas('delivery', function ($q) {
                    $q->where(function ($sub) {
                        $sub->whereNotNull('external_order_id')->orWhere('provider', OrderDelivery::PROVIDER_IN_HOUSE);
                    })->whereNotIn(DB::raw('UPPER(status)'), ['COMPLETED', 'CANCELED', 'REJECTED', 'EXPIRED']);
                })->exists(),
        ];
        if ((empty($filters['search']) || !is_scalar($filters['search'])) && !empty($filters['status']) && is_scalar($filters['status']) && $filters['status'] !== 'All') {
            if ($filters['status'] === 'Cancelled') {
                $query->whereIn('status', ['Cancelled', 'Rejected']);
            } elseif ($filters['status'] === 'To Pickup') {
                $query->where('status', 'Ready for Pickup');
            } elseif ($filters['status'] === 'Walk-In') {
                $query->where('order_type', Order::TYPE_POS_WALKIN);
            } elseif ($filters['status'] === 'Returns') {
                $query->where('status', 'Refund/Return');
            } else { $query->where('status', $filters['status']); }
        }
        if (!empty($filters['payment_method']) && is_scalar($filters['payment_method']) && $filters['payment_method'] !== 'all') {
            $pm = strtolower((string) $filters['payment_method']);
            if ($pm === 'paymongo') {
                $query->where(function ($oq) {
                    $oq->whereNull('order_type')->orWhere('order_type', '!=', Order::TYPE_POS_WALKIN);
                })
                ->whereNotIn('payment_method', ['POS Cash', 'POS GCash', 'POS Maya'])
                ->where(function ($q) use ($like) {
                    $q->where('payment_method', $like, '%paymongo%')->orWhere('payment_method', $like, '%e-wallet%')->orWhere('payment_method', $like, '%gcash%')->orWhere('payment_method', $like, '%maya%');
                });
            } elseif ($pm === 'card') {
                $query->where(function ($q) use ($like) {
                    $q->where('payment_method', $like, '%card%')->orWhere('payment_method', $like, '%credit%')->orWhere('payment_method', $like, '%debit%');
                });
            } elseif ($pm === 'manual') {
                $query->where(function ($q) use ($like) {
                    $q->where('payment_method', $like, '%manual%')->orWhere('payment_method', $like, '%cod%')->orWhere('payment_method', $like, '%bank%')->orWhere('payment_method', 'POS Cash');
                });
            } elseif ($pm === 'pos') {
                $query->where(function ($q) {
                    $q->where('order_type', Order::TYPE_POS_WALKIN)->orWhereIn('payment_method', ['POS Cash', 'POS GCash', 'POS Maya']);
                });
            }
        }
        if (!empty($filters['fulfillment_type']) && is_scalar($filters['fulfillment_type']) && $filters['fulfillment_type'] !== 'all') {
            $ft = strtolower((string) $filters['fulfillment_type']);
            if ($ft === 'lalamove') {
                $query->whereHas('delivery', function ($q) {
                    $q->whereNotNull('external_order_id');
                });
            } elseif ($ft === 'express') {
                $query->where('shipping_method', 'Delivery');
            } elseif ($ft === 'pickup') {
                $query->where(function ($q) {
                    $q->where('shipping_method', 'Pick Up')->orWhere('shipping_method', 'Pickup')->orWhere('status', 'Ready for Pickup');
                });
            }
        }
        if (!empty($filters['flagged']) && $filters['flagged'] === 'flagged') {
            $query->where(function ($q) {
                $q->where('status', 'Refund/Return')->orWhereHas('dispute');
            });
        }
        if (!empty($filters['quick_filter'])) {
            $qf = $filters['quick_filter'];
            if ($qf === 'urgent') {
                $query->whereIn('status', ['Pending', 'Refund/Return']);
            } elseif ($qf === 'payment_hold') {
                $query->where('payment_method', '!=', 'COD')->where('payment_status', '!=', 'paid')->where('status', 'Accepted');
            } elseif ($qf === 'live_courier') {
                $query->where('shipping_method', 'Delivery')
                    ->whereHas('delivery', function ($q) {
                        $q->where(function ($sub) {
                            $sub->whereNotNull('external_order_id')->orWhere('provider', OrderDelivery::PROVIDER_IN_HOUSE);
                        })->whereNotIn(DB::raw('UPPER(status)'), ['COMPLETED', 'CANCELED', 'REJECTED', 'EXPIRED']);
                    });
            } elseif ($qf === 'returns') {
                $query->where('status', 'Refund/Return');
            }
        }
        $query->orderBy('created_at', 'desc');
        $paginator = $query->paginate(15)->withQueryString();
        $this->orderLogisticsService->syncVisibleDeliveries($paginator->getCollection()->pluck('delivery')->filter());
        $sellerDefaultAddress = $seller?->getDefaultAddress();
        $sellerLat = $sellerDefaultAddress?->latitude !== null ? (float) $sellerDefaultAddress->latitude : null;
        $sellerLng = $sellerDefaultAddress?->longitude !== null ? (float) $sellerDefaultAddress->longitude : null;
        if ((!$sellerLat || !$sellerLng) && $seller?->city) {
            $cityCentroid = \App\Support\CaviteAddress::getCityCoordinates($seller->city);
            if ($cityCentroid) {
                $sellerLat = $sellerLat ?: (float) $cityCentroid['lat'];
                $sellerLng = $sellerLng ?: (float) $cityCentroid['lng'];
            }
        }
        $paginator->through(function ($order) use ($seller, $sellerLat, $sellerLng) {
            if ($seller && !$order->relationLoaded('artisan')) { $order->setRelation('artisan', $seller); }
            $bookingRequirements = OrderWorkflowHelper::lalamoveBookingRequirements($order, $seller);
            $vehicleInfo = app(VehicleTypeResolver::class)->resolveForItems($order->items);
            return [
                'id' => $order->order_number,
                'db_id' => $order->id,
                'order_number' => $order->order_number,
                'order_type' => $order->order_type ?? Order::TYPE_ONLINE,
                'date' => $order->created_at->format('M d, Y - h:i A'),
                'customer' => $order->customer_name,
                'customer_avatar' => $order->user?->avatar_url,
                'user_id' => $order->user_id,
                'status' => $order->status,
                'payment_status' => $order->payment_status ?? 'pending',
                'payment_method' => $order->payment_method,
                'total' => number_format($order->total_amount, 2),
                'total_amount' => (float) $order->total_amount,
                'merchandise_subtotal' => (float) $order->merchandise_subtotal,
                'voucher_code' => $order->voucher_code,
                'voucher_discount_amount' => (float) ($order->voucher_discount_amount ?? 0),
                'convenience_fee_amount' => (float) $order->convenience_fee_amount,
                'shipping_fee_amount' => $order->getResolvedShippingFeeAmount(),
                'vehicle_info' => $vehicleInfo,
                'total_weight_kg' => (float) ($vehicleInfo['total_weight_kg'] ?? 0),
                'recommended_vehicle' => $vehicleInfo['label'] ?? 'Motorcycle',
                'platform_commission_amount' => $order->getResolvedPlatformCommissionAmount(),
                'seller_net_amount' => $order->getResolvedSellerNetAmount(),
                'vat_type' => $order->vat_type ?? 'vat_exempt',
                'vatable_sales' => (float) ($order->vatable_sales ?? 0.00),
                'vat_amount' => (float) ($order->vat_amount ?? 0.00),
                'vat_exempt_sales' => (float) ($order->vat_exempt_sales ?? 0.00),
                'vat_rate' => (float) ($order->vat_rate ?? 12.00),
                'shipping_address' => $order->shipping_address,
                'shipping_address_type' => $order->shipping_address_type,
                'shipping_recipient_name' => $order->shipping_recipient_name,
                'shipping_contact_phone' => $order->shipping_contact_phone,
                'shipping_latitude' => $order->shipping_latitude ? (float) $order->shipping_latitude : null,
                'shipping_longitude' => $order->shipping_longitude ? (float) $order->shipping_longitude : null,
                'shipping_method' => $order->shipping_method,
                'artisan' => [
                    'shop_name' => $seller->shop_name ?: $seller->name,
                    'city' => $seller->city,
                    'address' => trim(($seller->street_address ?? '') . ' ' . ($seller->city ?? 'Dasmariñas')),
                    'latitude' => $sellerLat,
                    'longitude' => $sellerLng,
                ],
                'pickup_date' => $order->pickup_date?->format('M d, Y') ?? ($order->pickup_date ? (string) $order->pickup_date : null),
                'pickup_time_slot' => $order->pickup_time_slot,
                'pickup_pin' => $order->pickup_pin,
                'pickup_location_snapshot' => $order->pickup_location_snapshot,
                'shipping_notes' => $order->shipping_notes,
                'tracking_number' => $order->tracking_number,
                'proof_of_delivery' => StorageUrl::url($order->proof_of_delivery),
                'cancelled_at' => $order->cancelled_at?->format('M d, Y h:i A'),
                'cancellation_reason' => $order->cancellation_reason,
                'delivery' => $order->status === 'Pending' ? null : OrderWorkflowHelper::serializeDelivery($order->delivery, $order->status, $order),
                'timeline' => OrderWorkflowHelper::buildOrderTimeline($order),
                'can_book_lalamove' => in_array($order->status, ['Accepted', 'Processing'], true)
                    && $order->shipping_method === 'Delivery'
                    && $order->delivery?->external_order_id === null,
                'lalamove_booking_ready' => empty($bookingRequirements),
                'lalamove_booking_requirements' => $bookingRequirements,
                'return_reason' => $order->return_reason,
                'return_proof_image' => StorageUrl::url($order->return_proof_image),
                'dispute' => $order->dispute ? [
                    'id' => $order->dispute->id,
                    'status' => $order->dispute->status,
                    'reason' => $order->dispute->reason,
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
                'replacement_in_progress' => $order->replacement_started_at !== null && $order->replacement_resolved_at === null,
                'items' => $order->items->map(function ($item) {
                    return [
                        'name' => $item->product_name,
                        'variant' => $item->variant ?? 'Standard',
                        'qty' => $item->quantity,
                        'price' => $item->price,
                        'weight' => $item->product?->weight ? (float) $item->product->weight : null,
                        'img' => StorageUrl::url($item->product_img, '/images/placeholder.svg'),
                        'is_b2b_supply' => (bool) ($item->is_b2b_supply || $item->product?->is_b2b_supply),
                        'supply_unit' => $item->supply_unit ?: ($item->product?->supply_unit ?: 'pcs'),
                        'production_method' => $item->product?->production_method,
                        'recipes' => $item->product?->recipes->map(fn($r) => [
                            'supply_id' => $r->supply_id,
                            'supply_name' => $r->supply?->name,
                            'supply_unit' => $r->supply?->unit,
                            'supply_quantity' => $r->supply?->quantity,
                            'quantity_required' => $r->quantity_required,
                        ]),
                    ];
                }),
            ];
        });
        return ['orders' => $paginator, 'tabCounts' => $tabCounts];
    }
}
