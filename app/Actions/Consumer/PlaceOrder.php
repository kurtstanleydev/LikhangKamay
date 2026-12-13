<?php

namespace App\Actions\Consumer;

use App\Mail\BuyerOrderConfirmationMail;
use App\Mail\OrderPlaced;
use App\Models\Discount;
use App\Models\Order;
use App\Models\PlatformActivity;
use App\Models\PlatformPolicy;
use App\Models\Product;
use App\Models\User;
use App\Models\VoucherRedemption;
use App\Notifications\LowStockNotification;
use App\Notifications\NewOrderNotification;
use App\Services\CheckoutShippingService;
use App\Services\OrderFinanceService;
use App\Services\PickupScheduleService;
use App\Services\PolicyService;
use App\Services\SponsorshipAnalyticsService;
use App\Services\VoucherService;
use App\Support\CourierAddressResolver;
use App\Support\OrderWorkflowHelper;
use App\Support\SafeMailer;
use App\Support\SchemaCapabilities;
use App\Support\StructuredAddress;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

class PlaceOrder
{
    private SponsorshipAnalyticsService $sponsorshipAnalytics;
    private OrderFinanceService $orderFinanceService;
    private CheckoutShippingService $checkoutShippingService;
    private PickupScheduleService $pickupScheduleService;
    private VoucherService $voucherService;
    private PolicyService $policyService;

    public function __construct(
        SponsorshipAnalyticsService $sponsorshipAnalytics,
        OrderFinanceService $orderFinanceService,
        CheckoutShippingService $checkoutShippingService,
        PickupScheduleService $pickupScheduleService,
        ?VoucherService $voucherService = null,
        ?PolicyService $policyService = null
    ) {
        $this->sponsorshipAnalytics = $sponsorshipAnalytics;
        $this->orderFinanceService = $orderFinanceService;
        $this->checkoutShippingService = $checkoutShippingService;
        $this->pickupScheduleService = $pickupScheduleService;
        $this->voucherService = $voucherService ?? app(VoucherService::class);
        $this->policyService = $policyService ?? app(PolicyService::class);
    }

    public function execute(Request $request, ?User $buyer): void
    {
        if (!$buyer) {
            throw new AuthenticationException('You must be logged in to place an order.');
        }

        if ($buyer->requiresCheckoutFaceVerification()) {
            throw ValidationException::withMessages([
                'face_verification' => 'Please complete your one-time quick face check before placing your first order.',
            ]);
        }

        $lock = Cache::lock("checkout:user:{$buyer->id}", 15);
        if (!$lock->get()) {
            throw new \RuntimeException('An order is currently being processed for your account. Please wait a moment.');
        }

        try {
            $this->performExecute($request, $buyer);
        } finally {
            rescue(fn () => $lock->release(), report: false);
        }
    }

