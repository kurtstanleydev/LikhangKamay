<?php

namespace App\Actions\Consumer;

use App\Models\Order;
use App\Models\PlatformPolicy;
use App\Models\Product;
use App\Models\User;
use App\Models\Discount;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Models\PlatformActivity;
use App\Mail\OrderPlaced;
use App\Mail\BuyerOrderConfirmationMail;
use App\Support\OrderWorkflowHelper;
use App\Services\PolicyService;
use App\Services\SponsorshipAnalyticsService;
use App\Services\OrderFinanceService;
use App\Services\CheckoutShippingService;
use App\Services\VoucherService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Services\PickupScheduleService;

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

    /**
     * Execute order placement
     *
     * @param Request $request
     * @param User $buyer
     * @return void
     */
    public function execute(Request $request, ?User $buyer): void
    {
        if (!$buyer) {
            throw new \Illuminate\Auth\AuthenticationException('You must be logged in to place an order.');
        }

        if ($buyer->requiresCheckoutFaceVerification()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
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

        $shippingContext = $request->shipping_method === 'Delivery'
            ? OrderWorkflowHelper::resolveCheckoutDeliveryContext($request, $buyer, true)
            : [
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
            ];

        $selectedAddress = $shippingContext['selected_address'];
        $shippingAddress = $shippingContext['shipping_address'];
        $shippingAddressType = $shippingContext['shipping_address_type'];
        $shippingRecipientName = $shippingContext['shipping_recipient_name'];
        $shippingContactPhone = $shippingContext['shipping_contact_phone'];
        $shippingStreetAddress = $shippingContext['shipping_street_address'];
        $shippingBarangay = $shippingContext['shipping_barangay'];
        $shippingCity = $shippingContext['shipping_city'];
        $shippingRegion = $shippingContext['shipping_region'];
        $shippingPostalCode = $shippingContext['shipping_postal_code'];
        $shippingLatitude = $shippingContext['shipping_latitude'] ?? null;
        $shippingLongitude = $shippingContext['shipping_longitude'] ?? null;

        $paymentMethod = in_array($request->payment_method, ['GCash', 'Maya', 'COD'], true)
            ? $request->payment_method
            : 'COD';

        if ($request->boolean('save_address') && $request->shipping_method === 'Delivery' && $selectedAddress === null) {
            $buyer->addresses()->update(['is_default' => DB::raw('false')]);

            $buyer->addresses()->create([
                'label' => ucfirst((string) $shippingAddressType),
                'address_type' => $shippingAddressType,
                'recipient_name' => $shippingRecipientName,
                'phone_number' => $shippingContactPhone,
                'street_address' => $shippingStreetAddress,
                'barangay' => $shippingBarangay,
                'full_address' => $shippingAddress,
                'city' => $shippingCity,
                'region' => $shippingRegion,
                'postal_code' => $shippingPostalCode,
                'latitude' => $shippingLatitude,
                'longitude' => $shippingLongitude,
                'is_default' => DB::raw('true'),
            ]);

            $buyer->update(['saved_address' => $shippingAddress]);
        } elseif ($selectedAddress !== null) {
            $buyer->update(['saved_address' => $selectedAddress->full_address]);
        }

        $supportsWasSponsored = \App\Support\SchemaCapabilities::hasColumn('order_items', 'was_sponsored');
        $supportsSponsorshipRequestId = \App\Support\SchemaCapabilities::hasColumn('order_items', 'sponsorship_request_id');
        $supportsSponsoredAtCheckout = \App\Support\SchemaCapabilities::hasColumn('order_items', 'sponsored_at_checkout');

        $groupedItems = OrderWorkflowHelper::groupCheckoutItemsBySeller($request->items);

        if ($groupedItems->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'items' => 'One or more items in your cart are no longer available. Please update your cart to proceed.',
            ]);
        }

        $financeBySeller = [];
        $subtotalsBySeller = [];
        $shippingFeesBySeller = [];
        $sellersById = [];
        $grandTotal = 0.0;

        foreach ($groupedItems as $artisanId => $items) {
            $seller = User::withTrashed()->find((int) $artisanId);
            $isAllowedRole = in_array($seller?->role, ['artisan', 'supplier'], true);
            $isSubscriptionInactive = $seller && $seller->isArtisan() && !$seller->hasActiveSubscription();
            if (!$seller || $seller->trashed() || !$isAllowedRole || $seller->artisan_status !== 'approved' || $seller->isBanned() || $seller->isSuspended() || $isSubscriptionInactive) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'One or more items in your cart belong to an inactive workshop. Please update your cart to proceed.',
                ]);
            }

            if ($request->shipping_method === 'Pick Up') {
                $schedule = $this->pickupScheduleService->getEffectiveSchedule($seller);
                if (!$schedule->is_enabled) {
                    $shopName = $seller->shop_name ?: $seller->name;
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "pickup_schedules.{$artisanId}" => "{$shopName} does not offer workshop pick-up. Please switch to Standard Delivery or purchase their items separately.",
                        'shipping_method' => "{$shopName} does not offer workshop pick-up. Please switch to Standard Delivery or purchase their items separately.",
                    ]);
                }
            }

            $merchandiseSubtotal = 0;

            foreach ($items as $item) {
                $product = Product::with('discounts')->find($item['id']);
                if ($product) {
                    if ($product->is_b2b_supply) {
                        $merchandiseSubtotal += ($product->getEffectiveB2BPrice($item['qty']) * $item['qty']);
                    } else {
                        $merchandiseSubtotal += $product->calculateTotalPriceForQuantity($item['qty']);
                    }
                }
            }

            if ($request->shipping_method === 'Delivery' && $seller) {
                $pickupCandidates = $seller->getCourierPickupAddressCandidates();
                $normalizedDropoff = \App\Support\StructuredAddress::normalizeForComparison($shippingAddress);

                $isSameLocation = false;
                foreach ($pickupCandidates as $pickupCandidate) {
                    if (\App\Support\StructuredAddress::normalizeForComparison($pickupCandidate) === $normalizedDropoff && $normalizedDropoff !== '') {
                        $isSameLocation = true;
                        break;
                    }
                }

                $sellerDefaultAddress = $seller->getDefaultAddress();
                $sellerLat = $sellerDefaultAddress?->latitude ?? ($seller->latitude ?? null);
                $sellerLng = $sellerDefaultAddress?->longitude ?? ($seller->longitude ?? null);

                if (!$isSameLocation && !empty($sellerLat) && !empty($sellerLng) && !empty($shippingLatitude) && !empty($shippingLongitude)) {
                    $distMeters = \App\Support\CourierAddressResolver::distanceBetweenCoordinates(
                        (float) $sellerLat,
                        (float) $sellerLng,
                        (float) $shippingLatitude,
                        (float) $shippingLongitude
                    );
                    if ($distMeters !== null && $distMeters <= 100) {
                        $isSameLocation = true;
                    }
                }

                if ($isSameLocation) {
                    $shopName = $seller->shop_name ?: $seller->name;
                    $pickupSchedule = $this->pickupScheduleService->getEffectiveSchedule($seller);
                    if (!$pickupSchedule->is_enabled) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'shipping_address' => "The delivery address is identical to {$shopName}'s studio location. This workshop does not offer workshop pick-up; please provide a different delivery address.",
                        ]);
                    }

                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'shipping_address' => "The delivery address is identical to {$shopName}'s studio pickup location. Please select 'Pick Up' or provide a different delivery address.",
                    ]);
                }
            }

            $shippingFee = 0.0;

            if ($request->shipping_method === 'Delivery' && $seller) {
                $shippingQuote = $this->checkoutShippingService->estimateForSeller($seller, [
                    'shipping_method' => $request->shipping_method,
                    'shipping_address' => $shippingAddress,
                    'shipping_street_address' => $shippingStreetAddress,
                    'shipping_barangay' => $shippingBarangay,
                    'shipping_city' => $shippingCity,
                    'shipping_region' => $shippingRegion,
                    'shipping_postal_code' => $shippingPostalCode,
                    'shipping_latitude' => $shippingLatitude,
                    'shipping_longitude' => $shippingLongitude,
                    'latitude' => $shippingLatitude,
                    'longitude' => $shippingLongitude,
                ], $items);

                $shippingFee = (float) ($shippingQuote['amount'] ?? 0);
            }

            $subtotalsBySeller[(string) $artisanId] = (float) $merchandiseSubtotal;
            $shippingFeesBySeller[(string) $artisanId] = (float) $shippingFee;
            $sellersById[(string) $artisanId] = $seller;

            $financeBySeller[(string) $artisanId] = $this->orderFinanceService->calculateAmounts(
                $merchandiseSubtotal,
                $request->shipping_method,
                $shippingFee,
                $seller
            );
            $grandTotal += $financeBySeller[(string) $artisanId]['total_amount'];
        }

        $createdOrders = [];
        $lowStockNotifications = [];

        DB::transaction(function () use (
            $request,
            $buyer,
            $groupedItems,
            $shippingAddress,
            $shippingAddressType,
            $shippingRecipientName,
            $shippingContactPhone,
            $shippingStreetAddress,
            $shippingBarangay,
            $shippingCity,
            $shippingRegion,
            $shippingPostalCode,
            $shippingLatitude,
            $shippingLongitude,
            $paymentMethod,
            $financeBySeller,
            $subtotalsBySeller,
            $shippingFeesBySeller,
            $sellersById,
            $supportsWasSponsored,
            $supportsSponsorshipRequestId,
            $supportsSponsoredAtCheckout,
            &$createdOrders,
            &$lowStockNotifications
        ) {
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

            foreach ($groupedItems as $artisanId => $items) {
                $sellerKey = (string) $artisanId;
                $shopVoucherInfo = $validatedShopVouchers[$sellerKey] ?? null;
                $shopDiscount = (float) ($shopVoucherInfo['discount_amount'] ?? 0.0);

                $finance = $shopDiscount > 0
                    ? $this->orderFinanceService->calculateAmounts(
                        $subtotalsBySeller[$sellerKey],
                        $request->shipping_method,
                        $shippingFeesBySeller[$sellerKey],
                        $sellersById[$sellerKey] ?? null,
                        $shopDiscount
                    )
                    : $financeBySeller[$sellerKey];

                $paymentStatus = 'pending';

                $pickupDate = null;
                $pickupTimeSlot = null;
                $pickupPin = null;
                $pickupLocationId = null;
                $pickupLocationSnapshot = null;
                $orderShippingAddress = $shippingAddress;

                if ($request->shipping_method === 'Pick Up') {
                    $seller = User::withTrashed()->find((int) $artisanId);
                    if (!$seller) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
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
                        $validation = $this->pickupScheduleService->validateSlotSelection(
                            $seller,
                            (string) $reqDate,
                            (string) $reqSlot,
                            $maxLeadTime
                        );

                        if (!$validation['valid']) {
                            $shopPrefix = $seller->shop_name ? "{$seller->shop_name}: " : '';
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "pickup_schedules.{$artisanId}" => $shopPrefix . $validation['error'],
                                'pickup_time_slot' => $shopPrefix . $validation['error'],
                            ]);
                        }

                        $pickupDate = $reqDate;
                        $pickupTimeSlot = $validation['slot']['label'] ?? $reqSlot;
                    } else {
                        // Fallback: auto-assign earliest available operating date and slot
                        $earliest = $this->pickupScheduleService->calculateEarliestPickupDate($seller, $maxLeadTime);
                        $pickupDate = $earliest->format('Y-m-d');
                        $slots = $this->pickupScheduleService->getAvailableSlotsForDate($seller, $earliest);
                        $firstSlot = collect($slots)->firstWhere('is_available', true);
                        $pickupTimeSlot = $firstSlot['label'] ?? '09:00 AM - 12:00 PM';
                    }

                    $pickupLocationSnapshot = $this->pickupScheduleService->getResolvedLocation($seller);
                    $pickupPin = $this->pickupScheduleService->generatePickupPin();
                    $pickupLocationId = $pickupLocationSnapshot['id'] ?? null;
                    $orderShippingAddress = $pickupLocationSnapshot['address'] ?? 'Store Pick-up';
                }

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
                    'shipping_address' => $orderShippingAddress,
                    'shipping_address_type' => $shippingAddressType,
                    'shipping_street_address' => $shippingStreetAddress,
                    'shipping_barangay' => $shippingBarangay,
                    'shipping_city' => $shippingCity,
                    'shipping_region' => $shippingRegion,
                    'shipping_postal_code' => $shippingPostalCode,
                    'shipping_latitude' => $shippingLatitude,
                    'shipping_longitude' => $shippingLongitude,
                    'shipping_recipient_name' => $shippingRecipientName,
                    'shipping_contact_phone' => $shippingContactPhone,
                    'shipping_notes' => $request->shipping_notes,
                    'payment_method' => $paymentMethod,
                    'payment_status' => $paymentStatus,
                    'shipping_method' => $request->shipping_method,
                    'pickup_date' => $pickupDate,
                    'pickup_time_slot' => $pickupTimeSlot,
                    'pickup_pin' => $pickupPin,
                    'pickup_location_id' => $pickupLocationId,
                    'pickup_location_snapshot' => $pickupLocationSnapshot,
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

                foreach ($items as $item) {
                    $product = Product::lockForUpdate()->find($item['id']);
                    
                    if (!$product || $product->stock < $item['qty']) {
                        throw new \RuntimeException("Insufficient stock for product: " . ($product ? $product->name : $item['name']));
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

                    if ($supportsWasSponsored || $supportsSponsorshipRequestId || $supportsSponsoredAtCheckout) {
                        $activeSponsorshipRequest = $this->sponsorshipAnalytics->resolveActiveRequestForProduct($product);

                        if ($supportsWasSponsored) {
                            $orderItemData['was_sponsored'] = (bool) $activeSponsorshipRequest;
                        }

                        if ($supportsSponsorshipRequestId) {
                            $orderItemData['sponsorship_request_id'] = $activeSponsorshipRequest?->id;
                        }

                        if ($supportsSponsoredAtCheckout) {
                            $orderItemData['sponsored_at_checkout'] = $activeSponsorshipRequest ? now() : null;
                        }
                    }

                    $order->items()->create($orderItemData);
                }

                $createdOrders[] = [
                    'order' => $order,
                    'artisan_id' => $artisanId,
                ];
            }
        });

        foreach ($createdOrders as $entry) {
            $order = $entry['order'];
            $artisanId = $entry['artisan_id'];

            $seller = User::withTrashed()->find($artisanId);
            if ($seller && $seller->email) {
                $order->loadMissing('items');
                $this->sendMailSilently(
                    $seller->email,
                    new OrderPlaced($order),
                    'order_placed',
                    ['order_id' => $order->id, 'order_number' => $order->order_number]
                );
                $seller->notifySellerWorkspace(new \App\Notifications\NewOrderNotification($order), 'orders');
            }

            if ($buyer && $buyer->email) {
                $order->loadMissing(['items', 'artisan']);
                $this->sendMailSilently(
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
                'metadata' => ['order_id' => $order->id]
            ]);

            $this->recordCheckoutPolicyConsents($buyer, $order, $request);
        }

        foreach ($lowStockNotifications as $notif) {
            $seller = User::withTrashed()->find($notif['seller_id']);
            if ($seller) {
                $seller->notifySellerWorkspace(new \App\Notifications\LowStockNotification($notif['product']), 'products');
            }
        }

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

    private function sendMailSilently(string $recipient, \Illuminate\Mail\Mailable $mailable, string $context, array $extraContext = []): void
    {
        try {
            $mailer = Mail::to($recipient);
            if (app()->environment('production') && config('queue.default') !== 'sync') {
                $mailer->queue($mailable);
            } else {
                $mailer->send($mailable);
            }
        } catch (\Throwable $exception) {
            report($exception);
            Log::error('Transactional mail send failed.', [
                'context' => $context,
                'recipient' => $recipient,
                'message' => $exception->getMessage(),
                ...$extraContext,
            ]);
        }
    }
}
