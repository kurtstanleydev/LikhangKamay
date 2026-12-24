<?php
namespace App\Http\Controllers\Seller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Illuminate\Support\Facades\Cache;
use App\Services\Analytics\ShopAnalyticsMetricsService;
class DashboardController extends Controller {
    use InteractsWithSellerContext;
    public function index(Request $request, ShopAnalyticsMetricsService $metricsService) {
        try {
            $user = $request->user();
            if ($redirect = $this->resolveOnboardingRedirect($user)) { return $redirect; }
            $seller = $user->getEffectiveSeller() ?? $user;
            $userId = $seller->id;
            $cachedMetrics = $metricsService->getSellerDashboardMetrics($userId);
            extract($cachedMetrics);
            $recentOrders = $this->getRecentOrders($userId, $request);
            $stockRequestSummary = \App\Models\StockRequest::where('user_id', $userId)->selectRaw("
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                    SUM(CASE WHEN status IN ('accounting_approved', 'ordered', 'partially_received', 'received', 'completed') THEN total_cost ELSE 0 END) as total_deductions
                ")->first();
            $pendingRequests = (int) ($stockRequestSummary->pending_count ?? 0);
            $totalDeductions = (float) ($stockRequestSummary->total_deductions ?? 0);
            return Inertia::render('Seller/Layout/Dashboard', [
                'metrics' => [
                    'revenue' => $revenueData['value'] ?? 0,
                    'revenue_growth' => $revenueData['growth'] ?? 0,
                    'orders' => $ordersData['value'] ?? 0,
                    'orders_growth' => $ordersData['growth'] ?? 0,
                    'customers' => $customersData['value'] ?? 0,
                    'customers_growth' => $customersData['growth'] ?? 0,
                    'avg_value' => $avgValue ?? 0,
                    'avg_growth' => $avgGrowth ?? 0,
                    'pending_requests' => $pendingRequests ?? 0,
                    'total_deductions' => $totalDeductions ?? 0,
                    'pending_orders' => $pendingOrders ?? 0,
                    'stalled_orders' => $stalledOrders ?? 0,
                    'low_stock_count' => $lowStockProducts ?? 0,
                ],
                'subscription' => ['plan' => $seller->premium_tier ?? 'Basic', 'activeCount' => 0, 'limit' => 5],
                'chartData' => ['monthly' => $monthlyData ?? [], 'yearly' => $yearlyData ?? []],
                'categoryData' => $categoryData ?? [],
                'recentOrders' => $recentOrders,
                'filters' => $request->only(['search', 'status', 'date']),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Dashboard error: " . $e->getMessage());
            return $this->renderFallbackDashboard();
        }
    }
    private function resolveOnboardingRedirect($user) {
        if ($user->isAdmin()) { return redirect()->route('admin.dashboard'); }
        if ($user->isStaff()) {
            if ($user->sellerOwner && !$user->sellerOwner->hasActiveSubscription()) { return redirect()->route('staff.subscription.locked'); }
            if (!$user->canAccessSellerWorkspace()) { return redirect()->route('staff.home'); }
            return redirect()->route('staff.dashboard');
        }
        if ($user->isSupplier()) {
            if ($user->isApproved()) { return redirect()->route('supplier.dashboard'); }
            if (is_null($user->setup_completed_at) || $user->isRejected()) { return redirect()->route('supplier.setup'); }
            if ($user->isPendingApproval()) { return redirect()->route('supplier.pending'); }
            return redirect()->route('supplier.dashboard');
        }
        if (!$user->isArtisan()) { return redirect('/shop'); }
        if ($user->isArtisan() && !$user->isApproved()) {
            if (is_null($user->setup_completed_at) || $user->isRejected()) { return redirect()->route('artisan.setup'); }
            if ($user->isPendingApproval()) { return redirect()->route('artisan.pending'); }
        }
        if ($user->isArtisan() && $user->isApproved() && !$user->hasActiveSubscription()) { return redirect()->route('seller.subscription'); }
        return null;
    }
    private function getRecentOrders(int $userId, Request $request): array {
        $query = Order::where('artisan_id', $userId)->with(['items', 'user'])->orderBy('created_at', 'desc');
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $cleanSearch = preg_replace('/^ORD-/i', '', $search);
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
            $query->where(function ($q) use ($search, $cleanSearch, $like) {
                $q->where('order_number', $like, "%{$search}%")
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
        }
        if ($request->filled('status') && $request->status !== 'All') { $query->where('status', $request->status); }
        if ($request->filled('date')) {
            try {
                $date = Carbon::parse($request->date);
                $query->whereDate('created_at', $date);
            } catch (\Exception $e) {
            }
        }
        $recentOrdersPaginator = $query->paginate(5)->withQueryString();
        return [
            'data' => collect($recentOrdersPaginator->items())->map(function ($order) {
                return [
                    'id' => $order->order_number,
                    'customer' => $order->customer_name,
                    'customer_avatar' => \App\Services\StorageUrl::url($order->user?->avatar),
                    'date' => $order->created_at->format('M d, Y'),
                    'amount' => $order->seller_net_amount,
                    'status' => $order->status,
                    'img' => \App\Services\StorageUrl::url($order->items->first()?->product_img, '/images/placeholder.svg'),
                ];
            }),
            'links' => $recentOrdersPaginator->linkCollection(),
            'current_page' => $recentOrdersPaginator->currentPage(),
            'last_page' => $recentOrdersPaginator->lastPage(),
            'total' => $recentOrdersPaginator->total(),
        ];
    }
    private function renderFallbackDashboard(): \Inertia\Response {
        return Inertia::render('Seller/Layout/Dashboard', [
            'metrics' => [
                'revenue' => 0, 'revenue_growth' => 0, 'orders' => 0, 'orders_growth' => 0,
                'customers' => 0, 'customers_growth' => 0, 'avg_value' => 0, 'avg_growth' => 0,
                'pending_requests' => 0, 'total_deductions' => 0, 'pending_orders' => 0,
                'stalled_orders' => 0, 'low_stock_count' => 0,
            ],
            'subscription' => ['plan' => 'Basic', 'activeCount' => 0, 'limit' => 5],
            'chartData' => ['monthly' => [], 'yearly' => []],
            'categoryData' => [],
            'recentOrders' => ['data' => [], 'links' => [], 'current_page' => 1, 'last_page' => 1, 'total' => 0],
            'filters' => [],
            'db_error' => true
        ]);
    }
}
