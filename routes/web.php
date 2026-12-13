<?php



// use App\Http\Controllers\FinanceController; // Removed

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

if (app()->environment('local')) {
    Route::get('/dev/preview-auth', function (\Illuminate\Http\Request $request) {
        $role = $request->query('role', 'super_admin');
        $userId = $request->query('user_id');
        $email = $request->query('email');

        $user = match (true) {
            (bool) $userId => User::find($userId),
            (bool) $email => User::where('email', $email)->first(),
            $role === 'artisan' => User::where('role', 'artisan')->where('artisan_status', 'approved')->first()
                ?? User::where('role', 'artisan')->first(),
            default => User::where('role', $role)->first() ?? User::where('role', 'super_admin')->first(),
        };

        $target = (string) $request->query('redirect', '/admin/overview');
        if ($user) {
            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();
            $request->session()->save();
        }

        return redirect($target);
    });
}

// --- PUBLIC ROUTES ---
Route::get('/', [\App\Http\Controllers\Consumer\CatalogController::class, 'home'])->name('home');

Route::get('/shop', [\App\Http\Controllers\Consumer\CatalogController::class, 'index'])->middleware('throttle:marketplace.search')->name('shop.index');
Route::get('/shop/{user:shop_slug}', [\App\Http\Controllers\Seller\ShopController::class, 'seller'])->name('shop.seller');
Route::get('/product/{product}', [\App\Http\Controllers\Seller\ProductController::class, 'show'])->name('product.show');
Route::post('/products/validate-active', [\App\Http\Controllers\Consumer\CatalogController::class, 'validateActive'])
    ->middleware('throttle:60,1')
    ->name('products.validate-active');
Route::post('/sponsorship-events/track', [\App\Http\Controllers\Seller\SponsorshipController::class, 'track'])
    ->middleware('throttle:120,1')
    ->name('sponsorships.track');

Route::post('/validate-constraint', [\App\Http\Controllers\Compliance\ValidationController::class, 'validateConstraint'])
    ->middleware('throttle:60,1')
    ->name('api.validate-constraint');

Route::get('/api/search/suggestions', [\App\Http\Controllers\Consumer\SearchController::class, 'suggestions'])
    ->middleware('throttle:60,1')
    ->name('api.search.suggestions');

Route::match(['get', 'post'], '/api/geocode/reverse', [\App\Http\Controllers\Core\GeocodingController::class, 'reverse'])
    ->middleware('throttle:60,1')
    ->name('api.geocode.reverse');

// --- AUTHENTICATION ---
Route::get('/artisan/register', function () {
    $legalPolicies = app(\App\Services\PolicyService::class)->getSerializedActivePolicies([
        \App\Models\PlatformPolicy::TYPE_SELLER_AGREEMENT,
        \App\Models\PlatformPolicy::TYPE_SELLER_PRIVACY,
    ]);

    return Inertia::render('Auth/ArtisanRegister', [
        'legalPolicies' => $legalPolicies,
    ]);
})->middleware('guest')->name('artisan.register');

// --- SUPPLIER REGISTRATION & ONBOARDING ---
Route::get('/supplier/register', [\App\Http\Controllers\Auth\SupplierRegistrationController::class, 'create'])
    ->middleware('guest')
    ->name('supplier.register');

