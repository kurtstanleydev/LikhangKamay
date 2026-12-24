<?php
declare(strict_types=1);
namespace App\Http\Controllers\Consumer;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\Consumer\QuoteShippingRequest;
use App\Http\Requests\Consumer\RequestReturnRequest;
use App\Http\Requests\Consumer\ValidateVoucherRequest;
use App\Services\OrderFinanceService;
use App\Services\VoucherService;
use App\Actions\Consumer\QuoteCheckoutShipping;
use App\Actions\Consumer\PrepareCheckout;
use App\Actions\Consumer\PlaceOrder;
use App\Actions\Consumer\GetBuyerOrders;
use App\Actions\Consumer\ReceiveOrder;
use App\Actions\Consumer\RequestOrderReturn;
use App\Actions\Consumer\CancelOrderReturn;
use App\Actions\Consumer\CancelOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
class BuyerOrderController extends Controller {
    public function create(Request $request, PrepareCheckout $prepareCheckout) {
        if (!Auth::check()) { return redirect()->route('login')->with('info', 'Please sign in to proceed with checkout.'); }
        if (in_array(Auth::user()->role, ['super_admin', 'admin'], true)) { abort(403, 'Administrators are not permitted to make purchases.'); }
        if (Auth::user()->isSuspended()) {
            $days = Auth::user()->daysRemainingSuspension();
            $reason = Auth::user()->suspension_reason ?: 'Policy violation';
            abort(403, "Your account is temporarily suspended for {$days} day(s) until " . Auth::user()->suspended_until->format('M d, Y') . ". Reason: {$reason}. You cannot place new orders at this time.");
        }
        $items = $prepareCheckout->execute($request);
        if (empty($items)) { return redirect()->route('cart.index')->with('error', 'Your cart is empty.'); }
        $user = Auth::user();
        $pickupScheduleService = app(\App\Services\PickupScheduleService::class);
        $pickupConfigs = [];
        $subtotalsBySeller = [];
        $sellerItems = collect($items)->groupBy('artisan_id');
        $sellerIds = $sellerItems->keys()->map(fn ($id) => (int) $id)->filter()->values()->all();
        $sellersById = !empty($sellerIds)
            ? User::withTrashed()->whereIn('id', $sellerIds)->get()->keyBy('id')
            : collect();
        foreach ($sellerItems as $artisanId => $sellerGroupItems) {
            $seller = $sellersById->get((int) $artisanId);
            $isSubscriptionInactive = $seller && $seller->isArtisan() && !$seller->hasActiveSubscription();
            if (!$seller || $seller->trashed() || $seller->role !== 'artisan' || $seller->artisan_status !== 'approved' || $seller->isBanned() || $seller->isSuspended() || $isSubscriptionInactive) {
                return redirect()->route('cart.index')->with('error', 'One or more items in your cart belong to an inactive workshop. Please update your cart to proceed.');
            }
            $maxLeadTime = (int) $sellerGroupItems->max('lead_time');
            $subtotalsBySeller[(string) $artisanId] = (float) $sellerGroupItems->sum(fn ($it) => ((float) ($it['price'] ?? 0)) * ((int) ($it['qty'] ?? 1)));
            $pickupConfigs[(string) $artisanId] = rescue(
                fn() => $pickupScheduleService->getScheduleOverviewForBuyer($seller, $maxLeadTime),
                ['pickup_enabled' => false, 'seller_id' => $seller->id, 'shop_name' => $seller->shop_name ?: $seller->name, 'days' => []],
                false
            );
        }
        $availableVouchers = rescue(
            fn () => app(VoucherService::class)->getAvailableVouchersForCheckout($user, $subtotalsBySeller, $items),
            ['shops' => []]
        );
        $policiesSummary = $prepareCheckout->getPoliciesSummary();
        return Inertia::render('Consumer/Shop/Checkout', [
            'items' => $items,
            'pricing' => OrderFinanceService::getPricingData(),
            'pickupConfigs' => $pickupConfigs,
            'availableVouchers' => $availableVouchers,
            'policies' => $policiesSummary['policies'] ?? [],
            'policiesSummary' => $policiesSummary,
            'compliance' => $policiesSummary,
            'returnWindowSummary' => $policiesSummary['return_window_summary'] ?? '24-hour return inspection window',
            'returnWindowHours' => $policiesSummary['return_window_hours'] ?? 24,
            'auth' => ['user' => rescue(fn() => $user?->load('addresses'), $user)]
        ]);
    }
    public function validateVoucher(ValidateVoucherRequest $request, VoucherService $voucherService) {
        $validated = $voucherService->validateVoucher(
            (string) $request->input('code'),
            $request->user(),
            (array) $request->input('subtotals', []),
            $request->filled('shop_id') ? (int) $request->input('shop_id') : null,
            false,
            (array) $request->input('items', [])
        );
        unset($validated['voucher']);
        return response()->json(['valid' => true, 'voucher' => $validated]);
    }
    public function quoteShipping(QuoteShippingRequest $request, QuoteCheckoutShipping $quoteCheckoutShipping) {
        if (Auth::check() && in_array(Auth::user()->role, ['super_admin', 'admin'], true)) { abort(403, 'Administrators are not permitted to make purchases.'); }
        $buyer = $request->user();
        $result = $quoteCheckoutShipping->execute($request, $buyer);
        return response()->json($result);
    }
    public function store(CheckoutRequest $request, PlaceOrder $placeOrder) {
        if (!Auth::check()) { return redirect()->route('login')->with('info', 'Please sign in to complete your purchase.'); }
        if (in_array(Auth::user()->role, ['super_admin', 'admin'], true)) { abort(403, 'Administrators are not permitted to make purchases.'); }
        if (Auth::user()->isSuspended()) {
            $days = Auth::user()->daysRemainingSuspension();
            $reason = Auth::user()->suspension_reason ?: 'Policy violation';
            abort(403, "Your account is temporarily suspended for {$days} day(s) until " . Auth::user()->suspended_until->format('M d, Y') . ". Reason: {$reason}. You cannot place new orders at this time.");
        }
        try {
            $placeOrder->execute($request, $request->user());
            return redirect()->route('my-orders.index')->with('success', 'Order placed successfully. The seller will confirm it and arrange delivery or pickup next.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function myOrders(GetBuyerOrders $getBuyerOrders) {
        $orders = $getBuyerOrders->execute(Auth::user());
        $returnPolicy = app(\App\Services\PolicyService::class)->getSerializedActivePolicy(\App\Models\PlatformPolicy::TYPE_RETURN_REFUND);
        return Inertia::render('Consumer/Buyer/MyOrders', ['orders' => $orders, 'returnPolicy' => $returnPolicy]);
    }
    public function buyerReceiveOrder(string $id, ReceiveOrder $receiveOrder) {
        try {
            $successMessage = $receiveOrder->execute($id, Auth::user());
            return redirect()->back()->with('success', $successMessage);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function buyerRequestReturn(RequestReturnRequest $request, string $id, RequestOrderReturn $requestOrderReturn) {
        $photos = $request->file('proof_photos');
        if (empty($photos)) {
            $single = $request->file('return_proof_image') ?: $request->file('proof_photo');
            $photos = $single ? [$single] : [];
        } elseif (!is_array($photos)) {
            $photos = [$photos];
        }
        $reason = (string) ($request->input('return_reason') ?: $request->input('reason'));
        $criteriaInput = $request->only(['policy_id', 'damage_reason_code', 'checklist_confirmations', 'photo_angle_keys']);
        try {
            $requestOrderReturn->execute(
                $id,
                $reason,
                null,
                $request->user(),
                $photos,
                $criteriaInput,
                $request
            );
            return redirect()->back()->with('success', 'Return request submitted. Please chat with the seller to negotiate.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function buyerCancelReturn(string $id, CancelOrderReturn $cancelOrderReturn) {
        try {
            $cancelOrderReturn->execute($id, Auth::user());
            return redirect()->back()->with('success', 'Return request cancelled. Order marked as Completed.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function buyerCancelOrder(Request $request, string $id, CancelOrder $cancelOrder) {
        $validated = $request->validate(['reason' => 'nullable|string|max:100', 'details' => 'nullable|string|max:500']);
        try {
            $reason = $validated['reason'] ?? 'buyer_cancelled';
            $details = $validated['details'] ?? null;
            $cancelOrder->execute($id, Auth::user(), $reason, $details);
            return redirect()->back()->with('success', 'Order cancelled successfully.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function changeAddressAndReorder(string $id, CancelOrder $cancelOrder) {
        $buyer = Auth::user();
        $order = Order::with('items')->where('id', $id)->where('user_id', $buyer->id)->firstOrFail();
        $isPending = $order->status === 'Pending';
        $isWithinGracePeriod = $order->status === 'Accepted'
            && $order->accepted_at !== null
            && $order->accepted_at->greaterThanOrEqualTo(now()->subMinutes(15));
        if (!$isPending && !$isWithinGracePeriod) { return redirect()->back()->with('error', 'Orders can only be modified while pending or within 15 minutes of acceptance before processing begins.'); }
        try {
            $cancelOrder->execute($id, $buyer, 'change_delivery_address', 'Buyer initiated 1-click address change re-order');
            $productIds = $order->items->pluck('product_id')->filter()->unique()->all();
            $products = \App\Models\Product::with('user')->whereIn('id', $productIds)->get()->keyBy('id');
            $cart = [];
            foreach ($order->items as $item) {
                $product = $products->get($item->product_id);
                if (!$product) { continue; }
                $variant = trim((string) ($item->variant ?? 'Standard')) ?: 'Standard';
                $cartKey = $product->id . ':' . md5(strtolower($variant));
                $cart[$cartKey] = [
                    'id' => $product->id,
                    'cart_key' => $cartKey,
                    'artisan_id' => $product->artisan_id ?? $product->user_id,
                    'name' => $product->name,
                    'variant' => $variant,
                    'sku' => $product->sku,
                    'slug' => $product->slug,
                    'price' => $product->effective_price,
                    'original_price' => (float) $product->price,
                    'discount_info' => $product->discount_info,
                    'qty' => $item->quantity,
                    'img' => $product->img,
                    'seller' => $product->user?->shop_name ?? $product->user?->name ?? 'Shop',
                    'shop_name' => $product->user?->shop_name ?? $product->user?->name ?? 'Shop',
                    'location' => $product->user?->city ?? 'Cavite',
                ];
            }
            \Illuminate\Support\Facades\Session::put('cart', $cart);
            return redirect()->route('checkout.create')->with('info', 'Previous order was cancelled. Please select or add your new delivery address below.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function downloadReceipt(string $id) {
        $order = Order::with([
            'items' => function ($query) {
                $query->select('id', 'order_id', 'product_id', 'product_name', 'variant', 'quantity', 'price', 'product_img', 'is_b2b_supply', 'supply_unit');
            },
            'user:id,name,shop_name,city,tin,tax_business_name',
            'artisan:id,name,shop_name,city,tin,is_vat_registered,tax_business_name',
            'delivery',
        ])
            ->where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id)->orWhere('order_number', (string) $id);
                } else { $q->where('order_number', (string) $id); }
            })->where('user_id', Auth::id())->firstOrFail();
        return view('pdf.receipt', ['order' => $order]);
    }
    public function routePreview(Request $request, string $id, \App\Services\OrderRoutePreviewService $routePreviewService) {
        $buyer = $request->user();
        $order = null;
        if ($buyer) {
            $order = Order::with(['artisan', 'delivery', 'items'])
                ->where(function ($q) use ($id) {
                    if (is_numeric($id)) {
                        $q->where('id', (int) $id)->orWhere('order_number', (string) $id);
                    } else { $q->where('order_number', (string) $id); }
                })->where('user_id', $buyer->id)->first();
        }
        $driverLat = $request->filled('driver_lat') ? (float) $request->input('driver_lat') : null;
        $driverLng = $request->filled('driver_lng') ? (float) $request->input('driver_lng') : null;
        $driverName = $request->input('driver_name');
        $driverPhone = $request->input('driver_phone');
        $driverPlate = $request->input('vehicle_plate');
        $heading = $request->filled('heading') ? (float) $request->input('heading') : null;
        $speedKph = $request->filled('speed_kph') ? (float) $request->input('speed_kph') : null;
        $isDelivering = $request->has('is_delivering') ? $request->boolean('is_delivering') : null;
        if ($order && $order->artisan) {
            $preview = $routePreviewService->resolve($order, $order->artisan, $driverLat, $driverLng, $isDelivering);
            return response()->json($preview);
        }
        $pickupLat = (float) $request->input('pickup_lat', 14.3294);
        $pickupLng = (float) $request->input('pickup_lng', 120.9367);
        $dropoffLat = (float) $request->input('dropoff_lat', 14.4250);
        $dropoffLng = (float) $request->input('dropoff_lng', 120.9420);
        $vehicleType = (string) $request->input('vehicle_type', $request->input('vehicle', 'Motorcycle'));
        $resolvedIsDelivering = $isDelivering ?? ($driverLat !== null && $driverLng !== null);
        $preview = $routePreviewService->resolveDirectCoordinates(
            $pickupLat,
            $pickupLng,
            $dropoffLat,
            $dropoffLng,
            $vehicleType,
            '',
            $driverLat,
            $driverLng,
            $resolvedIsDelivering,
            $driverName,
            $driverPhone,
            $driverPlate,
            $heading,
            $speedKph
        );
        return response()->json($preview);
    }
}