    private function performExecute(Request $request, User $buyer): void
    {
        $shippingContext = $this->resolveShippingContext($request, $buyer);
        $paymentMethod = in_array($request->payment_method, ['GCash', 'Maya', 'COD'], true)
            ? $request->payment_method
            : 'COD';

        $this->persistBuyerDeliveryAddress($request, $buyer, $shippingContext);

        $groupedItems = OrderWorkflowHelper::groupCheckoutItemsBySeller($request->items);
        if ($groupedItems->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'One or more items in your cart are no longer available. Please update your cart to proceed.',
            ]);
        }

        $sellerMetrics = $this->prepareSellerCartMetrics($request, $groupedItems, $shippingContext);
        $sponsorshipColumns = [
            'was_sponsored' => SchemaCapabilities::hasColumn('order_items', 'was_sponsored'),
            'sponsorship_request_id' => SchemaCapabilities::hasColumn('order_items', 'sponsorship_request_id'),
            'sponsored_at_checkout' => SchemaCapabilities::hasColumn('order_items', 'sponsored_at_checkout'),
        ];

        $createdOrders = [];
        $lowStockNotifications = [];

        DB::transaction(function () use (
            $request,
            $buyer,
            $groupedItems,
            $shippingContext,
            $paymentMethod,
            $sellerMetrics,
            $sponsorshipColumns,
            &$createdOrders,
            &$lowStockNotifications
        ) {
            $validatedShopVouchers = $this->validateShopVouchers(
                $request,
                $buyer,
                $groupedItems,
                $sellerMetrics['subtotals']
            );

            foreach ($groupedItems as $artisanId => $items) {
                $sellerKey = (string) $artisanId;
                $shopVoucherInfo = $validatedShopVouchers[$sellerKey] ?? null;
                $shopDiscount = (float) ($shopVoucherInfo['discount_amount'] ?? 0.0);

                $finance = $shopDiscount > 0
                    ? $this->orderFinanceService->calculateAmounts(
                        $sellerMetrics['subtotals'][$sellerKey],
                        $request->shipping_method,
                        $sellerMetrics['shipping_fees'][$sellerKey],
                        $sellerMetrics['sellers'][$sellerKey] ?? null,
                        $shopDiscount
                    )
                    : $sellerMetrics['finance'][$sellerKey];

                $pickupDetails = $this->resolvePickupDetails(
                    $request,
                    (int) $artisanId,
                    $items,
                    $shippingContext['shipping_address']
                );

                $shopVoucherModel = $shopVoucherInfo['voucher'] ?? null;
                $appliedShopDiscount = (float) ($finance['voucher_discount_amount'] ?? 0.0);

                $order = Order::create(Order::filterSchemaCompatibleAttributes([
                    'order_number' => 'ORD-' . strtoupper(uniqid()),
                    'user_id' => $buyer->id,
                    'artisan_id' => $artisanId,
                    'customer_name' => $buyer->name,
                    'merchandise_subtotal' => $finance['merchandise_subtotal'],
                    'voucher_id' => ($appliedShopDiscount > 0 && $shopVoucherModel) ? $shopVoucherModel->id : null,
                    'voucher_code' => ($appliedShopDiscount > 0 && $shopVoucherModel) ? $shopVoucherModel->code : null,
                    'voucher_discount_amount' => $appliedShopDiscount,
                    'convenience_fee_amount' => $finance['convenience_fee_amount'],
                    'shipping_fee_amount' => $finance['shipping_fee_amount'],
                    'platform_commission_amount' => $finance['platform_commission_amount'],
                    'seller_net_amount' => $finance['seller_net_amount'],
                    'total_amount' => $finance['total_amount'],
                    'vat_type' => $finance['vat_type'] ?? 'vat_exempt',
                    'vatable_sales' => $finance['vatable_sales'] ?? 0.00,
                    'vat_amount' => $finance['vat_amount'] ?? 0.00,
                    'vat_exempt_sales' => $finance['vat_exempt_sales'] ?? 0.00,
                    'vat_rate' => $finance['vat_rate'] ?? 12.00,
                    'status' => 'Pending',
                    'shipping_address' => $pickupDetails['shipping_address'],
                    'shipping_address_type' => $shippingContext['shipping_address_type'],
                    'shipping_street_address' => $shippingContext['shipping_street_address'],
                    'shipping_barangay' => $shippingContext['shipping_barangay'],
                    'shipping_city' => $shippingContext['shipping_city'],
                    'shipping_region' => $shippingContext['shipping_region'],
                    'shipping_postal_code' => $shippingContext['shipping_postal_code'],
                    'shipping_latitude' => $shippingContext['shipping_latitude'] ?? null,
                    'shipping_longitude' => $shippingContext['shipping_longitude'] ?? null,
                    'shipping_recipient_name' => $shippingContext['shipping_recipient_name'],
                    'shipping_contact_phone' => $shippingContext['shipping_contact_phone'],
                    'shipping_notes' => $request->shipping_notes,
                    'payment_method' => $paymentMethod,
                    'payment_status' => 'pending',
                    'shipping_method' => $request->shipping_method,
                    'pickup_date' => $pickupDetails['pickup_date'],
                    'pickup_time_slot' => $pickupDetails['pickup_time_slot'],
                    'pickup_pin' => $pickupDetails['pickup_pin'],
                    'pickup_location_id' => $pickupDetails['pickup_location_id'],
                    'pickup_location_snapshot' => $pickupDetails['pickup_location_snapshot'],
                    'is_test' => (bool) ($buyer->is_test ?? false),
                ]));

                if ($appliedShopDiscount > 0 && $shopVoucherModel) {
                    VoucherRedemption::create([
                        'voucher_id' => $shopVoucherModel->id,
                        'user_id' => $buyer->id,
                        'order_id' => $order->id,
                        'discount_amount' => $appliedShopDiscount,
                        'status' => VoucherRedemption::STATUS_REDEEMED,
                        'redeemed_at' => now(),
                    ]);
                    $shopVoucherModel->increment('used_count');
                }

                $this->createOrderItemsAndDeductStock($order, $items, $sponsorshipColumns, $lowStockNotifications);

                $createdOrders[] = [
                    'order' => $order,
                    'artisan_id' => $artisanId,
                ];
            }
        });

        $this->dispatchPostOrderSideEffects($request, $buyer, $createdOrders, $lowStockNotifications);
        $this->clearCheckedOutCartItems($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveShippingContext(Request $request, User $buyer): array
    {
        if ($request->shipping_method === 'Delivery') {
            return OrderWorkflowHelper::resolveCheckoutDeliveryContext($request, $buyer, true);
        }

        return [
            'selected_address' => null,
            'shipping_address' => 'Store Pick-up - Negotiate via Chat',
            'shipping_address_type' => null,
            'shipping_recipient_name' => null,
            'shipping_contact_phone' => null,
            'shipping_street_address' => null,
            'shipping_barangay' => null,
            'shipping_city' => null,
            'shipping_region' => null,
            'shipping_postal_code' => null,
            'shipping_latitude' => null,
            'shipping_longitude' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $shippingContext
     */
    private function persistBuyerDeliveryAddress(Request $request, User $buyer, array $shippingContext): void
    {
        $selectedAddress = $shippingContext['selected_address'];

        if ($request->boolean('save_address') && $request->shipping_method === 'Delivery' && $selectedAddress === null) {
            $buyer->addresses()->update(['is_default' => DB::raw('false')]);
            $buyer->addresses()->create([
                'label' => ucfirst((string) $shippingContext['shipping_address_type']),
                'address_type' => $shippingContext['shipping_address_type'],
                'recipient_name' => $shippingContext['shipping_recipient_name'],
                'phone_number' => $shippingContext['shipping_contact_phone'],
                'street_address' => $shippingContext['shipping_street_address'],
                'barangay' => $shippingContext['shipping_barangay'],
                'full_address' => $shippingContext['shipping_address'],
                'city' => $shippingContext['shipping_city'],
                'region' => $shippingContext['shipping_region'],
                'postal_code' => $shippingContext['shipping_postal_code'],
                'latitude' => $shippingContext['shipping_latitude'] ?? null,
                'longitude' => $shippingContext['shipping_longitude'] ?? null,
                'is_default' => DB::raw('true'),
            ]);

            $buyer->update(['saved_address' => $shippingContext['shipping_address']]);
        } elseif ($selectedAddress !== null) {
            $buyer->update(['saved_address' => $selectedAddress->full_address]);
        }
    }

    /**
     * Validate each seller's eligibility, pickup/delivery rules, subtotals, and shipping quotes.
     *
     * @param  array<string, mixed>  $shippingContext
     * @return array{finance: array<string, mixed>, subtotals: array<string, float>, shipping_fees: array<string, float>, sellers: array<string, User>}
     */
    private function prepareSellerCartMetrics(Request $request, Collection $groupedItems, array $shippingContext): array
    {
        $allProductIds = $groupedItems->flatten(1)->pluck('id')->filter()->unique()->values()->all();
        $productsById = Product::with('discounts')->whereIn('id', $allProductIds)->get()->keyBy('id');
        $sellersLoaded = User::withTrashed()->whereIn('id', $groupedItems->keys()->map(fn ($id) => (int) $id)->all())->get()->keyBy('id');

        $financeBySeller = [];
        $subtotalsBySeller = [];
        $shippingFeesBySeller = [];
        $sellersById = [];

        foreach ($groupedItems as $artisanId => $items) {
            $seller = $sellersLoaded->get((int) $artisanId);
            $isAllowedRole = in_array($seller?->role, ['artisan', 'supplier'], true);
            $isSubscriptionInactive = $seller && $seller->isArtisan() && !$seller->hasActiveSubscription();
            if (!$seller || $seller->trashed() || !$isAllowedRole || $seller->artisan_status !== 'approved' || $seller->isBanned() || $seller->isSuspended() || $isSubscriptionInactive) {
                throw ValidationException::withMessages([
                    'items' => 'One or more items in your cart belong to an inactive workshop. Please update your cart to proceed.',
                ]);
            }

            if ($request->shipping_method === 'Pick Up') {
                $schedule = $this->pickupScheduleService->getEffectiveSchedule($seller);
                if (!$schedule->is_enabled) {
                    $shopName = $seller->shop_name ?: $seller->name;
                    throw ValidationException::withMessages([
                        "pickup_schedules.{$artisanId}" => "{$shopName} does not offer workshop pick-up. Please switch to Standard Delivery or purchase their items separately.",
                        'shipping_method' => "{$shopName} does not offer workshop pick-up. Please switch to Standard Delivery or purchase their items separately.",
                    ]);
                }
            }

            $merchandiseSubtotal = 0.0;
            foreach ($items as $item) {
                $product = $productsById->get($item['id']);
                if (!$product) {
                    continue;
                }
                $merchandiseSubtotal += $product->is_b2b_supply
                    ? ($product->getEffectiveB2BPrice($item['qty']) * $item['qty'])
                    : $product->calculateTotalPriceForQuantity($item['qty']);
            }

            $shippingFee = 0.0;
            if ($request->shipping_method === 'Delivery') {
                $this->assertDeliveryNotAtWorkshopLocation($seller, $shippingContext);

                $shippingQuote = $this->checkoutShippingService->estimateForSeller($seller, [
                    'shipping_method' => $request->shipping_method,
                    'shipping_address' => $shippingContext['shipping_address'],
                    'shipping_street_address' => $shippingContext['shipping_street_address'],
                    'shipping_barangay' => $shippingContext['shipping_barangay'],
                    'shipping_city' => $shippingContext['shipping_city'],
                    'shipping_region' => $shippingContext['shipping_region'],
                    'shipping_postal_code' => $shippingContext['shipping_postal_code'],
                    'shipping_latitude' => $shippingContext['shipping_latitude'] ?? null,
                    'shipping_longitude' => $shippingContext['shipping_longitude'] ?? null,
                    'latitude' => $shippingContext['shipping_latitude'] ?? null,
                    'longitude' => $shippingContext['shipping_longitude'] ?? null,
                ], $items);

                $shippingFee = (float) ($shippingQuote['amount'] ?? 0);
            }

            $sellerKey = (string) $artisanId;
            $subtotalsBySeller[$sellerKey] = (float) $merchandiseSubtotal;
            $shippingFeesBySeller[$sellerKey] = (float) $shippingFee;
            $sellersById[$sellerKey] = $seller;
            $financeBySeller[$sellerKey] = $this->orderFinanceService->calculateAmounts(
                $merchandiseSubtotal,
                $request->shipping_method,
                $shippingFee,
                $seller
            );
        }

        return [
            'finance' => $financeBySeller,
            'subtotals' => $subtotalsBySeller,
            'shipping_fees' => $shippingFeesBySeller,
            'sellers' => $sellersById,
        ];
    }

    /**
     * @param  array<string, mixed>  $shippingContext
     */
    private function assertDeliveryNotAtWorkshopLocation(User $seller, array $shippingContext): void
    {
        $shippingAddress = (string) ($shippingContext['shipping_address'] ?? '');
        $shippingLatitude = $shippingContext['shipping_latitude'] ?? null;
        $shippingLongitude = $shippingContext['shipping_longitude'] ?? null;

        $normalizedDropoff = StructuredAddress::normalizeForComparison($shippingAddress);
        $isSameLocation = false;
        foreach ($seller->getCourierPickupAddressCandidates() as $pickupCandidate) {
            if ($normalizedDropoff !== '' && StructuredAddress::normalizeForComparison($pickupCandidate) === $normalizedDropoff) {
                $isSameLocation = true;
                break;
            }
        }

        $sellerDefaultAddress = $seller->getDefaultAddress();
        $sellerLat = $sellerDefaultAddress?->latitude ?? ($seller->latitude ?? null);
        $sellerLng = $sellerDefaultAddress?->longitude ?? ($seller->longitude ?? null);

        if (!$isSameLocation && !empty($sellerLat) && !empty($sellerLng) && !empty($shippingLatitude) && !empty($shippingLongitude)) {
            $distMeters = CourierAddressResolver::distanceBetweenCoordinates(
                (float) $sellerLat,
                (float) $sellerLng,
                (float) $shippingLatitude,
                (float) $shippingLongitude
            );
            if ($distMeters !== null && $distMeters <= 100) {
                $isSameLocation = true;
            }
        }

        if (!$isSameLocation) {
            return;
        }

        $shopName = $seller->shop_name ?: $seller->name;
        $pickupSchedule = $this->pickupScheduleService->getEffectiveSchedule($seller);
        if (!$pickupSchedule->is_enabled) {
            throw ValidationException::withMessages([
                'shipping_address' => "The delivery address is identical to {$shopName}'s studio location. This workshop does not offer workshop pick-up; please provide a different delivery address.",
            ]);
        }

        throw ValidationException::withMessages([
            'shipping_address' => "The delivery address is identical to {$shopName}'s studio pickup location. Please select 'Pick Up' or provide a different delivery address.",
        ]);
    }

    /**
     * @param  array<string, float>  $subtotalsBySeller
     * @return array<string, array<string, mixed>>
     */
    private function validateShopVouchers(Request $request, User $buyer, Collection $groupedItems, array $subtotalsBySeller): array
    {
        $requestedShopVouchers = is_array($request->input('shop_vouchers')) ? $request->input('shop_vouchers') : [];
        $fallbackVoucherCode = trim((string) $request->input('voucher_code', ''));

        if ($fallbackVoucherCode !== '' && empty($requestedShopVouchers)) {
            $flattenedItems = collect($groupedItems)->flatten(1)->all();
            $fallbackValidated = $this->voucherService->validateVoucher($fallbackVoucherCode, $buyer, $subtotalsBySeller, null, true, $flattenedItems, true);
            if (!empty($fallbackValidated['shop_id'])) {
                $requestedShopVouchers[(string) $fallbackValidated['shop_id']] = $fallbackValidated['code'];
            }
        }

        $validatedShopVouchers = [];
        foreach ($subtotalsBySeller as $sellerKey => $rawSub) {
            $shopCode = trim((string) ($requestedShopVouchers[$sellerKey] ?? $requestedShopVouchers[(int) $sellerKey] ?? ''));
            if ($shopCode !== '') {
                $validatedShopVouchers[$sellerKey] = $this->voucherService->validateVoucher(
                    $shopCode,
                    $buyer,
                    $subtotalsBySeller,
                    (int) $sellerKey,
                    true,
                    $groupedItems[$sellerKey] ?? ($groupedItems[(int) $sellerKey] ?? []),
                    true
                );
            }
        }

        return $validatedShopVouchers;
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $items
     * @return array{pickup_date: ?string, pickup_time_slot: ?string, pickup_pin: ?string, pickup_location_id: mixed, pickup_location_snapshot: ?array, shipping_address: string}
     */
    private function resolvePickupDetails(Request $request, int $artisanId, iterable $items, string $defaultAddress): array
    {
        if ($request->shipping_method !== 'Pick Up') {
            return [
                'pickup_date' => null,
                'pickup_time_slot' => null,
                'pickup_pin' => null,
                'pickup_location_id' => null,
                'pickup_location_snapshot' => null,
                'shipping_address' => $defaultAddress,
            ];
        }

        $seller = User::withTrashed()->find($artisanId);
        if (!$seller) {
            throw ValidationException::withMessages([
                'shipping_method' => 'One or more items belong to an inactive workshop. Please update your cart to proceed.',
            ]);
        }

        $productIds = collect($items)->pluck('id')->all();
        $maxLeadTime = (int) Product::whereIn('id', $productIds)->max('lead_time');

        $schedules = $request->input('pickup_schedules', []);
        $reqDate = $schedules[$artisanId]['date']
            ?? $schedules[(string) $artisanId]['date']
            ?? $schedules[$artisanId]['pickup_date']
            ?? $schedules[(string) $artisanId]['pickup_date']
            ?? $request->input('pickup_date');
        $reqSlot = $schedules[$artisanId]['slot']
            ?? $schedules[(string) $artisanId]['slot']
            ?? $schedules[$artisanId]['time_slot']
            ?? $schedules[(string) $artisanId]['time_slot']
            ?? $schedules[$artisanId]['pickup_time_slot']
            ?? $schedules[(string) $artisanId]['pickup_time_slot']
            ?? $request->input('pickup_time_slot');

        if ($reqDate && $reqSlot) {
            $validation = $this->pickupScheduleService->validateSlotSelection($seller, (string) $reqDate, (string) $reqSlot, $maxLeadTime);
            if (!$validation['valid']) {
                $shopPrefix = $seller->shop_name ? "{$seller->shop_name}: " : '';
                throw ValidationException::withMessages([
                    "pickup_schedules.{$artisanId}" => $shopPrefix . $validation['error'],
                    'pickup_time_slot' => $shopPrefix . $validation['error'],
                ]);
            }
            $pickupDate = (string) $reqDate;
            $pickupTimeSlot = $validation['slot']['label'] ?? (string) $reqSlot;
        } else {
            $earliest = $this->pickupScheduleService->calculateEarliestPickupDate($seller, $maxLeadTime);
            $pickupDate = $earliest->format('Y-m-d');
            $slots = $this->pickupScheduleService->getAvailableSlotsForDate($seller, $earliest);
            $firstSlot = collect($slots)->firstWhere('is_available', true);
            $pickupTimeSlot = $firstSlot['label'] ?? '09:00 AM - 12:00 PM';
        }

        $pickupLocationSnapshot = $this->pickupScheduleService->getResolvedLocation($seller);

        return [
            'pickup_date' => $pickupDate,
            'pickup_time_slot' => $pickupTimeSlot,
            'pickup_pin' => $this->pickupScheduleService->generatePickupPin(),
            'pickup_location_id' => $pickupLocationSnapshot['id'] ?? null,
            'pickup_location_snapshot' => $pickupLocationSnapshot,
            'shipping_address' => $pickupLocationSnapshot['address'] ?? 'Store Pick-up',
        ];
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $items
     * @param  array{was_sponsored: bool, sponsorship_request_id: bool, sponsored_at_checkout: bool}  $sponsorshipColumns
     * @param  array<int, array{seller_id: int, product: Product}>  $lowStockNotifications
     */
    private function createOrderItemsAndDeductStock(Order $order, iterable $items, array $sponsorshipColumns, array &$lowStockNotifications): void
    {
        foreach ($items as $item) {
            $product = Product::lockForUpdate()->find($item['id']);
            if (!$product || $product->stock < $item['qty']) {
                throw new \RuntimeException('Insufficient stock for product: ' . ($product ? $product->name : $item['name']));
            }

            $product->decrement('stock', $item['qty']);
            $product->refresh();

            if ($product->track_as_supply && $product->supply) {
                $product->supply->update(['quantity' => $product->stock]);
            }

            if ($product->is_b2b_supply) {
                $itemUnitPrice = $product->getEffectiveB2BPrice($item['qty']);
            } else {
                $itemTotalPrice = $product->calculateTotalPriceForQuantity($item['qty']);
                $itemUnitPrice = $item['qty'] > 0 ? round($itemTotalPrice / $item['qty'], 2) : $product->effective_price;
            }

            $appliedDiscountId = null;
            if ($product->has_discount && $product->discount_info) {
                $activeDiscountId = $product->discount_info['id'] ?? null;
                $maxLimit = $product->discount_info['max_purchase_limit'] ?? null;
                $promoCount = ($maxLimit !== null && $maxLimit > 0) ? min($item['qty'], $maxLimit) : $item['qty'];
                if ($activeDiscountId && $promoCount > 0) {
                    Discount::where('id', $activeDiscountId)->increment('promo_sold', $promoCount);
                    $appliedDiscountId = $activeDiscountId;
                }
            }

            if ($product->stock <= 5) {
                $lowStockNotifications[] = [
                    'seller_id' => $product->user_id,
                    'product' => clone $product,
                ];
            }

            $orderItemData = [
                'product_id' => $product->id,
                'discount_id' => $appliedDiscountId,
                'product_name' => $product->name,
                'variant' => $item['variant'] ?? null,
                'price' => $itemUnitPrice,
                'cost' => $product->cost_price ?? 0,
                'quantity' => $item['qty'],
                'product_img' => $product->cover_photo_path,
                'is_b2b_supply' => (bool) $product->is_b2b_supply,
                'supply_unit' => $product->supply_unit ?: 'pcs',
            ];

            if ($sponsorshipColumns['was_sponsored'] || $sponsorshipColumns['sponsorship_request_id'] || $sponsorshipColumns['sponsored_at_checkout']) {
                $activeSponsorshipRequest = $this->sponsorshipAnalytics->resolveActiveRequestForProduct($product);
                if ($sponsorshipColumns['was_sponsored']) {
                    $orderItemData['was_sponsored'] = (bool) $activeSponsorshipRequest;
                }
                if ($sponsorshipColumns['sponsorship_request_id']) {
                    $orderItemData['sponsorship_request_id'] = $activeSponsorshipRequest?->id;
                }
                if ($sponsorshipColumns['sponsored_at_checkout']) {
                    $orderItemData['sponsored_at_checkout'] = $activeSponsorshipRequest ? now() : null;
                }
            }

            $order->items()->create($orderItemData);
        }
    }

    /**
     * @param  array<int, array{order: Order, artisan_id: int|string}>  $createdOrders
     * @param  array<int, array{seller_id: int, product: Product}>  $lowStockNotifications
     */
    private function dispatchPostOrderSideEffects(Request $request, User $buyer, array $createdOrders, array $lowStockNotifications): void
    {
        foreach ($createdOrders as $entry) {
            $order = $entry['order'];
            $seller = User::withTrashed()->find($entry['artisan_id']);

            if ($seller && $seller->email) {
                $order->loadMissing('items');
                SafeMailer::sendSilently(
                    $seller->email,
                    new OrderPlaced($order),
                    'order_placed',
                    ['order_id' => $order->id, 'order_number' => $order->order_number]
                );
                $seller->notifySellerWorkspace(new NewOrderNotification($order), 'orders');
            }

            if ($buyer->email) {
                $order->loadMissing(['items', 'artisan']);
                SafeMailer::sendSilently(
                    $buyer->email,
                    new BuyerOrderConfirmationMail($order),
                    'buyer_order_confirmation',
                    ['order_id' => $order->id, 'order_number' => $order->order_number]
                );
            }

            PlatformActivity::create([
                'user_id' => $buyer->id,
                'action' => 'order_placed',
                'description' => 'A buyer placed an order (#' . $order->order_number . ').',
                'metadata' => ['order_id' => $order->id],
            ]);

            $this->recordCheckoutPolicyConsents($buyer, $order, $request);
        }

        foreach ($lowStockNotifications as $notif) {
            $seller = User::withTrashed()->find($notif['seller_id']);
            if ($seller) {
                $seller->notifySellerWorkspace(new LowStockNotification($notif['product']), 'products');
            }
        }
    }

    private function clearCheckedOutCartItems(Request $request): void
    {
        $cart = Session::get('cart', []);
        foreach ($request->items as $item) {
            $cartKey = $item['cart_key'] ?? null;
            if ($cartKey && isset($cart[$cartKey])) {
                unset($cart[$cartKey]);
                continue;
            }
            if (isset($cart[$item['id']])) {
                unset($cart[$item['id']]);
            }
        }
        Session::put('cart', $cart);
    }

    private function recordCheckoutPolicyConsents(User $buyer, Order $order, Request $request): void
    {
        rescue(function () use ($buyer, $order, $request) {
            $recordConsents = function () use ($buyer, $order, $request) {
                $policyTypes = [
                    PlatformPolicy::TYPE_TERMS_OF_SERVICE,
                    PlatformPolicy::TYPE_PRIVACY_POLICY,
                    PlatformPolicy::TYPE_RETURN_REFUND,
                ];

                foreach ($policyTypes as $type) {
                    $criteria = ($type === PlatformPolicy::TYPE_RETURN_REFUND)
                        ? ['return_window_hours' => $this->policyService->getReturnWindowHours()]
                        : null;

                    $this->policyService->recordUserConsent(
                        user: $buyer,
                        type: $type,
                        context: 'checkout',
                        request: $request,
                        orderId: $order->id,
                        criteriaAcknowledged: $criteria
                    );
                }
            };

            if (DB::transactionLevel() > 0) {
                DB::afterCommit($recordConsents);
            } else {
                $recordConsents();
            }
        }, report: false);
    }
}
