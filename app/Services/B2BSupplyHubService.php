<?php
declare(strict_types=1);
namespace App\Services;
use App\Events\ProductWholesaleSettingsUpdated;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Actions\Seller\SupplyHub\FetchB2BCatalog;
use App\Services\OrderFinanceService;
use App\Services\StorageUrl;
use App\Services\VehicleTypeResolver;
use App\Support\OrderWorkflowHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
class B2BSupplyHubService {
    public const SUPPLY_CATEGORIES = FetchB2BCatalog::SUPPLY_CATEGORIES;
    public const SUPPLY_UNITS = [
        'pcs' => 'Pieces (pcs)',
        'kg' => 'Kilograms (kg)',
        'bag' => 'Bags (e.g. 25kg sack)',
        'sack' => 'Sacks (e.g. 50kg industrial sack)',
        'drum' => 'Drums (e.g. 200L chemical/glaze drum)',
        'crate' => 'Crates / Pallets',
        'box' => 'Boxes / Cartons',
        'bundle' => 'Bundles (e.g. wood planks)',
        'liters' => 'Liters / Liquid bottles',
        'set' => 'Sets',
    ];
    public function __construct(private readonly VehicleTypeResolver $vehicleTypeResolver) {}
    public function getMyListingsData(User $actor): array {
        $activeOrdersCount = Order::where('user_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count();
        $wholesaleSalesCount = Order::where('artisan_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count();
        $products = Product::where('user_id', $actor->id)->select([
                'id', 'name', 'sku', 'category', 'price', 'stock',
                'weight', 'is_b2b_supply', 'moq', 'wholesale_price',
                'wholesale_min_qty', 'supply_unit', 'cover_photo_path',
                'gallery_paths', 'created_at',
            ])
            ->orderByDesc('is_b2b_supply')
            ->latest()
            ->get()
            ->map(function (Product $product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'category' => $product->category,
                    'price' => (float) $product->price,
                    'stock' => (int) $product->stock,
                    'weight' => (float) ($product->weight ?? 1.0),
                    'is_b2b_supply' => (bool) $product->is_b2b_supply,
                    'moq' => (int) ($product->moq ?: 1),
                    'wholesale_price' => $product->wholesale_price !== null ? (float) $product->wholesale_price : null,
                    'wholesale_min_qty' => $product->wholesale_min_qty ? (int) $product->wholesale_min_qty : null,
                    'supply_unit' => $product->supply_unit ?: 'pcs',
                    'img' => $product->img,
                ];
            });
        return [
            'products' => $products,
            'availableCategories' => self::SUPPLY_CATEGORIES,
            'availableUnits' => self::SUPPLY_UNITS,
            'activeOrdersCount' => $activeOrdersCount,
            'openOrdersCount' => $activeOrdersCount,
            'wholesaleSalesCount' => $wholesaleSalesCount,
        ];
    }
    public function updateProductWholesaleSettings(User $actor, Product $product, array $validated): string {
        $product->update([
            'is_b2b_supply' => $validated['is_b2b_supply'],
            'moq' => $validated['moq'] ?? 1,
            'wholesale_price' => $validated['wholesale_price'] ?? null,
            'wholesale_min_qty' => $validated['wholesale_min_qty'] ?? null,
            'supply_unit' => $validated['supply_unit'] ?? ($product->supply_unit ?: 'pcs'),
        ]);
        $isListed = (bool) $validated['is_b2b_supply'];
        ProductWholesaleSettingsUpdated::dispatch($product, $actor, $validated, $isListed);
        return $isListed
            ? "Published \"{$product->name}\" to peer studio supplies."
            : "Unpublished \"{$product->name}\" from peer studio supplies.";
    }
    public function getCartData(User $actor): array {
        $myPublishedCount = Product::where('user_id', $actor->id)->where('is_b2b_supply', DB::raw('true'))->count();
        $activeOrdersCount = Order::where('user_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count();
        $cart = (array) Session::get('cart', []);
        return ['cart' => $cart, 'myPublishedCount' => $myPublishedCount, 'activeOrdersCount' => $activeOrdersCount, 'openOrdersCount' => $activeOrdersCount, 'pricing' => OrderFinanceService::getPricingData()];
    }
    public function getCheckoutData(User $actor, array $items): array {
        $myPublishedCount = Product::where('user_id', $actor->id)->where('is_b2b_supply', DB::raw('true'))->count();
        $activeOrdersCount = Order::where('user_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count();
        return [
            'items' => $items,
            'pricing' => OrderFinanceService::getPricingData(),
            'myPublishedCount' => $myPublishedCount,
            'activeOrdersCount' => $activeOrdersCount,
            'openOrdersCount' => $activeOrdersCount,
            'userAddresses' => $actor->addresses,
        ];
    }
    public function getSourcingOrdersData(User $actor, Request $request): array {
        $statusFilter = $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));
        $query = Order::with(['items.product', 'seller', 'delivery'])->where('user_id', $actor->id)->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->latest();
        if ($search !== '') {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('order_number', $like, "%{$search}%")
                  ->orWhereHas('items', function ($iq) use ($search, $like) {
                      $iq->where('product_name', $like, "%{$search}%");
                  });
            });
        }
        if ($statusFilter !== 'all') {
            if ($statusFilter === 'active') {
                $query->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup']);
            } elseif ($statusFilter === 'delivered') {
                $query->where('status', 'Delivered');
            } elseif ($statusFilter === 'completed') {
                $query->where('status', 'Completed');
            } elseif ($statusFilter === 'cancelled') {
                $query->whereIn('status', ['Cancelled', 'Refunded']);
            }
        }
        $orders = $query->paginate(8)->withQueryString();
        $orders->through(function ($order) {
            $merchandiseSubtotal = (float) ($order->merchandise_subtotal ?? $order->items->sum(fn($i) => ($i->price ?? $i->unit_price ?? 0) * $i->quantity));
            $shippingFee = $order->getResolvedShippingFeeAmount();
            $convenienceFee = (float) ($order->convenience_fee_amount ?? 0);
            $totalAmount = (float) ($order->total_amount ?? ($merchandiseSubtotal + $shippingFee + $convenienceFee));
            return [
                'id' => $order->order_number ?: (string)$order->id,
                'db_id' => $order->id,
                'order_number' => $order->order_number ?: (string)$order->id,
                'date' => $order->created_at ? $order->created_at->format('M d, Y - h:i A') : 'Recent',
                'supplier_name' => $order->seller?->shop_name ?: ($order->seller?->name ?: 'Peer Artisan Studio'),
                'supplier_shop_name' => $order->seller?->shop_name,
                'supplier_avatar' => $order->seller?->avatar_url,
                'supplier_city' => $order->seller?->city,
                'supplier_id' => $order->artisan_id ?: $order->seller_id ?: $order->seller?->id,
                'status' => $order->status,
                'payment_status' => $order->payment_status ?? 'paid',
                'has_payment_session' => filled($order->paymongo_session_id),
                'payment_method' => $order->payment_method ?? 'Direct Payout',
                'total' => number_format($totalAmount, 2),
                'total_amount' => $totalAmount,
                'merchandise_subtotal' => $merchandiseSubtotal,
                'shipping_fee_amount' => $shippingFee,
                'convenience_fee_amount' => $convenienceFee,
                'shipping_address' => $order->shipping_address,
                'shipping_contact_phone' => $order->shipping_contact_phone,
                'shipping_method' => $order->shipping_method,
                'shipping_notes' => $order->shipping_notes,
                'tracking_number' => $order->tracking_number ?: $order->delivery?->tracking_number,
                'delivery' => $order->status === 'Pending' ? null : OrderWorkflowHelper::serializeDelivery($order->delivery, $order->status, $order),
                'timeline' => OrderWorkflowHelper::buildOrderTimeline($order),
                'items' => $order->items->map(fn($item) => [
                    'id' => $item->id,
                    'name' => $item->product_name ?: $item->name,
                    'variant' => $item->variant ?? 'Standard',
                    'qty' => $item->quantity,
                    'price' => (float) ($item->price ?? $item->unit_price ?? 0),
                    'supply_unit' => $item->supply_unit ?: ($item->product?->supply_unit ?: 'pcs'),
                    'img' => StorageUrl::url($item->product_img ?: $item->product?->cover_photo_path, '/images/placeholder.svg'),
                ])->all(),
            ];
        });
        $statusCounts = Order::where('user_id', $actor->id)->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->selectRaw("
                SUM(CASE WHEN status IN ('Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup') THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'Delivered' THEN 1 ELSE 0 END) as delivered_count,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed_count,
                SUM(CASE WHEN status IN ('Cancelled', 'Refunded') THEN 1 ELSE 0 END) as cancelled_count
            ")->first();
        $activeOrdersCount = (int) ($statusCounts->active_count ?? 0);
        $deliveredOrdersCount = (int) ($statusCounts->delivered_count ?? 0);
        $completedOrdersCount = (int) ($statusCounts->completed_count ?? 0);
        $cancelledOrdersCount = (int) ($statusCounts->cancelled_count ?? 0);
        $openOrdersCount = $activeOrdersCount + $deliveredOrdersCount;
        $myPublishedCount = Product::where('user_id', $actor->id)->where('is_b2b_supply', DB::raw('true'))->count();
        $wholesaleSalesCount = Order::where('artisan_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count();
        return [
            'orders' => $orders,
            'activeOrdersCount' => $activeOrdersCount,
            'deliveredOrdersCount' => $deliveredOrdersCount,
            'completedOrdersCount' => $completedOrdersCount,
            'cancelledOrdersCount' => $cancelledOrdersCount,
            'openOrdersCount' => $openOrdersCount,
            'myPublishedCount' => $myPublishedCount,
            'wholesaleSalesCount' => $wholesaleSalesCount,
            'filters' => ['search' => $search, 'status' => $statusFilter],
        ];
    }
    public function getWholesaleSalesData(User $actor, Request $request): array {
        $statusFilter = $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));
        $query = Order::with(['items.product', 'user', 'delivery'])
            ->where('artisan_id', $actor->id)
            ->whereHas('items', function ($iq) {
                $iq->where('is_b2b_supply', DB::raw('true'));
            })->latest();
        if ($search !== '') {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('order_number', $like, "%{$search}%")
                  ->orWhere('customer_name', $like, "%{$search}%")
                  ->orWhereHas('items', function ($iq) use ($search, $like) {
                      $iq->where('product_name', $like, "%{$search}%");
                  })
                  ->orWhereHas('user', function ($uq) use ($search, $like) {
                      $uq->where('name', $like, "%{$search}%")
                         ->orWhere('shop_name', $like, "%{$search}%");
                  });
            });
        }
        if ($statusFilter !== 'all') {
            if ($statusFilter === 'pending') {
                $query->where('status', 'Pending');
            } elseif ($statusFilter === 'processing') {
                $query->whereIn('status', ['Accepted', 'Processing']);
            } elseif ($statusFilter === 'shipped') {
                $query->whereIn('status', ['Shipped', 'Ready for Pickup']);
            } elseif ($statusFilter === 'delivered') {
                $query->where('status', 'Delivered');
            } elseif ($statusFilter === 'completed') {
                $query->where('status', 'Completed');
            } elseif ($statusFilter === 'cancelled') {
                $query->whereIn('status', ['Cancelled', 'Refunded']);
            }
        }
        $orders = $query->paginate(8)->withQueryString();
        $orders->through(function ($order) use ($actor) {
            $bookingRequirements = OrderWorkflowHelper::lalamoveBookingRequirements($order, $actor);
            $vehicleInfo = $this->vehicleTypeResolver->resolveForItems($order->items);
            return [
                'id' => $order->order_number,
                'db_id' => $order->id,
                'date' => $order->created_at->format('M d, Y - h:i A'),
                'customer' => $order->customer_name,
                'customer_avatar' => $order->user?->avatar_url,
                'buyer_shop_name' => $order->user?->shop_name,
                'user_id' => $order->user_id,
                'status' => $order->status,
                'payment_status' => $order->payment_status ?? 'pending',
                'payment_method' => $order->payment_method,
                'total' => number_format((float) $order->total_amount, 2),
                'total_amount' => (float) $order->total_amount,
                'merchandise_subtotal' => (float) $order->merchandise_subtotal,
                'shipping_fee_amount' => $order->getResolvedShippingFeeAmount(),
                'vehicle_info' => $vehicleInfo,
                'total_weight_kg' => (float) ($vehicleInfo['total_weight_kg'] ?? 0),
                'recommended_vehicle' => $vehicleInfo['label'] ?? 'Motorcycle',
                'convenience_fee_amount' => (float) $order->convenience_fee_amount,
                'seller_net_amount' => $order->getResolvedSellerNetAmount(),
                'shipping_address' => $order->shipping_address,
                'shipping_contact_phone' => $order->shipping_contact_phone,
                'shipping_method' => $order->shipping_method,
                'shipping_notes' => $order->shipping_notes,
                'tracking_number' => $order->tracking_number,
                'delivery' => $order->status === 'Pending' ? null : OrderWorkflowHelper::serializeDelivery($order->delivery, $order->status, $order),
                'timeline' => OrderWorkflowHelper::buildOrderTimeline($order),
                'can_book_lalamove' => in_array($order->status, ['Accepted', 'Processing'], true)
                    && $order->shipping_method === 'Delivery'
                    && $order->delivery?->external_order_id === null,
                'lalamove_booking_ready' => empty($bookingRequirements),
                'items' => $order->items->map(fn($item) => [
                    'name' => $item->product_name,
                    'variant' => $item->variant ?? 'Standard',
                    'qty' => $item->quantity,
                    'price' => $item->price,
                    'weight' => $item->product?->weight ? (float) $item->product->weight : null,
                    'is_b2b_supply' => true,
                    'supply_unit' => $item->supply_unit ?: ($item->product?->supply_unit ?: 'pcs'),
                    'img' => StorageUrl::url($item->product_img, '/images/placeholder.svg'),
                ]),
            ];
        });
        $statusCounts = Order::where('artisan_id', $actor->id)->whereHas('items', fn($iq) => $iq->where('is_b2b_supply', DB::raw('true')))->selectRaw("
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status IN ('Accepted', 'Processing') THEN 1 ELSE 0 END) as processing_count,
                SUM(CASE WHEN status IN ('Shipped', 'Ready for Pickup') THEN 1 ELSE 0 END) as shipped_count,
                SUM(CASE WHEN status = 'Delivered' THEN 1 ELSE 0 END) as delivered_count,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed_count,
                SUM(CASE WHEN status IN ('Cancelled', 'Refunded') THEN 1 ELSE 0 END) as cancelled_count
            ")->first();
        $myPublishedCount = Product::where('user_id', $actor->id)->where('is_b2b_supply', DB::raw('true'))->count();
        $inboundOrdersCount = Order::where('user_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count();
        $activeSalesCount = (int) (
            ($statusCounts->pending_count ?? 0) +
            ($statusCounts->processing_count ?? 0) +
            ($statusCounts->shipped_count ?? 0) +
            ($statusCounts->delivered_count ?? 0)
        );
        return [
            'orders' => $orders,
            'activeSalesCount' => $activeSalesCount,
            'pendingSalesCount' => (int) ($statusCounts->pending_count ?? 0),
            'processingSalesCount' => (int) ($statusCounts->processing_count ?? 0),
            'shippedSalesCount' => (int) ($statusCounts->shipped_count ?? 0),
            'deliveredSalesCount' => (int) ($statusCounts->delivered_count ?? 0),
            'completedSalesCount' => (int) ($statusCounts->completed_count ?? 0),
            'cancelledSalesCount' => (int) ($statusCounts->cancelled_count ?? 0),
            'myPublishedCount' => $myPublishedCount,
            'activeOrdersCount' => $inboundOrdersCount,
            'openOrdersCount' => $inboundOrdersCount,
            'wholesaleSalesCount' => $activeSalesCount,
            'filters' => ['search' => $search, 'status' => $statusFilter],
        ];
    }
    public function getInvoiceOrder(User $actor, string $id): Order {
        return Order::with([
            'items' => function ($query) {
                $query->select('id', 'order_id', 'product_id', 'product_name', 'variant', 'quantity', 'price', 'product_img', 'is_b2b_supply', 'supply_unit');
            },
            'user',
            'artisan',
            'delivery',
        ])
            ->where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id)->orWhere('order_number', (string) $id);
                } else { $q->where('order_number', (string) $id); }
            })
            ->where(function ($q) use ($actor) {
                $q->where('user_id', $actor->id)->orWhere('artisan_id', $actor->id);
            })->firstOrFail();
    }
    public function getMonthlySourcingUsage(User $actor): array {
        $isElite = $actor->getEffectivePremiumTier() === 'super_premium';
        $usedCount = Order::where('user_id', $actor->id)->whereHas('items', fn ($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])->count();
        $limit = $isElite ? null : 10;
        $canOrder = $isElite || $usedCount < 10;
        return ['used' => $usedCount, 'limit' => $limit, 'is_unlimited' => $isElite, 'can_order' => $canOrder];
    }
}