Route::post('/supplier/register', [\App\Http\Controllers\Auth\SupplierRegistrationController::class, 'store'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('supplier.register.store');

// Legal Pages
// Webhooks (Exempt from CSRF in bootstrap/app.php)

Route::get('/terms', [\App\Http\Controllers\Core\LegalPolicyController::class, 'terms'])->name('terms');
Route::get('/privacy', [\App\Http\Controllers\Core\LegalPolicyController::class, 'privacy'])->name('privacy');
Route::get('/seller-agreement', [\App\Http\Controllers\Core\LegalPolicyController::class, 'sellerAgreement'])->name('seller.agreement');
Route::get('/seller-privacy', [\App\Http\Controllers\Core\LegalPolicyController::class, 'sellerPrivacy'])->name('seller.privacy');
Route::get('/supplier-agreement', [\App\Http\Controllers\Core\LegalPolicyController::class, 'supplierAgreement'])->name('supplier.agreement');
Route::get('/supplier-privacy', [\App\Http\Controllers\Core\LegalPolicyController::class, 'supplierPrivacy'])->name('supplier.privacy');
Route::get('/api/policies/{type}', [\App\Http\Controllers\Core\LegalPolicyController::class, 'show'])->name('api.policies.show');
Route::get('/help', [\App\Http\Controllers\Core\HelpCenterController::class, 'index'])->name('help.index');


// --- SOCIAL AUTH (Google/Facebook) ---

Route::get('/auth/{provider}', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirect'])
    ->where('provider', 'google|facebook')
    ->middleware('guest')
    ->name('auth.social');

Route::get('/auth/{provider}/artisan', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirectArtisan'])
    ->where('provider', 'google|facebook')
    ->middleware('guest')
    ->name('auth.social.artisan');

Route::get('/auth/{provider}/supplier', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirectSupplier'])
    ->where('provider', 'google|facebook')
    ->middleware('guest')
    ->name('auth.social.supplier');

Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\SocialAuthController::class, 'callback'])
    ->where('provider', 'google|facebook')
    ->middleware('guest');

Route::get('/auth/complete-profile', [\App\Http\Controllers\Auth\SocialAuthController::class, 'showCompleteProfile'])
    ->middleware('guest')
    ->name('auth.complete-profile');

Route::post('/auth/complete-profile', [\App\Http\Controllers\Auth\SocialAuthController::class, 'completeProfile'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('auth.complete-profile.store');

// --- PROTECTED ROUTES ---
Route::middleware(['auth', 'staff.security', 'verified'])->group(function () {
    
    // DASHBOARD & PROFILE
    Route::get('/dashboard', [\App\Http\Controllers\Seller\DashboardController::class, 'index'])->middleware('staff.attendance')->name('dashboard');
    Route::get('/staff/dashboard', [\App\Http\Controllers\Seller\StaffDashboardController::class, 'index'])->name('staff.dashboard');
    Route::get('/staff/subscription-locked', [\App\Http\Controllers\Seller\StaffDashboardController::class, 'subscriptionLocked'])->name('staff.subscription.locked');
    Route::get('/staff/deliveries', [\App\Http\Controllers\Staff\DriverDeliveryController::class, 'index'])->name('staff.deliveries');
    Route::post('/staff/deliveries/{delivery}/complete', [\App\Http\Controllers\Staff\DriverDeliveryController::class, 'complete'])->name('staff.deliveries.complete');
    Route::post('/staff/deliveries/verify-vehicle', [\App\Http\Controllers\Staff\DriverDeliveryController::class, 'verifyVehicle'])->name('staff.deliveries.verify-vehicle');
    Route::put('/staff/deliveries/{id}/telemetry', [\App\Http\Controllers\Staff\DriverDeliveryController::class, 'updateTelemetry'])->middleware('throttle:30,1')->name('staff.deliveries.telemetry');
    Route::get('/deliveries/{id}/telemetry', [\App\Http\Controllers\Staff\DriverDeliveryController::class, 'getTelemetry'])->name('deliveries.telemetry');
    Route::post('/profile/verify-face', [\App\Http\Controllers\Consumer\FaceVerificationController::class, 'store'])->middleware('throttle:10,1')->name('profile.verify-face');
    Route::middleware(['ensure.not.pending.artisan'])->group(function () {
        // PROFILE
        Route::get('/profile', [\App\Http\Controllers\Core\ProfileController::class, 'edit'])->name('profile.edit');
        Route::match(['patch', 'post'], '/profile', [\App\Http\Controllers\Core\ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/pos-void-pin', [\App\Http\Controllers\Core\ProfileController::class, 'updatePosVoidPin'])
            ->middleware('throttle:6,1')
            ->name('profile.pos-void-pin.update');
        Route::delete('/profile', [\App\Http\Controllers\Core\ProfileController::class, 'destroy'])->name('profile.destroy');

        // USER ADDRESSES
        Route::get('/user-addresses', fn() => redirect()->route('profile.edit', ['tab' => 'addresses']));
        Route::post('/user-addresses', [\App\Http\Controllers\Consumer\UserAddressController::class, 'store'])->name('user-addresses.store');
        Route::patch('/user-addresses/{id}', [\App\Http\Controllers\Consumer\UserAddressController::class, 'update'])->name('user-addresses.update');
        Route::patch('/user-addresses/{id}/set-default', [\App\Http\Controllers\Consumer\UserAddressController::class, 'setDefault'])->name('user-addresses.set-default');
        Route::delete('/user-addresses/{id}', [\App\Http\Controllers\Consumer\UserAddressController::class, 'destroy'])->name('user-addresses.destroy');
    });

    // ARTISAN SETUP
    Route::get('/artisan/setup', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'create'])->name('artisan.setup');
    Route::post('/artisan/setup', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'store'])->name('artisan.setup.store');
    Route::post('/artisan/setup/document/{type}', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'uploadSingleDocument'])->name('artisan.setup.upload-document');
    Route::delete('/artisan/setup/document/{type}', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'deleteDocument'])->name('artisan.setup.delete-document');
    Route::post('/artisan/welcome-dismiss', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'dismissWelcome'])->name('artisan.welcome.dismiss');
    Route::post('/artisan/accept-terms', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'acceptTerms'])->name('artisan.accept-terms');
    Route::post('/artisan/convert-to-buyer', [\App\Http\Controllers\Auth\ArtisanSetupController::class, 'convertToBuyer'])->name('artisan.convert-to-buyer');
    
    // ARTISAN PENDING APPROVAL
    Route::get('/artisan/pending', function () {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$user->isPendingApproval()) {
            return redirect()->route('dashboard');
        }
        return Inertia::render('Auth/PendingApproval', [
            'user' => $user->only(['id', 'shop_name', 'email', 'artisan_status']),
        ]);
    })->name('artisan.pending');

    // SELLER ROUTES
    Route::middleware(['seller.workspace', 'staff.attendance', 'seller.compliance'])->group(function () {
        Route::get('/seller/pos', [\App\Http\Controllers\Seller\PosOrderController::class, 'index'])->middleware('seller.module:orders')->name('seller.pos.index');
        Route::get('/seller/pos/history', [\App\Http\Controllers\Seller\PosOrderController::class, 'history'])->middleware('seller.module:orders')->name('seller.pos.history');
        Route::post('/seller/pos/checkout', [\App\Http\Controllers\Seller\PosOrderController::class, 'store'])->middleware('seller.module:orders')->name('seller.pos.store');
        Route::post('/seller/pos/{order}/void', [\App\Http\Controllers\Seller\PosOrderController::class, 'void'])->middleware('seller.module:orders')->name('seller.pos.void');
        Route::post('/seller/pos/qr-settings', [\App\Http\Controllers\Seller\PosOrderController::class, 'updateQrSettings'])->middleware('seller.module:orders')->name('seller.pos.qr-settings');
        Route::get('/seller/pos/{order}/receipt', [\App\Http\Controllers\Seller\PosOrderController::class, 'receipt'])->middleware('seller.module:orders')->name('seller.pos.receipt');

        Route::get('/orders', [\App\Http\Controllers\Seller\SellerOrderController::class, 'index'])->middleware('seller.module:orders')->name('orders.index');
        Route::get('/orders/export', [\App\Http\Controllers\Seller\SellerOrderController::class, 'export'])->middleware('seller.module:orders')->name('orders.export'); // <--- Added
        Route::get('/orders/{id}/route-preview', [\App\Http\Controllers\Seller\SellerOrderController::class, 'routePreview'])->middleware('seller.module:orders')->name('orders.route-preview');
        Route::get('/orders/{id}/receipt', [\App\Http\Controllers\Seller\SellerOrderController::class, 'sellerDownloadReceipt'])->middleware('seller.module:orders')->name('orders.receipt');
        Route::post('/orders/{id}/update', [\App\Http\Controllers\Seller\SellerOrderController::class, 'update'])->middleware('seller.module:orders')->name('orders.update');
        Route::post('/orders/{id}/approve-return', [\App\Http\Controllers\Seller\SellerOrderController::class, 'approveReturn'])->middleware('seller.module:orders')->name('orders.approve-return');
        Route::post('/orders/{id}/payment-status', [\App\Http\Controllers\Seller\SellerOrderController::class, 'updatePaymentStatus'])->middleware('seller.module:orders')->name('orders.payment-status');
        Route::post('/orders/{id}/lalamove', [\App\Http\Controllers\Seller\LalamoveDeliveryController::class, 'store'])->middleware('seller.module:orders')->name('orders.lalamove.store');
        Route::post('/orders/bulk-lalamove', [\App\Http\Controllers\Seller\LalamoveDeliveryController::class, 'bulkStore'])->middleware('seller.module:orders')->name('orders.bulk-lalamove');
        Route::get('/orders/dispatch/drivers', [\App\Http\Controllers\Seller\InHouseDispatchController::class, 'getDrivers'])->middleware('seller.module:orders')->name('orders.dispatch.drivers');
        Route::post('/orders/{id}/dispatch-in-house', [\App\Http\Controllers\Seller\InHouseDispatchController::class, 'dispatch'])->middleware('seller.module:orders')->name('orders.dispatch-in-house');
        Route::post('/orders/bulk-dispatch-in-house', [\App\Http\Controllers\Seller\InHouseDispatchController::class, 'bulkDispatch'])->middleware('seller.module:orders')->name('orders.bulk-dispatch-in-house');
        Route::get('/orders/bulk-labels', [\App\Http\Controllers\Seller\SellerOrderController::class, 'bulkLabels'])->middleware('seller.module:orders')->name('orders.bulk-labels');
        Route::post('/orders/bulk-packing-slips', [\App\Http\Controllers\Seller\OrderPrintController::class, 'bulkPackingSlips'])->middleware('seller.module:orders')->name('orders.bulk-packing-slips');
        Route::post('/disputes/{id}/respond', [\App\Http\Controllers\Core\DisputeController::class, 'sellerRespond'])->middleware('seller.module:orders')->name('disputes.respond');
        
        Route::get('/analytics', [\App\Http\Controllers\Analytics\AnalyticsController::class, 'index'])->middleware('seller.module:analytics')->name('analytics.index');
        Route::get('/analytics/export', [\App\Http\Controllers\Analytics\AnalyticsController::class, 'export'])->middleware('seller.module:analytics')->name('analytics.export'); // <--- Added
        
        Route::get('/products', [\App\Http\Controllers\Seller\ProductController::class, 'index'])->middleware('seller.module:products')->name('products.index');
        Route::get('/products/export-csv', [\App\Http\Controllers\Seller\ProductController::class, 'exportCsv'])->middleware(['seller.module:products', 'throttle:bulk.ops'])->name('products.export-csv');
        Route::post('/products/import-csv', [\App\Http\Controllers\Seller\ProductController::class, 'importCsv'])->middleware(['seller.module:products', 'throttle:bulk.ops'])->name('products.import-csv');
        Route::post('/products', [\App\Http\Controllers\Seller\ProductController::class, 'store'])->middleware('seller.module:products')->name('products.store');
        Route::post('/products/{id}/update', [\App\Http\Controllers\Seller\ProductController::class, 'update'])->middleware('seller.module:products')->name('products.update'); 
        Route::post('/products/{id}/resubmit', [\App\Http\Controllers\Seller\ProductController::class, 'resubmit'])->middleware('seller.module:products')->name('products.resubmit');
        Route::post('/products/bulk-status', [\App\Http\Controllers\Seller\ProductController::class, 'bulkUpdateStatus'])->middleware('seller.module:products')->name('products.bulk-status');
        Route::post('/products/{id}/archive', [\App\Http\Controllers\Seller\ProductController::class, 'archive'])->middleware('seller.module:products')->name('products.archive');
        Route::post('/products/{id}/activate', [\App\Http\Controllers\Seller\ProductController::class, 'activate'])->middleware('seller.module:products')->name('products.activate'); // New
        Route::post('/products/{id}/restock', [\App\Http\Controllers\Seller\ProductController::class, 'restock'])->middleware('seller.module:products')->name('products.restock');
        Route::post('/products/{id}/deduct', [\App\Http\Controllers\Seller\ProductController::class, 'manualDeduct'])->middleware('seller.module:products')->name('products.deduct'); // Phase 1: Manual Deduction

        // DISCOUNTS
        Route::get('/discounts', [\App\Http\Controllers\Seller\DiscountController::class, 'index'])->middleware('seller.module:discounts')->name('discounts.index');
        Route::post('/discounts', [\App\Http\Controllers\Seller\DiscountController::class, 'store'])->middleware('seller.module:discounts')->name('discounts.store');
        Route::put('/discounts/{discount}', [\App\Http\Controllers\Seller\DiscountController::class, 'update'])->middleware('seller.module:discounts')->name('discounts.update');
        Route::delete('/discounts/{discount}', [\App\Http\Controllers\Seller\DiscountController::class, 'destroy'])->middleware('seller.module:discounts')->name('discounts.destroy');

        // SHOP VOUCHERS
        Route::get('/seller/vouchers', [\App\Http\Controllers\Seller\VoucherController::class, 'index'])->middleware('seller.module:vouchers')->name('vouchers.index');
        Route::post('/seller/vouchers', [\App\Http\Controllers\Seller\VoucherController::class, 'store'])->middleware('seller.module:vouchers')->name('vouchers.store');
        Route::put('/seller/vouchers/{voucher}', [\App\Http\Controllers\Seller\VoucherController::class, 'update'])->middleware('seller.module:vouchers')->name('vouchers.update');
        Route::delete('/seller/vouchers/{voucher}', [\App\Http\Controllers\Seller\VoucherController::class, 'destroy'])->middleware('seller.module:vouchers')->name('vouchers.destroy');
        
        Route::get('/3d-manager', [\App\Http\Controllers\Seller\ThreeDManagerController::class, 'index'])->middleware('seller.module:3d')->name('3d.index');
        Route::post('/3d-manager/upload', [\App\Http\Controllers\Seller\ThreeDManagerController::class, 'upload'])->middleware('seller.module:3d,products')->name('3d.upload');
        Route::post('/3d-manager/presign', [\App\Http\Controllers\Seller\ThreeDManagerController::class, 'presign'])->middleware('seller.module:3d,products')->name('3d.presign');
        Route::put('/3d-manager/local-upload', [\App\Http\Controllers\Seller\ThreeDManagerController::class, 'localUpload'])->middleware('seller.module:3d,products')->name('3d.local-upload');
        Route::delete('/3d-manager/{product:id}', [\App\Http\Controllers\Seller\ThreeDManagerController::class, 'destroy'])->middleware('seller.module:3d')->name('3d.destroy');

        Route::get('/audit-log', [\App\Http\Controllers\Seller\AuditLogController::class, 'index'])->name('audit-log.index');
        Route::get('/audit-log/data', [\App\Http\Controllers\Seller\AuditLogController::class, 'apiData'])->name('audit-log.data');
        Route::get('/audit-log/export', [\App\Http\Controllers\Seller\AuditLogController::class, 'export'])->middleware('artisan')->name('audit-log.export');

        // SHOP SETTINGS & WORKPLACE LOCATIONS
        Route::get('/shop-settings', [\App\Http\Controllers\Seller\ShopController::class, 'settings'])->middleware('seller.module:shop_settings')->name('shop.settings');
        Route::post('/shop-settings', [\App\Http\Controllers\Seller\ShopController::class, 'updateSettings'])->middleware('seller.module:shop_settings')->name('shop.settings.update');
        Route::post('/shop-settings/pickup-schedule', [\App\Http\Controllers\Seller\ShopController::class, 'updatePickupSchedule'])->middleware('seller.module:shop_settings')->name('shop.settings.pickup-schedule');
        Route::post('/shop-settings/presign', [\App\Http\Controllers\Seller\ShopController::class, 'presign'])->middleware('seller.module:shop_settings')->name('shop.settings.presign');
        Route::put('/shop-settings/local-upload', [\App\Http\Controllers\Seller\ShopController::class, 'localUpload'])->middleware('seller.module:shop_settings')->name('shop.settings.local-upload');
        Route::get('/shop/analytics/rollup', [\App\Http\Controllers\Seller\ShopController::class, 'analyticsRollup'])->name('shop.analytics.rollup');
        Route::get('/shop-locations', [\App\Http\Controllers\Seller\SellerLocationController::class, 'index'])->middleware('seller.module:shop_settings')->name('shop.locations.index');
        Route::post('/shop-locations', [\App\Http\Controllers\Seller\SellerLocationController::class, 'store'])->middleware('seller.module:shop_settings')->name('shop.locations.store');
        Route::put('/shop-locations/{location}', [\App\Http\Controllers\Seller\SellerLocationController::class, 'update'])->middleware('seller.module:shop_settings')->name('shop.locations.update');
        Route::delete('/shop-locations/{location}', [\App\Http\Controllers\Seller\SellerLocationController::class, 'destroy'])->middleware('seller.module:shop_settings')->name('shop.locations.destroy');

        // SUBSCRIPTIONS
        Route::get('/subscription', [\App\Http\Controllers\Seller\SubscriptionController::class, 'index'])->middleware('artisan')->name('seller.subscription');
        Route::post('/subscription/start-trial', [\App\Http\Controllers\Seller\SubscriptionController::class, 'startTrial'])->middleware('artisan')->name('seller.subscription.start-trial');
        Route::post('/subscription/upgrade', [\App\Http\Controllers\Seller\SubscriptionController::class, 'upgrade'])->middleware('artisan')->name('seller.subscription.upgrade');
        Route::post('/subscription/downgrade', [\App\Http\Controllers\Seller\SubscriptionController::class, 'downgrade'])->middleware('artisan')->name('seller.subscription.downgrade');
        Route::post('/subscription/schedule-renewal', [\App\Http\Controllers\Seller\SubscriptionController::class, 'scheduleRenewalPlan'])->middleware('artisan')->name('seller.subscription.schedule-renewal');
        Route::post('/subscription/cancel-auto-renewal', [\App\Http\Controllers\Seller\SubscriptionController::class, 'cancelAutoRenewal'])->middleware('artisan')->name('seller.subscription.cancel-auto-renewal');
        Route::post('/subscription/resume-auto-renewal', [\App\Http\Controllers\Seller\SubscriptionController::class, 'resumeAutoRenewal'])->middleware('artisan')->name('seller.subscription.resume-auto-renewal');

        // SPONSORSHIPS
        Route::get('/sponsorships', [\App\Http\Controllers\Seller\SponsorshipController::class, 'index'])->middleware(['artisan', 'seller.module:sponsorships'])->name('seller.sponsorships');
        Route::post('/sponsorships', [\App\Http\Controllers\Seller\SponsorshipController::class, 'store'])->middleware(['artisan', 'seller.module:sponsorships'])->name('seller.sponsorships.store');

        // SETTINGS
        Route::get('/seller/settings', [\App\Http\Controllers\Seller\SettingsController::class, 'index'])->middleware('artisan')->name('seller.settings.index');
        Route::post('/seller/settings/payout', [\App\Http\Controllers\Seller\SettingsController::class, 'updatePayout'])->middleware('artisan')->name('seller.settings.payout');
        Route::post('/seller/settings/tax', [\App\Http\Controllers\Seller\SettingsController::class, 'updateTax'])->middleware('artisan')->name('seller.settings.tax');
        Route::get('/seller/payouts/{id}/voucher', [\App\Http\Controllers\Admin\PayoutController::class, 'voucher'])->middleware('artisan')->name('seller.payouts.voucher');
        Route::post('/settings/modules', [\App\Http\Controllers\Seller\SettingsController::class, 'updateModules'])->middleware('artisan')->name('settings.modules');

        // EXECUTIVE APPROVALS & DELEGATION (PREMIUM & ELITE)
        Route::get('/approvals', [\App\Http\Controllers\Seller\ApprovalController::class, 'index'])->middleware(['seller.workspace', 'seller.module:approvals'])->name('seller.approvals.index');
        Route::post('/approvals/{approval}/approve', [\App\Http\Controllers\Seller\ApprovalController::class, 'approve'])->middleware(['seller.workspace', 'seller.module:approvals'])->name('seller.approvals.approve');
        Route::post('/approvals/{approval}/reject', [\App\Http\Controllers\Seller\ApprovalController::class, 'reject'])->middleware(['seller.workspace', 'seller.module:approvals'])->name('seller.approvals.reject');
        Route::post('/approvals/batch-approve', [\App\Http\Controllers\Seller\ApprovalController::class, 'batchApprove'])->middleware(['seller.workspace', 'seller.module:approvals'])->name('seller.approvals.batch-approve');
    });

    // CHAT SYSTEM & REVIEWS (CRM)
    Route::get('/chat', [\App\Http\Controllers\Chat\ChatController::class, 'index'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:messages'])->name('chat.index'); 
    
    Route::middleware(['ensure.not.pending.artisan'])->group(function () {
        Route::post('/chat/send', [\App\Http\Controllers\Chat\ChatController::class, 'store'])->middleware('throttle:chat.message')->name('chat.store');
        Route::post('/chat/seen', [\App\Http\Controllers\Chat\ChatController::class, 'markAsSeen'])->name('chat.seen');
        Route::post('/chat/signal-typing', [\App\Http\Controllers\Chat\ChatController::class, 'signalTyping'])->name('chat.signal-typing');
            
        // Message Templates & Auto-Reply Settings
        Route::post('/chat/templates', [\App\Http\Controllers\Chat\ChatController::class, 'storeTemplate'])->name('chat.templates.store');
        Route::put('/chat/templates/{id}', [\App\Http\Controllers\Chat\ChatController::class, 'updateTemplate'])->name('chat.templates.update');
        Route::delete('/chat/templates/{id}', [\App\Http\Controllers\Chat\ChatController::class, 'deleteTemplate'])->name('chat.templates.destroy');
        Route::post('/chat/auto-reply-settings', [\App\Http\Controllers\Chat\ChatController::class, 'updateAutoReplySettings'])->name('chat.auto-reply.update');

        Route::get('/chat/{user:id}/older-messages', [\App\Http\Controllers\Chat\ChatController::class, 'olderMessages'])->name('chat.older-messages');
        Route::get('/buyer/chat', [\App\Http\Controllers\Chat\ChatController::class, 'buyerIndex'])->name('buyer.chat');

        // Custom Commissions & Milestone Downpayments
        Route::post('/chat/commissions', [\App\Http\Controllers\Chat\CustomCommissionController::class, 'store'])->name('chat.commissions.store');
        Route::post('/chat/commissions/{commission}/checkout-deposit', [\App\Http\Controllers\Chat\CustomCommissionController::class, 'checkoutDeposit'])->name('chat.commissions.checkout-deposit');
        Route::post('/chat/commissions/{commission}/mark-ready', [\App\Http\Controllers\Chat\CustomCommissionController::class, 'markReady'])->name('chat.commissions.mark-ready');
        Route::post('/chat/commissions/{commission}/checkout-balance', [\App\Http\Controllers\Chat\CustomCommissionController::class, 'checkoutBalance'])->name('chat.commissions.checkout-balance');
        Route::post('/chat/commissions/{commission}/cancel', [\App\Http\Controllers\Chat\CustomCommissionController::class, 'cancel'])->name('chat.commissions.cancel');
    });

    Route::get('/team-messages', [\App\Http\Controllers\Seller\TeamMessageController::class, 'index'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.index');
    Route::post('/team-messages/send', [\App\Http\Controllers\Seller\TeamMessageController::class, 'store'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages', 'throttle:chat.message'])->name('team-messages.store');
    Route::post('/team-messages/seen', [\App\Http\Controllers\Seller\TeamMessageController::class, 'markAsSeen'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.seen');
    Route::post('/team-messages/signal-typing', [\App\Http\Controllers\Seller\TeamMessageController::class, 'signalTyping'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.signal-typing');
    Route::post('/team-messages/channels', [\App\Http\Controllers\Seller\TeamMessageController::class, 'createChannel'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.channels.store');
    Route::post('/team-messages/channels/seen', [\App\Http\Controllers\Seller\TeamMessageController::class, 'markChannelAsSeen'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.channels.seen');
    Route::get('/team-messages/threads/{message}', [\App\Http\Controllers\Seller\TeamMessageController::class, 'showThread'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.threads.show');
    Route::post('/team-messages/react', [\App\Http\Controllers\Seller\TeamMessageController::class, 'toggleReaction'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:team_messages'])->name('team-messages.react');
    
    Route::get('/reviews', [\App\Http\Controllers\Seller\ReviewController::class, 'index'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('reviews.index');
    Route::post('/reviews/{id}/reply', [\App\Http\Controllers\Seller\ReviewController::class, 'reply'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('reviews.reply');
    Route::delete('/reviews/{id}/reply', [\App\Http\Controllers\Seller\ReviewController::class, 'destroyReply'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('reviews.destroy-reply');
    Route::post('/reviews/{id}/dispute', [\App\Http\Controllers\Seller\ReviewController::class, 'dispute'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('reviews.dispute');
    Route::patch('/review-disputes/{reviewDispute}', [\App\Http\Controllers\Seller\ReviewController::class, 'updateDispute'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('review-disputes.update');
    Route::delete('/review-disputes/{reviewDispute}', [\App\Http\Controllers\Seller\ReviewController::class, 'destroyDispute'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('review-disputes.destroy');
    Route::post('/reviews/{id}/toggle-pin', [\App\Http\Controllers\Seller\ReviewController::class, 'togglePin'])->middleware(['seller.workspace', 'staff.attendance', 'seller.module:reviews'])->name('reviews.toggle-pin');

    // ERP MODULES
    Route::middleware(['seller.workspace', 'staff.attendance'])->group(function () {
        Route::get('/hr', [\App\Http\Controllers\Seller\HRController::class, 'index'])->middleware('seller.module:hr')->name('hr.index');
        Route::post('/hr/employees', [\App\Http\Controllers\Seller\HRController::class, 'store'])->middleware('seller.module:hr')->name('hr.store');
        Route::patch('/hr/employees/{id}', [\App\Http\Controllers\Seller\HRController::class, 'update'])->middleware('seller.module:hr')->name('hr.update');
        Route::delete('/hr/employees/{id}', [\App\Http\Controllers\Seller\HRController::class, 'destroy'])->middleware('seller.module:hr')->name('hr.destroy');
        Route::post('/hr/employees/{id}/toggle-suspension', [\App\Http\Controllers\Seller\HRController::class, 'toggleSuspension'])->middleware('seller.module:hr')->name('hr.employees.toggle-suspension');
        Route::get('/hr/employees/{employee}/documents', [\App\Http\Controllers\Seller\HRController::class, 'listEmployeeDocuments'])->middleware('seller.module:hr')->name('hr.employees.documents.index');
        Route::post('/hr/employees/{employee}/documents', [\App\Http\Controllers\Seller\HRController::class, 'storeDocument'])->middleware('seller.module:hr')->name('hr.employees.documents.store');
        Route::get('/hr/employees/{employee}/documents/{document}/file', [\App\Http\Controllers\Seller\HRController::class, 'serveDocument'])->middleware('seller.module:hr')->name('hr.employees.documents.file');
        Route::delete('/hr/employees/{employee}/documents/{document}', [\App\Http\Controllers\Seller\HRController::class, 'destroyDocument'])->middleware('seller.module:hr')->name('hr.employees.documents.destroy');
        Route::post('/hr/generate', [\App\Http\Controllers\Seller\HRController::class, 'generatePayroll'])->middleware('seller.module:hr')->name('hr.generate');
        Route::post('/hr/settings', [\App\Http\Controllers\Seller\HRController::class, 'updateSettings'])->middleware('seller.module:hr')->name('hr.settings');
        Route::get('/hr/payroll/{payroll}', [\App\Http\Controllers\Seller\HRController::class, 'showPayroll'])->middleware('seller.module:hr')->name('hr.payroll.show');
        Route::post('/hr/payroll/{payroll}/submit', [\App\Http\Controllers\Seller\HRController::class, 'submitPayrollRun'])->middleware('seller.module:hr')->name('hr.payroll.submit');
        Route::delete('/hr/payroll/{id}', [\App\Http\Controllers\Seller\HRController::class, 'destroyPayroll'])->middleware('seller.module:hr')->name('hr.payroll.destroy');
        Route::get('/hr/employees/{employee}/attendance-logs', [\App\Http\Controllers\Seller\HRController::class, 'attendanceLogs'])->middleware('seller.module:hr')->name('hr.attendance-logs');
        Route::get('/hr/employees/{employee}/time-card', [\App\Http\Controllers\Seller\HRController::class, 'showTimeCardAudit'])->middleware('seller.module:hr')->name('hr.employees.time-card');
        Route::post('/hr/attendance-sessions/{session}/approve', [\App\Http\Controllers\Seller\HRController::class, 'approveAttendanceSession'])->middleware('seller.module:hr')->name('hr.attendance-sessions.approve');
        Route::post('/hr/attendance-sessions/{session}/reject', [\App\Http\Controllers\Seller\HRController::class, 'rejectAttendanceSession'])->middleware('seller.module:hr')->name('hr.attendance-sessions.reject');



        // PROCUREMENT / INVENTORY
        Route::get('/procurement', [\App\Http\Controllers\Seller\ProcurementController::class, 'index'])->middleware('seller.module:procurement')->name('procurement.index');
        Route::post('/procurement/supplies', [\App\Http\Controllers\Seller\ProcurementController::class, 'store'])->middleware('seller.module:procurement')->name('supplies.store');
        Route::post('/procurement/supplies/{supply}/update', [\App\Http\Controllers\Seller\ProcurementController::class, 'update'])->middleware('seller.module:procurement')->name('supplies.update');
        Route::post('/procurement/supplies/{supply}/restock', [\App\Http\Controllers\Seller\ProcurementController::class, 'restock'])->middleware('seller.module:procurement')->name('supplies.restock');
        Route::post('/procurement/supplies/{supply}/request', [\App\Http\Controllers\Seller\ProcurementController::class, 'requestRestock'])->middleware('seller.module:stock_requests')->name('supplies.request'); // <--- Added
        Route::delete('/procurement/supplies/{supply}', [\App\Http\Controllers\Seller\ProcurementController::class, 'destroy'])->middleware('seller.module:procurement')->name('supplies.destroy');

        // PROCUREMENT (Stock Requests)
        Route::get('/procurement/stock-requests', [\App\Http\Controllers\Seller\StockRequestController::class, 'index'])->middleware('seller.module:stock_requests')->name('stock-requests.index'); 
        Route::post('/procurement/stock-requests', [\App\Http\Controllers\Seller\StockRequestController::class, 'store'])->middleware('seller.module:stock_requests')->name('stock-requests.store');
        Route::post('/procurement/stock-requests/{stockRequest}/ordered', [\App\Http\Controllers\Seller\StockRequestController::class, 'markAsOrdered'])->middleware('seller.module:stock_requests')->name('stock-requests.ordered');
        Route::post('/procurement/stock-requests/{stockRequest}/receive', [\App\Http\Controllers\Seller\StockRequestController::class, 'receive'])->middleware('seller.module:stock_requests')->name('stock-requests.receive');
        Route::post('/procurement/stock-requests/{stockRequest}/transfer', [\App\Http\Controllers\Seller\StockRequestController::class, 'transfer'])->middleware('seller.module:stock_requests')->name('stock-requests.transfer');

        // ACCOUNTING (Fund Release)
        Route::get('/accounting', [\App\Http\Controllers\Seller\AccountingController::class, 'index'])->middleware('seller.module:accounting')->name('accounting.index');
        Route::get('/accounting/export', [\App\Http\Controllers\Seller\AccountingController::class, 'export'])->middleware('seller.module:accounting')->name('accounting.export');
        Route::get('/accounting/settlement', [\App\Http\Controllers\Seller\SettlementReportController::class, 'viewStatement'])->middleware('seller.module:accounting')->name('accounting.settlement');
        Route::get('/accounting/settlement/export', [\App\Http\Controllers\Seller\SettlementReportController::class, 'downloadCsv'])->middleware('seller.module:accounting')->name('accounting.settlement.export');
        Route::post('/accounting/release/{stockRequest}', [\App\Http\Controllers\Seller\AccountingController::class, 'approveRelease'])->middleware('seller.module:accounting')->name('accounting.approve');
        Route::post('/accounting/reject/{stockRequest}', [\App\Http\Controllers\Seller\AccountingController::class, 'rejectRelease'])->middleware('seller.module:accounting')->name('accounting.reject');
        Route::post('/accounting/update-funds', [\App\Http\Controllers\Seller\AccountingController::class, 'updateBaseFunds'])->middleware('seller.module:accounting')->name('accounting.update-funds'); // <--- Added
        
        // New Payroll Approval Routes
        Route::post('/accounting/payroll/{payroll}/approve', [\App\Http\Controllers\Seller\AccountingController::class, 'approvePayroll'])->middleware('seller.module:accounting')->name('accounting.approvePayroll');
        Route::post('/accounting/payroll/{payroll}/reject', [\App\Http\Controllers\Seller\AccountingController::class, 'rejectPayroll'])->middleware('seller.module:accounting')->name('accounting.rejectPayroll');
        

        // Procurement Completion
        Route::post('/procurement/requests/{stockRequest}/receive', [\App\Http\Controllers\Seller\ProcurementController::class, 'receiveOrder'])->middleware('seller.module:procurement')->name('procurement.receive');

        // B2B SUPPLY HUB (Artisan Material Sourcing & Wholesale)
        Route::get('/supply-hub', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'index'])->name('seller.supply-hub.index');
        Route::get('/supply-hub/my-listings', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'myListings'])->name('seller.supply-hub.my-listings');
        Route::get('/supply-hub/cart', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'cart'])->name('seller.supply-hub.cart');
        Route::post('/supply-hub/toggle/{product}', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'toggle'])->name('seller.supply-hub.toggle');
        Route::get('/supply-hub/checkout', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'checkout'])->name('seller.supply-hub.checkout');
        Route::post('/supply-hub/checkout', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'storeOrder'])->name('seller.supply-hub.checkout.store');
        Route::get('/supply-hub/orders', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'sourcingOrders'])->name('seller.supply-hub.orders');
        Route::get('/supply-hub/orders/{id}/invoice', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'downloadInvoice'])->name('seller.supply-hub.orders.invoice');
        Route::post('/supply-hub/orders/{id}/confirm-delivery', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'confirmDelivery'])->name('seller.supply-hub.orders.confirm');
        Route::get('/supply-hub/sales', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'wholesaleSales'])->name('seller.supply-hub.sales');
        Route::get('/supply-hub/sales/{id}/invoice', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'downloadInvoice'])->name('seller.supply-hub.sales.invoice');
        Route::post('/supply-hub/sales/{id}/status', [\App\Http\Controllers\Seller\B2BSupplyHubController::class, 'updateWholesaleOrderStatus'])->name('seller.supply-hub.sales.status');
    });
    
    // BUYER: SHOPPING & ORDERS
    Route::middleware(['ensure.not.pending.artisan'])->group(function () {
        Route::middleware(['auth'])->group(function () {
            Route::get('/checkout', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'create'])->name('checkout.create');
            Route::post('/checkout/shipping-quote', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'quoteShipping'])
                ->middleware('throttle:30,1')
                ->name('checkout.shipping-quote');
            Route::post('/checkout/validate-voucher', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'validateVoucher'])
                ->middleware('throttle:30,1')
                ->name('checkout.validate-voucher');
            Route::post('/checkout', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'store'])
                ->middleware('throttle:checkout.initiate')
                ->name('checkout.store');
        });
        Route::get('/saved', function () {
            return Inertia::render('Consumer/Buyer/Saved');
        })->name('saved.index');
        Route::redirect('/wishlist', '/saved');

        // BUYER SIGNALS (WISHLIST & FOLLOWED SHOPS)
        Route::get('/buyer/signals', [\App\Http\Controllers\Consumer\BuyerSignalController::class, 'index'])->name('buyer.signals.index');
        Route::post('/buyer/wishlist/toggle', [\App\Http\Controllers\Consumer\BuyerSignalController::class, 'toggleWishlist'])->name('buyer.wishlist.toggle');
        Route::post('/buyer/shops/toggle-follow', [\App\Http\Controllers\Consumer\BuyerSignalController::class, 'toggleFollowShop'])->name('buyer.shops.toggle-follow');
        Route::post('/buyer/signals/sync', [\App\Http\Controllers\Consumer\BuyerSignalController::class, 'sync'])->name('buyer.signals.sync');
        Route::delete('/buyer/wishlist/clear', [\App\Http\Controllers\Consumer\BuyerSignalController::class, 'clearWishlist'])->name('buyer.wishlist.clear');
        Route::delete('/buyer/shops/clear-followed', [\App\Http\Controllers\Consumer\BuyerSignalController::class, 'clearFollowedShops'])->name('buyer.shops.clear-followed');

        // PAYMENT ROUTES
        Route::post('/payment/{orderId}/pay', [\App\Http\Controllers\Consumer\PaymentController::class, 'pay'])->name('payment.pay');
        Route::post('/payment/{orderNumber}/verify', [\App\Http\Controllers\Consumer\PaymentController::class, 'verifyOnlinePayment'])->name('payment.verify');
        
        Route::get('/my-orders', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'myOrders'])->name('my-orders.index');
        Route::post('/my-orders/{id}/receive', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'buyerReceiveOrder'])->name('my-orders.receive');
        Route::post('/my-orders/{id}/return', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'buyerRequestReturn'])->name('my-orders.return');
        Route::post('/my-orders/{id}/cancel', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'buyerCancelOrder'])->name('my-orders.cancel');
        Route::post('/my-orders/{id}/change-address-reorder', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'changeAddressAndReorder'])->name('my-orders.change-address-reorder');
        Route::post('/my-orders/{id}/cancel-return', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'buyerCancelReturn'])->name('my-orders.cancel-return');
        Route::get('/my-orders/{id}/receipt', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'downloadReceipt'])->name('my-orders.receipt');
        Route::get('/my-orders/{id}/route-preview', [\App\Http\Controllers\Consumer\BuyerOrderController::class, 'routePreview'])->name('my-orders.route-preview');

        // Disputes
        Route::get('/my-orders/{id}/dispute', fn($id) => redirect()->route('my-orders.index', ['dispute' => $id]));
        Route::post('/my-orders/{id}/dispute', [\App\Http\Controllers\Core\DisputeController::class, 'buyerInitiateDispute'])->name('my-orders.dispute');
        Route::post('/disputes/{id}/react', [\App\Http\Controllers\Core\DisputeController::class, 'buyerReact'])->name('disputes.react');

        // --- CART ROUTES (MISSING PART) ---
        Route::get('/cart', [\App\Http\Controllers\Consumer\CartController::class, 'index'])->name('cart.index');
        Route::post('/cart/add', [\App\Http\Controllers\Consumer\CartController::class, 'store'])->middleware('throttle:60,1')->name('cart.store');
        Route::patch('/cart/update', [\App\Http\Controllers\Consumer\CartController::class, 'update'])->middleware('throttle:60,1')->name('cart.update');
        Route::delete('/cart/remove', [\App\Http\Controllers\Consumer\CartController::class, 'destroy'])->name('cart.destroy');
        Route::match(['post', 'delete'], '/cart/clear', [\App\Http\Controllers\Consumer\CartController::class, 'clear'])->name('cart.clear');
        Route::match(['post', 'delete'], '/cart/clear-unavailable', [\App\Http\Controllers\Consumer\CartController::class, 'clearUnavailable'])->name('cart.clear-unavailable');
        Route::post('/cart/buy-again/{id}', [\App\Http\Controllers\Consumer\CartController::class, 'buyAgain'])->name('cart.buy-again'); // New
        Route::post('/cart/restore', [\App\Http\Controllers\Consumer\CartController::class, 'restore'])->name('cart.restore');

        // NOTIFICATIONS
        Route::get('/notifications', [\App\Http\Controllers\Core\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{id}/read', [\App\Http\Controllers\Core\NotificationController::class, 'markAsRead'])->name('notifications.read');
        Route::post('/notifications/{id}/unread', [\App\Http\Controllers\Core\NotificationController::class, 'markAsUnread'])->name('notifications.unread'); // New
        Route::post('/notifications/read-all', [\App\Http\Controllers\Core\NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::delete('/notifications/clear-all', [\App\Http\Controllers\Core\NotificationController::class, 'destroyAll'])->name('notifications.clear-all'); // New
        Route::delete('/notifications/{id}', [\App\Http\Controllers\Core\NotificationController::class, 'destroy'])->name('notifications.destroy'); // New

        // REVIEWS
        Route::get('/my-reviews', [\App\Http\Controllers\Consumer\ReviewController::class, 'buyerIndex'])->name('buyer.reviews');
        Route::post('/reviews', [\App\Http\Controllers\Consumer\ReviewController::class, 'store'])->middleware('throttle:reviews.submit')->name('reviews.store');
        Route::patch('/reviews/{id}', [\App\Http\Controllers\Consumer\ReviewController::class, 'update'])->name('reviews.update');
        Route::delete('/reviews/{id}', [\App\Http\Controllers\Consumer\ReviewController::class, 'destroy'])->name('reviews.destroy');

        // REPORTING
        Route::post('/report', [\App\Http\Controllers\Compliance\FlaggedContentController::class, 'store'])->name('report.store');
    });

    // DIRECT UPLOADS (Bypasses serverless 4.5MB payload limit)
    Route::post('/api/uploads/presign', [\App\Http\Controllers\Core\UploadPresignController::class, 'presign'])
        ->middleware('throttle:30,1')
        ->name('api.uploads.presign');
    Route::put('/api/uploads/local', [\App\Http\Controllers\Core\UploadPresignController::class, 'localUpload'])
        ->middleware('throttle:30,1')
        ->name('api.uploads.local');

    // GLOBAL SEARCH (Accessible to pending artisans for browsing)
    Route::get('/api/global-search', [\App\Http\Controllers\Consumer\GlobalSearchController::class, 'search'])->name('api.global-search');
});

Route::get('/payment/success', [\App\Http\Controllers\Consumer\PaymentController::class, 'success'])->name('payment.success');
Route::get('/payment/cancel', [\App\Http\Controllers\Consumer\PaymentController::class, 'cancel'])->name('payment.cancel');
Route::get('/subscription/payment/success', [\App\Http\Controllers\Seller\SubscriptionController::class, 'success'])->middleware('signed')->name('seller.subscription.payment.success');
Route::get('/subscription/payment/cancel', [\App\Http\Controllers\Seller\SubscriptionController::class, 'cancel'])->middleware('signed')->name('seller.subscription.payment.cancel');
Route::post('/webhooks/lalamove', \App\Http\Controllers\Webhooks\LalamoveWebhookController::class)->middleware('throttle:120,1')->name('webhooks.lalamove');
Route::post('/webhooks/paymongo', [\App\Http\Controllers\Webhooks\PaymongoWebhookController::class, 'handle'])->middleware('throttle:120,1')->name('webhooks.paymongo');
Route::get('/webhooks/cron', function (\Illuminate\Http\Request $request) {
    $cronSecret = config('app.cron_secret');
    $provided = $request->header('X-Vercel-Cron-Secret')
        ?: ($request->bearerToken() ?: $request->query('secret'));

    if (!$cronSecret || empty($provided) || !hash_equals((string) $cronSecret, (string) $provided)) {
        return response()->json(['error' => 'Unauthorized'], 401);
    }
    \Illuminate\Support\Facades\Artisan::call('schedule:run');
    return response()->json([
        'status' => 'success',
        'output' => \Illuminate\Support\Facades\Artisan::output()
    ]);
})->name('webhooks.cron');

Route::get('/webhooks/cron/queue', function (\Illuminate\Http\Request $request) {
    $cronSecret = config('app.cron_secret');
    $provided = $request->header('X-Vercel-Cron-Secret')
        ?: ($request->bearerToken() ?: $request->query('secret'));

    if (!$cronSecret || empty($provided) || !hash_equals((string) $cronSecret, (string) $provided)) {
        return response()->json(['error' => 'Unauthorized'], 401);
    }
    \Illuminate\Support\Facades\Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--max-time' => 10,
    ]);
    return response()->json([
        'status' => 'success',
        'output' => \Illuminate\Support\Facades\Artisan::output()
    ]);
})->name('webhooks.cron.queue');

Route::get('/webhooks/migrate', function (\Illuminate\Http\Request $request) {
    $user = $request->user();
    $cronSecret = config('app.cron_secret');
    $providedSecret = $request->query('secret') ?: $request->header('X-Vercel-Cron-Secret');

    $isAuthorized = ($cronSecret && !empty($providedSecret) && hash_equals((string) $cronSecret, (string) $providedSecret))
        || ($user && in_array($user->role, ['super_admin', 'admin'], true));

    if (!$isAuthorized) {
        return response()->json(['error' => 'Unauthorized. Please provide a valid secret or log in as an administrator.'], 401);
    }

    try {
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        if ($request->boolean('seed_personas')) {
            \Illuminate\Support\Facades\Artisan::call('test:seed-personas');
        }
        \Illuminate\Support\Facades\Cache::forget('all_platform_settings');
        \Illuminate\Support\Facades\Cache::forget('system_settings_all');
        \Illuminate\Support\Facades\Cache::forget('setting_contact_info');
        \Illuminate\Support\Facades\Cache::forget('platform_setting_contact_info');

        $catalogService = app(\App\Services\CatalogService::class);
        $diag = [
            'db_driver' => \Illuminate\Support\Facades\DB::connection()->getDriverName(),
            'products_count' => \App\Models\Product::count(),
            'active_products_count' => \App\Models\Product::where('status', 'Active')->count(),
            'categories_count' => \App\Models\Category::count(),
            'artisan' => \App\Models\User::where('email', 'artisan@likhangkamay.com')->select('id', 'name', 'role', 'artisan_status')->first(),
            'compliance_count' => \App\Models\SellerComplianceAgreement::count(),
            'home_sponsored' => count($catalogService->getSponsoredProducts()),
            'home_featured' => count($catalogService->getFeaturedProducts()),
            'home_top_sellers' => count($catalogService->getTopSellers()),
            'home_categories' => count($catalogService->getCategories()),
        ];

        return response()->json([
            'status' => 'success',
            'diag' => $diag,
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ], 200);
    }
})->name('webhooks.migrate');

Route::get('/webhooks/seed-personas', function (\Illuminate\Http\Request $request) {
    $user = $request->user();
    $cronSecret = config('app.cron_secret');
    $providedSecret = $request->query('secret') ?: $request->header('X-Vercel-Cron-Secret');

    $isAuthorized = ($cronSecret && !empty($providedSecret) && hash_equals((string) $cronSecret, (string) $providedSecret))
        || ($user && in_array($user->role, ['super_admin', 'admin'], true));

    if (!$isAuthorized) {
        return response()->json(['error' => 'Unauthorized.'], 401);
    }

    try {
        \Illuminate\Support\Facades\Artisan::call('test:seed-personas');
        return response()->json([
            'status' => 'success',
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'error' => $e->getMessage()
        ], 500);
    }
})->name('webhooks.seed-personas');

Route::get('/ping', function (\Illuminate\Http\Request $request) {
    // Opportunistically drain pending database queue jobs during 5m container warmup pings
    $hasPendingJobs = rescue(fn() => \Illuminate\Support\Facades\DB::table('jobs')->exists(), false);
    if ($hasPendingJobs) {
        \Illuminate\Support\Facades\Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--max-time' => 5,
        ]);
    }

    return response('pong', 200)->header('Content-Type', 'text/plain');
})->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \App\Http\Middleware\HandleInertiaRequests::class,
    \App\Http\Middleware\CheckMaintenanceMode::class,
    \App\Http\Middleware\UpdateLastSeen::class,
    \App\Http\Middleware\TrackStaffActivity::class,
    \App\Http\Middleware\EnsureNotBanned::class,
    \App\Http\Middleware\EnforceSingleDeviceSession::class,
]);

Route::get('/img/proxy', [\App\Http\Controllers\Core\ImageProxyController::class, 'proxy'])->name('img.proxy');

// --- SUPER ADMIN ROUTES ---
Route::middleware(['auth', 'staff.security', 'verified', 'super_admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Admin\SuperAdminController::class, 'dashboard'])->name('admin.dashboard');
    
    // System Settings
    Route::get('/settings', [\App\Http\Controllers\Admin\SystemSettingsController::class, 'index'])->name('admin.settings.index');
    Route::post('/settings', [\App\Http\Controllers\Admin\SystemSettingsController::class, 'update'])->name('admin.settings.update');
    Route::post('/settings/mail/test', [\App\Http\Controllers\Admin\TestMailDispatchController::class, 'dispatchTestEmail'])->middleware('throttle:admin.heavy')->name('admin.settings.mail.test');

    // Dynamic Policies & Return Criteria
    Route::get('/settings/policies', [\App\Http\Controllers\Admin\PolicyController::class, 'index'])->name('admin.policies.index');
    Route::post('/settings/policies', [\App\Http\Controllers\Admin\PolicyController::class, 'store'])->name('admin.policies.store');
    Route::post('/settings/policies/{policy}/activate', [\App\Http\Controllers\Admin\PolicyController::class, 'activate'])->name('admin.policies.activate');
    
    // Email Studio & Audience Broadcast
    Route::get('/settings/email-templates', [\App\Http\Controllers\Admin\EmailStudioController::class, 'index'])->name('admin.email-templates.index');
    Route::post('/settings/email-templates', [\App\Http\Controllers\Admin\EmailStudioController::class, 'store'])->name('admin.email-templates.store');
    Route::put('/settings/email-templates/{template}', [\App\Http\Controllers\Admin\EmailStudioController::class, 'update'])->name('admin.email-templates.update');
    Route::delete('/settings/email-templates/{template}', [\App\Http\Controllers\Admin\EmailStudioController::class, 'destroy'])->name('admin.email-templates.destroy');
    Route::post('/settings/email-templates/dispatch', [\App\Http\Controllers\Admin\EmailStudioController::class, 'dispatch'])->middleware('throttle:admin.heavy')->name('admin.email-templates.dispatch');
    Route::get('/monetization', [\App\Http\Controllers\Admin\SystemSettingsController::class, 'monetization'])->name('admin.monetization');
    Route::get('/subscriptions', fn() => redirect()->route('admin.monetization'))->name('admin.subscriptions');
    Route::get('/insights', [\App\Http\Controllers\Admin\SuperAdminController::class, 'insights'])->name('admin.insights');
    Route::post('/insights/reengage-artisan/{user:id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'reengageArtisan'])->middleware('throttle:admin.heavy')->name('admin.insights.reengage-artisan');
    Route::get('/insights/export', [\App\Http\Controllers\Admin\SuperAdminController::class, 'exportInsights'])->name('admin.insights.export');
    Route::get('/settings/monetization/export', [\App\Http\Controllers\Admin\SystemSettingsController::class, 'exportMonetization'])->name('admin.settings.monetization.export');
    Route::get('/monetization/export', [\App\Http\Controllers\Admin\SystemSettingsController::class, 'exportMonetization'])->name('admin.monetization.export');
    Route::get('/users-manager', [\App\Http\Controllers\Admin\SuperAdminController::class, 'userManager'])->name('admin.users.manager');
    Route::post('/users-manager/{user:id}/toggle-status', [\App\Http\Controllers\Admin\SuperAdminController::class, 'toggleUserStatus'])->name('admin.users.toggle-status');
    Route::post('/users-manager/{user:id}/discipline', [\App\Http\Controllers\Admin\SuperAdminController::class, 'disciplineUser'])->name('admin.users.discipline');
    Route::post('/users-manager/{user:id}/set-tier', [\App\Http\Controllers\Admin\SuperAdminController::class, 'setArtisanTier'])->name('admin.users.set-tier');
    Route::post('/users-manager/{user:id}/verify-email', [\App\Http\Controllers\Admin\SuperAdminController::class, 'verifyUserEmail'])->name('admin.users.verify-email');
    Route::get('/users', fn() => redirect()->route('admin.users.manager', ['tab' => 'directory']))->name('admin.users');

    // Payout Management
    Route::get('/payouts', [\App\Http\Controllers\Admin\PayoutController::class, 'index'])->name('admin.payouts.index');
    Route::post('/payouts', [\App\Http\Controllers\Admin\PayoutController::class, 'store'])->name('admin.payouts.store');
    Route::get('/payouts/export', [\App\Http\Controllers\Admin\PayoutController::class, 'export'])->name('admin.payouts.export');
    Route::get('/payouts/{id}/voucher', [\App\Http\Controllers\Admin\PayoutController::class, 'voucher'])->name('admin.payouts.voucher');
    
    Route::get('/compliance', [\App\Http\Controllers\Admin\ModerationController::class, 'compliance'])->name('admin.compliance');
    Route::get('/review-moderation', fn() => redirect()->route('admin.compliance', ['tab' => 'disputes']))->name('admin.review-moderation');
    Route::patch('/review-moderation/{reviewDispute}', [\App\Http\Controllers\Admin\ModerationController::class, 'updateReview'])->name('admin.review-moderation.update');
    Route::delete('/review-moderation/{reviewDispute}', [\App\Http\Controllers\Admin\ModerationController::class, 'destroyReview'])->name('admin.review-moderation.destroy');
    Route::get('/pending-artisans', fn() => redirect()->route('admin.users.manager', ['tab' => 'approvals']))->name('admin.pending');
    Route::get('/pending-artisans/{id}', [\App\Http\Controllers\Admin\SuperAdminController::class, 'viewArtisan'])->name('admin.artisan.view');
    Route::post('/pending-artisans/bulk-approve', [\App\Http\Controllers\Admin\SuperAdminController::class, 'bulkApproveArtisans'])->name('admin.artisan.bulk-approve');
    Route::post('/pending-artisans/{id}/documents/viewed', [\App\Http\Controllers\Admin\SuperAdminController::class, 'markArtisanDocumentViewed'])->name('admin.artisan.documents.viewed');
    Route::post('/pending-artisans/{id}/approve', [\App\Http\Controllers\Admin\SuperAdminController::class, 'approveArtisan'])->name('admin.artisan.approve');
    Route::post('/pending-artisans/{id}/reject', [\App\Http\Controllers\Admin\SuperAdminController::class, 'rejectArtisan'])->name('admin.artisan.reject');
    
    // Real-time Validation
    Route::post('/taxonomy/check-name', [\App\Http\Controllers\Admin\CatalogController::class, 'checkCategoryName'])->name('admin.taxonomy.check-name');
    Route::post('/artisan/check-slug', [\App\Http\Controllers\Admin\SuperAdminController::class, 'checkArtisanSlug'])->name('admin.artisan.check-slug');


    
    // Consolidated Product Catalog
    Route::get('/catalog', [\App\Http\Controllers\Admin\CatalogController::class, 'index'])->name('admin.catalog.index');
    Route::post('/catalog/moderate', [\App\Http\Controllers\Admin\CatalogController::class, 'moderate'])->name('admin.catalog.moderate');
    Route::get('/sponsorships', fn() => redirect()->route('admin.catalog.index', ['tab' => 'sponsorships']))->name('admin.sponsorships');
    Route::post('/sponsorships/{sponsorshipRequest}/approve', [\App\Http\Controllers\Admin\CatalogController::class, 'approveSponsorship'])->name('admin.sponsorships.approve');
    Route::post('/sponsorships/{sponsorshipRequest}/reject', [\App\Http\Controllers\Admin\CatalogController::class, 'rejectSponsorship'])->name('admin.sponsorships.reject');

    // Dispute Arbitration
    Route::get('/disputes', [\App\Http\Controllers\Core\DisputeController::class, 'adminIndex'])->name('admin.disputes.index');
    Route::post('/disputes/{id}/arbitrate', [\App\Http\Controllers\Core\DisputeController::class, 'adminArbitrate'])->name('admin.disputes.arbitrate');

    // Moderation Queue
    Route::get('/moderation-queue', fn() => redirect()->route('admin.compliance', ['tab' => 'flags']))->name('admin.moderation');
    Route::post('/moderation-queue/{id}/resolve', [\App\Http\Controllers\Admin\ModerationController::class, 'resolveFlag'])->name('admin.moderation.resolve');
    Route::post('/moderation-queue/{id}/takedown', [\App\Http\Controllers\Admin\ModerationController::class, 'takedownProduct'])->name('admin.moderation.takedown');
    Route::post('/moderation-queue/{id}/suspend', [\App\Http\Controllers\Admin\ModerationController::class, 'suspendUser'])->name('admin.moderation.suspend');
    Route::post('/moderation-queue/{id}/dismiss', [\App\Http\Controllers\Admin\ModerationController::class, 'dismissFlag'])->name('admin.moderation.dismiss');

    // Platform Operations Control Center
    Route::get('/operations', [\App\Http\Controllers\Admin\PlatformDiagnosticsController::class, 'operations'])->name('admin.operations');
    Route::get('/operations/export', [\App\Http\Controllers\Admin\PlatformDiagnosticsController::class, 'export'])->name('admin.activity.export');
    Route::get('/operations/subject-history', [\App\Http\Controllers\Admin\PlatformDiagnosticsController::class, 'subjectHistory'])->name('admin.operations.subject-history');
    Route::get('/activity-log', fn() => redirect()->route('admin.operations', request()->query()))->name('admin.activity.index');


    // Restoration Center (Trash)
    Route::get('/trash', fn() => redirect()->route('admin.settings.index', ['tab' => 'trash']))->name('admin.trash');
    Route::post('/trash/restore', [\App\Http\Controllers\Admin\PlatformDiagnosticsController::class, 'restoreItem'])->name('admin.trash.restore');
    Route::post('/trash/permanent-delete', [\App\Http\Controllers\Admin\PlatformDiagnosticsController::class, 'permanentDeleteItem'])->name('admin.trash.permanent-delete');

    // Global Taxonomy Engine
    Route::get('/categories', [\App\Http\Controllers\Admin\CatalogController::class, 'categories'])->name('admin.categories.index');
    Route::get('/taxonomy', fn() => redirect()->route('admin.categories.index'))->name('admin.taxonomy.index');
    Route::post('/taxonomy', [\App\Http\Controllers\Admin\CatalogController::class, 'storeTaxonomy'])->name('admin.taxonomy.store');
    Route::patch('/taxonomy/{category}', [\App\Http\Controllers\Admin\CatalogController::class, 'updateTaxonomy'])->name('admin.taxonomy.update');
    Route::delete('/taxonomy/{category}', [\App\Http\Controllers\Admin\CatalogController::class, 'destroyTaxonomy'])->name('admin.taxonomy.destroy');
});

// --- DEDICATED SUPPLIER PORTAL ---
Route::middleware(['auth', 'verified', 'supplier'])->prefix('supplier')->name('supplier.')->group(function () {
    Route::get('/setup', [\App\Http\Controllers\Supplier\SupplierSetupController::class, 'create'])->name('setup');
    Route::post('/setup', [\App\Http\Controllers\Supplier\SupplierSetupController::class, 'store'])->name('setup.store');
    Route::get('/pending', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'pending'])->name('pending');
    Route::get('/dashboard', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/materials', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'materials'])->name('materials.index');
    Route::post('/materials', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'storeMaterial'])->name('materials.store');
    Route::post('/materials/{product}', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'updateMaterial'])->name('materials.update');
    Route::delete('/materials/{product}', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'destroyMaterial'])->name('materials.destroy');
    Route::get('/orders', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'orders'])->name('orders.index');
    Route::post('/orders/{order}/status', [\App\Http\Controllers\Supplier\SupplierPortalController::class, 'updateOrderStatus'])->name('orders.status');
});

require __DIR__.'/auth.php';

