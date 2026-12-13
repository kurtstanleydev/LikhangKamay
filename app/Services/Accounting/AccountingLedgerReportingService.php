<?php

namespace App\Services\Accounting;

use App\Casts\PostgresCompatibleBoolean;
use App\Models\Employee;
use App\Models\Order;
use App\Models\Payroll;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\AccountingLedgerService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountingLedgerReportingService
{
    public function normalizePaymentChannel(?string $channel): string
    {
        $allowed = ['all', 'online_all', 'online_gcash', 'online_maya', 'online_cod', 'pos_all', 'pos_cash', 'pos_gcash', 'pos_maya'];
        $clean = trim((string) $channel);

        return in_array($clean, $allowed, true) ? $clean : 'all';
    }

    public function applyPaymentChannelFilter($query, string $channel): void
    {
        $posMethods = ['POS Cash', 'POS GCash', 'POS Maya'];

        match ($channel) {
            'online_all' => $query
                ->where(fn ($q) => $q->whereNull('orders.order_type')->orWhere('orders.order_type', '!=', Order::TYPE_POS_WALKIN))
                ->whereNotIn('orders.payment_method', $posMethods),
            'online_gcash' => $query
                ->where(fn ($q) => $q->whereNull('orders.order_type')->orWhere('orders.order_type', '!=', Order::TYPE_POS_WALKIN))
                ->whereIn('orders.payment_method', ['GCash', 'GCash (PayMongo)']),
            'online_maya' => $query
                ->where(fn ($q) => $q->whereNull('orders.order_type')->orWhere('orders.order_type', '!=', Order::TYPE_POS_WALKIN))
                ->whereIn('orders.payment_method', ['Maya', 'Maya (PayMongo)']),
            'online_cod' => $query
                ->where(fn ($q) => $q->whereNull('orders.order_type')->orWhere('orders.order_type', '!=', Order::TYPE_POS_WALKIN))
                ->where('orders.payment_method', 'COD'),
            'pos_all' => $query->where(fn ($q) => $q
                ->where('orders.order_type', Order::TYPE_POS_WALKIN)
                ->orWhereIn('orders.payment_method', $posMethods)),
            'pos_cash' => $query->where('orders.payment_method', 'POS Cash'),
            'pos_gcash' => $query->where('orders.payment_method', 'POS GCash'),
            'pos_maya' => $query->where('orders.payment_method', 'POS Maya'),
            default => null,
        };
    }

    public function buildChannelBreakdown(User $seller, string $startDate = '', string $endDate = ''): array
    {
        $isTest = (bool) ($seller->is_test ?? false);
        $normalizedStartDate = AccountingLedgerService::normalizeCalendarDate($startDate);
        $normalizedEndDate = AccountingLedgerService::normalizeCalendarDate($endDate);

        $rows = Order::query()
            ->where('artisan_id', $seller->id)
            ->when(!$isTest, fn ($q) => $q->where('is_test', PostgresCompatibleBoolean::dbVal(false)))
            ->where('status', Order::STATUS_COMPLETED)
            ->when($normalizedStartDate !== '', fn ($q) => $q->whereDate('created_at', '>=', $normalizedStartDate))
            ->when($normalizedEndDate !== '', fn ($q) => $q->whereDate('created_at', '<=', $normalizedEndDate))
            ->selectRaw('order_type, payment_method, COUNT(*) as order_count, COALESCE(SUM(merchandise_subtotal), 0) as gross_sales, COALESCE(SUM(seller_net_amount), 0) as net_sales')
            ->groupBy('order_type', 'payment_method')
            ->get();

        $channels = [
            'all' => ['key' => 'all', 'label' => 'All Channels', 'group' => 'summary', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'online_all' => ['key' => 'online_all', 'label' => 'Online Store Total', 'group' => 'online', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'online_gcash' => ['key' => 'online_gcash', 'label' => 'System GCash', 'group' => 'online', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'online_maya' => ['key' => 'online_maya', 'label' => 'System Maya', 'group' => 'online', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'online_cod' => ['key' => 'online_cod', 'label' => 'System COD', 'group' => 'online', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'pos_all' => ['key' => 'pos_all', 'label' => 'Walk-In POS Total', 'group' => 'pos', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'pos_cash' => ['key' => 'pos_cash', 'label' => 'POS Cash', 'group' => 'pos', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'pos_gcash' => ['key' => 'pos_gcash', 'label' => 'POS GCash', 'group' => 'pos', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
            'pos_maya' => ['key' => 'pos_maya', 'label' => 'POS Maya', 'group' => 'pos', 'count' => 0, 'gross' => 0.0, 'net' => 0.0],
        ];

        $addTo = function (string $key, int $count, float $gross, float $net) use (&$channels): void {
            $channels[$key]['count'] += $count;
            $channels[$key]['gross'] = round($channels[$key]['gross'] + $gross, 2);
            $channels[$key]['net'] = round($channels[$key]['net'] + $net, 2);
        };

        foreach ($rows as $row) {
            $count = (int) $row->order_count;
            $gross = (float) $row->gross_sales;
            $net = (float) $row->net_sales;
            $method = (string) ($row->payment_method ?? '');
            $isPos = ($row->order_type === Order::TYPE_POS_WALKIN) || in_array($method, ['POS Cash', 'POS GCash', 'POS Maya'], true);

            $addTo('all', $count, $gross, $net);

            if ($isPos) {
                $addTo('pos_all', $count, $gross, $net);
                if ($method === 'POS Cash') {
                    $addTo('pos_cash', $count, $gross, $net);
                } elseif ($method === 'POS GCash') {
                    $addTo('pos_gcash', $count, $gross, $net);
                } elseif ($method === 'POS Maya') {
                    $addTo('pos_maya', $count, $gross, $net);
                }
            } else {
                $addTo('online_all', $count, $gross, $net);
                if (in_array($method, ['GCash', 'GCash (PayMongo)'], true)) {
                    $addTo('online_gcash', $count, $gross, $net);
                } elseif (in_array($method, ['Maya', 'Maya (PayMongo)'], true)) {
                    $addTo('online_maya', $count, $gross, $net);
                } elseif ($method === 'COD') {
                    $addTo('online_cod', $count, $gross, $net);
                }
            }
        }

        return $channels;
    }

    public function getExportData(User $seller, array $financials): array
    {
        $pendingRelease = StockRequest::with(['supply', 'requester:id,name,role', 'user:id,name,role'])
            ->where('user_id', $seller->id)
            ->where('status', StockRequest::STATUS_PENDING)
            ->latest()
            ->get();

        $releasedHistory = StockRequest::with(['supply', 'requester:id,name,role', 'user:id,name,role'])
            ->where('user_id', $seller->id)
            ->whereIn('status', [
                StockRequest::STATUS_ACCOUNTING_APPROVED,
                StockRequest::STATUS_ORDERED,
                StockRequest::STATUS_PARTIALLY_RECEIVED,
                StockRequest::STATUS_RECEIVED,
                StockRequest::STATUS_COMPLETED,
                StockRequest::STATUS_REJECTED,
            ])
            ->latest()
            ->take(50)
            ->get();

        $pendingPayrolls = Payroll::with(['requester:id,name,role', 'user:id,name,role', 'items'])
            ->where('user_id', $seller->id)
            ->where('status', 'Pending')
            ->latest()
            ->get();

        $payrollHistory = Payroll::with(['requester:id,name,role', 'user:id,name,role', 'items'])
            ->where('user_id', $seller->id)
            ->whereIn('status', ['Paid', 'Rejected'])
            ->latest()
            ->take(50)
            ->get();

        return [
            'financials' => $financials,
            'pendingRelease' => $pendingRelease,
            'releasedHistory' => $releasedHistory,
            'pendingPayrolls' => $pendingPayrolls,
            'payrollHistory' => $payrollHistory,
        ];
    }

    public function getProcurementFinancialSummary(int $sellerId, $actor): array
    {
        $currentMonth = Carbon::now()->format('F Y');
        $canViewPayrollData = method_exists($actor, 'canViewSellerPayrollData') ? $actor->canViewSellerPayrollData() : true;

        $revenue = (float) Order::where('artisan_id', $sellerId)
            ->where('status', 'Completed')
            ->sum('total_amount');

        $payrollExpenses = $canViewPayrollData
            ? (float) Payroll::where('user_id', $sellerId)->where('status', 'Paid')->sum('total_amount')
            : 0.0;

        $payrollExists = $canViewPayrollData
            ? Payroll::where('user_id', $sellerId)->where('month', $currentMonth)->exists()
            : false;

        $monthlyPayroll = $canViewPayrollData
            ? (float) Employee::where('user_id', $sellerId)->where('status', 'Active')->sum('salary')
            : 0.0;

        $recentPayrolls = $canViewPayrollData
            ? Payroll::where('user_id', $sellerId)
                ->latest()
                ->take(10)
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'description' => 'Staff Payroll - ' . $p->month,
                    'category' => 'Payroll',
                    'date' => $p->created_at->format('M d, Y'),
                    'amount' => $p->total_amount,
                    'type' => 'expense',
                ])
            : collect();

        $pendingRequests = StockRequest::with('supply')
            ->where('user_id', $sellerId)
            ->where('status', StockRequest::STATUS_PENDING)
            ->latest()
            ->get();

        $stockExpenses = (float) StockRequest::where('user_id', $sellerId)
            ->whereIn('status', [
                StockRequest::STATUS_ACCOUNTING_APPROVED,
                StockRequest::STATUS_ORDERED,
                StockRequest::STATUS_RECEIVED,
                StockRequest::STATUS_COMPLETED,
            ])
            ->sum('total_cost');

        $expenses = $stockExpenses + $payrollExpenses;

        return [
            'balance' => $revenue - $expenses,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'net_income' => $revenue - $expenses,
            'payroll_due' => $canViewPayrollData && !$payrollExists ? $monthlyPayroll : null,
            'is_paid' => $payrollExists,
            'month' => $currentMonth,
            'transactions' => $recentPayrolls->values()->all(),
            'requests' => $pendingRequests,
        ];
    }

    public function getArtisansPayoutLedgerSummary(): Collection
    {
        $artisanUsers = User::where('role', 'artisan')
            ->where('artisan_status', 'approved')
            ->orderBy('shop_name', 'asc')
            ->get();

        $artisanIds = $artisanUsers->pluck('id')->all();

        $completedSalesAggregates = Order::whereIn('artisan_id', $artisanIds)
            ->where('status', 'Completed')
            ->selectRaw('artisan_id, SUM(merchandise_subtotal) as gross_sales, SUM(platform_commission_amount) as platform_fees, SUM(seller_net_amount) as net_sales')
            ->groupBy('artisan_id')
            ->get()
            ->keyBy('artisan_id');

        $codSalesAggregates = Order::whereIn('artisan_id', $artisanIds)
            ->where('status', 'Completed')
            ->where(function ($q) {
                $q->whereIn('payment_method', ['COD', 'POS Cash', 'POS GCash', 'POS Maya'])
                    ->orWhere('order_type', Order::TYPE_POS_WALKIN);
            })
            ->selectRaw('artisan_id, SUM(seller_net_amount) as cod_sales')
            ->groupBy('artisan_id')
            ->get()
            ->keyBy('artisan_id');

        $stockExpenseAggregates = DB::table('stock_requests')
            ->whereIn('user_id', $artisanIds)
            ->whereIn('status', [
                StockRequest::STATUS_ACCOUNTING_APPROVED,
                StockRequest::STATUS_ORDERED,
                StockRequest::STATUS_PARTIALLY_RECEIVED,
                StockRequest::STATUS_RECEIVED,
                StockRequest::STATUS_COMPLETED,
            ])
            ->selectRaw('user_id, SUM(total_cost) as total_stock_expenses')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $payrollExpenseAggregates = DB::table('payrolls')
            ->whereIn('user_id', $artisanIds)
            ->where('status', 'Paid')
            ->selectRaw('user_id, SUM(total_amount) as total_payroll_expenses')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $payoutAggregates = DB::table('payouts')
            ->whereIn('user_id', $artisanIds)
            ->where('status', 'Completed')
            ->selectRaw('user_id, SUM(amount) as total_payouts')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $disputeHoldAggregates = Order::whereIn('artisan_id', $artisanIds)
            ->where('status', 'Completed')
            ->where(function ($query) {
                $query->whereHas('dispute', function ($q) {
                    $q->whereIn('status', ['open', 'escalated', 'under_review']);
                })->orWhere(function ($q) {
                    $q->whereNotNull('return_reason')
                        ->whereNull('replacement_resolved_at')
                        ->where('status', '!=', 'Refunded');
                });
            })
            ->selectRaw('artisan_id, SUM(seller_net_amount) as total_held')
            ->groupBy('artisan_id')
            ->get()
            ->keyBy('artisan_id');

        $ordersInProgressAggregates = Order::whereIn('artisan_id', $artisanIds)
            ->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup'])
            ->selectRaw('artisan_id, SUM(seller_net_amount) as total_in_progress')
            ->groupBy('artisan_id')
            ->get()
            ->keyBy('artisan_id');

        $recentOrdersGrouped = Order::whereIn('artisan_id', $artisanIds)
            ->where('status', 'Completed')
            ->select('id', 'artisan_id', 'order_number', 'customer_name', 'merchandise_subtotal', 'platform_commission_amount', 'seller_net_amount', 'created_at')
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy('artisan_id');

        return $artisanUsers->map(function ($user) use (
            $completedSalesAggregates,
            $codSalesAggregates,
            $stockExpenseAggregates,
            $payrollExpenseAggregates,
            $payoutAggregates,
            $disputeHoldAggregates,
            $ordersInProgressAggregates,
            $recentOrdersGrouped
        ) {
            $sales = $completedSalesAggregates->get($user->id);
            $grossSales = (float) ($sales?->gross_sales ?? 0);
            $platformFees = (float) ($sales?->platform_fees ?? 0);
            $netSales = (float) ($sales?->net_sales ?? 0);

            $codSales = (float) ($codSalesAggregates->get($user->id)?->cod_sales ?? 0);
            $onlineSales = max(0.00, $netSales - $codSales);

            $stockExpenses = (float) ($stockExpenseAggregates->get($user->id)?->total_stock_expenses ?? 0);
            $payrollExpenses = (float) ($payrollExpenseAggregates->get($user->id)?->total_payroll_expenses ?? 0);
            $totalExpenses = $stockExpenses + $payrollExpenses;

            $payouts = (float) ($payoutAggregates->get($user->id)?->total_payouts ?? 0);
            $heldForDispute = (float) ($disputeHoldAggregates->get($user->id)?->total_held ?? 0);
            $ordersInProgress = (float) ($ordersInProgressAggregates->get($user->id)?->total_in_progress ?? 0);

            $baseFunds = (float) ($user->base_funds ?? 0);
            $currentBalance = $baseFunds + $netSales - $totalExpenses - $payouts;
            $readyForPayout = max(0.00, $onlineSales - $totalExpenses - $payouts - $heldForDispute);
            $readyForPayout = min($readyForPayout, max(0.00, $currentBalance));

            $recentOrders = ($recentOrdersGrouped->get($user->id) ?? collect())
                ->take(10)
                ->map(fn ($o) => [
                    'id' => $o->id,
                    'order_number' => $o->order_number,
                    'customer_name' => $o->customer_name,
                    'gross' => (float) $o->merchandise_subtotal,
                    'fee' => (float) $o->platform_commission_amount,
                    'net' => (float) $o->seller_net_amount,
                    'date' => $o->created_at?->format('M d, Y') ?? 'N/A',
                ])
                ->values();

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'premium_tier' => $user->premium_tier,
                'avatar' => $user->avatar,
                'avatar_url' => $user->avatar_url,
                'updated_at' => $user->updated_at?->toIso8601String(),
                'shop_name' => $user->shop_name,
                'shop_slug' => $user->shop_slug,
                'payout_method' => $user->payout_method ?? 'GCash',
                'payout_account_name' => $user->payout_account_name ?? '',
                'payout_account_number' => $user->payout_account_number ?? '',
                'has_payout_account' => !empty($user->payout_account_number),
                'balance' => $readyForPayout,
                'ready_for_payout' => $readyForPayout,
                'ledger_balance' => $currentBalance,
                'gross_sales' => $grossSales,
                'platform_fees' => $platformFees,
                'net_sales' => $netSales,
                'payouts' => $payouts,
                'orders_in_progress' => $ordersInProgress,
                'held_for_dispute' => $heldForDispute,
                'recent_orders' => $recentOrders,
            ];
        });
    }
}
