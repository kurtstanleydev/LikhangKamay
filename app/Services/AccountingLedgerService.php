<?php

namespace App\Services;

use App\Casts\PostgresCompatibleBoolean;
use App\Models\Order;
use App\Models\Payroll;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\Accounting\AccountingLedgerReportingService;
use App\Services\Accounting\AccountingLedgerSerializer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountingLedgerService
{
    private AccountingLedgerSerializer $serializer;
    private AccountingLedgerReportingService $reporting;

    public function __construct(
        ?AccountingLedgerSerializer $serializer = null,
        ?AccountingLedgerReportingService $reporting = null
    ) {
        $this->serializer = $serializer ?? app(AccountingLedgerSerializer::class);
        $this->reporting = $reporting ?? app(AccountingLedgerReportingService::class);
    }

    public static function normalizeCalendarDate(mixed $rawDate): string
    {
        if (!is_string($rawDate)) {
            return '';
        }

        $trimmed = trim($rawDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return '';
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if (!$parsed || $parsed->format('Y-m-d') !== $trimmed) {
            return '';
        }

        return $trimmed;
    }

    public function getLedgerData(
        User $seller,
        string $tab,
        string $type,
        string $search,
        string $ledgerStatus = 'all',
        string $startDate = '',
        string $endDate = '',
        string $paymentChannel = 'all'
    ): array {
        $startDate = self::normalizeCalendarDate($startDate);
        $endDate = self::normalizeCalendarDate($endDate);

        $financials = $this->buildFinancialSnapshot($seller);
        $channelBreakdown = $this->reporting->buildChannelBreakdown($seller, $startDate, $endDate);
        $normalizedChannel = $this->reporting->normalizePaymentChannel($paymentChannel);

        if ($tab === 'pending') {
            $pendingQuery = $this->buildLedgerQuery($seller, 'pending', $type, $search, $ledgerStatus, $startDate, $endDate, $normalizedChannel);
            $pendingPaginator = $pendingQuery->paginate(10, ['*'], 'page_pending');
            $pendingPaginator->setCollection(collect($this->serializer->enrichAndSerialize($pendingPaginator->getCollection(), $seller, $financials['balance'])));

            $historyPaginator = new LengthAwarePaginator([], 0, 10, 1, [
                'path' => route('accounting.index'),
                'pageName' => 'page_history',
                'query' => request()->query(),
            ]);
        } else {
            $historyQuery = $this->buildLedgerQuery($seller, 'history', $type, $search, $ledgerStatus, $startDate, $endDate, $normalizedChannel);
            $historyPaginator = $historyQuery->paginate(10, ['*'], 'page_history');
            $historyPaginator->setCollection(collect($this->serializer->enrichAndSerialize($historyPaginator->getCollection(), $seller, $financials['balance'])));

            $pendingPaginator = new LengthAwarePaginator([], 0, 10, 1, [
                'path' => route('accounting.index'),
                'pageName' => 'page_pending',
                'query' => request()->query(),
            ]);
        }

        return [
            'pendingRequests' => $pendingPaginator,
            'history' => $historyPaginator,
            'channelBreakdown' => $channelBreakdown,
            'finances' => [
                'baseFunds' => $financials['base_funds'],
                'revenue' => $financials['revenue'],
                'expenses' => $financials['expenses'],
                'balance' => $financials['balance'],
                'payouts' => $financials['payouts'],
                'readyForPayout' => $financials['ready_for_payout'],
                'ordersInProgress' => $financials['orders_in_progress'],
                'heldForDispute' => $financials['held_for_dispute'],
            ],
        ];
    }

    public function buildFinancialSnapshot(User $seller): array
    {
        $userId = $seller->id;
        $isTest = (bool) ($seller->is_test ?? false);

        $orderAgg = Order::where('artisan_id', $userId)
            ->when(!$isTest, fn ($q) => $q->where('is_test', PostgresCompatibleBoolean::dbVal(false)))
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'Completed' THEN seller_net_amount ELSE 0 END), 0) as total_revenue,
                COALESCE(SUM(CASE WHEN status IN ('Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup') THEN seller_net_amount ELSE 0 END), 0) as orders_in_progress,
                COALESCE(SUM(CASE WHEN status = 'Completed' AND (payment_method IN ('COD', 'POS Cash', 'POS GCash', 'POS Maya') OR order_type = ?) THEN seller_net_amount ELSE 0 END), 0) as cod_revenue
            ", [Order::TYPE_POS_WALKIN])
            ->first();

        $totalRevenue = (float) ($orderAgg->total_revenue ?? 0);
        $ordersInProgress = (float) ($orderAgg->orders_in_progress ?? 0);
        $codRevenue = (float) ($orderAgg->cod_revenue ?? 0);

        $heldForDispute = (float) Order::where('artisan_id', $userId)
            ->when(!$isTest, fn ($q) => $q->where('is_test', PostgresCompatibleBoolean::dbVal(false)))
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
            ->sum('seller_net_amount');

        $stockExpenses = StockRequest::where('user_id', $userId)
            ->whereIn('status', [
                StockRequest::STATUS_ACCOUNTING_APPROVED,
                StockRequest::STATUS_ORDERED,
                StockRequest::STATUS_PARTIALLY_RECEIVED,
                StockRequest::STATUS_RECEIVED,
                StockRequest::STATUS_COMPLETED,
            ])
            ->sum('total_cost');

        $payrollExpenses = Payroll::where('user_id', $userId)
            ->when(!$isTest, fn ($q) => $q->where('is_test', PostgresCompatibleBoolean::dbVal(false)))
            ->where('status', 'Paid')
            ->sum('total_amount');

        $totalPayouts = (float) DB::table('payouts')
            ->where('user_id', $userId)
            ->where('status', 'Completed')
            ->sum('amount');

        $onlineRevenue = max(0.00, $totalRevenue - $codRevenue);
        $baseFunds = (float) ($seller->base_funds ?? 0);
        $totalExpenses = (float) $stockExpenses + (float) $payrollExpenses;
        $currentBalance = $baseFunds + $totalRevenue - $totalExpenses - $totalPayouts;
        $readyForPayout = min(max(0.00, $onlineRevenue - $totalExpenses - $totalPayouts - $heldForDispute), max(0.00, $currentBalance));

        return [
            'base_funds' => $baseFunds,
            'revenue' => $totalRevenue,
            'expenses' => $totalExpenses,
            'balance' => $currentBalance,
            'payouts' => $totalPayouts,
            'ready_for_payout' => $readyForPayout,
            'orders_in_progress' => $ordersInProgress,
            'held_for_dispute' => $heldForDispute,
        ];
    }

    public function getExportData(User $seller): array
    {
        return $this->reporting->getExportData($seller, $this->buildFinancialSnapshot($seller));
    }

    public function getProcurementFinancialSummary(int $sellerId, $actor): array
    {
        return $this->reporting->getProcurementFinancialSummary($sellerId, $actor);
    }

    public function getArtisansPayoutLedgerSummary(): Collection
    {
        return $this->reporting->getArtisansPayoutLedgerSummary();
    }

    private function buildLedgerQuery(
        User $seller,
        string $statusGroup,
        string $typeFilter,
        string $searchQuery,
        string $ledgerStatus = 'all',
        string $startDate = '',
        string $endDate = '',
        string $paymentChannel = 'all'
    ) {
        $hasSearch = !empty($searchQuery);

        $stockQuery = DB::table('stock_requests')
            ->select([
                'stock_requests.id',
                DB::raw("'stock_request' as type"),
                'stock_requests.status',
                'stock_requests.created_at',
                'stock_requests.updated_at',
                'stock_requests.total_cost as amount',
                $hasSearch ? 'users.name as requester_name' : DB::raw('NULL as requester_name'),
                $hasSearch ? 'users.role as requester_role' : DB::raw('NULL as requester_role'),
                $hasSearch ? 'supplies.name as detail_name' : DB::raw('NULL as detail_name'),
                $hasSearch ? 'supplies.category as detail_category' : DB::raw('NULL as detail_category'),
                DB::raw('NULL as order_number'),
                DB::raw('NULL as payment_method'),
                DB::raw('NULL as order_type'),
            ])
            ->where('stock_requests.user_id', $seller->id);

        if ($hasSearch) {
            $stockQuery->leftJoin('users', 'stock_requests.requested_by_user_id', '=', 'users.id')
                ->leftJoin('supplies', 'stock_requests.supply_id', '=', 'supplies.id');
        }

        if ($statusGroup === 'pending') {
            $stockQuery->where('stock_requests.status', StockRequest::STATUS_PENDING);
        } else {
            $stockQuery->whereIn('stock_requests.status', [
                StockRequest::STATUS_ACCOUNTING_APPROVED,
                StockRequest::STATUS_ORDERED,
                StockRequest::STATUS_PARTIALLY_RECEIVED,
                StockRequest::STATUS_RECEIVED,
                StockRequest::STATUS_COMPLETED,
                StockRequest::STATUS_REJECTED,
            ]);
        }

        $payrollQuery = DB::table('payrolls')
            ->select([
                'payrolls.id',
                DB::raw("'payroll' as type"),
                'payrolls.status',
                'payrolls.created_at',
                'payrolls.updated_at',
                'payrolls.total_amount as amount',
                $hasSearch ? 'users.name as requester_name' : DB::raw('NULL as requester_name'),
                $hasSearch ? 'users.role as requester_role' : DB::raw('NULL as requester_role'),
                'payrolls.month as detail_name',
                DB::raw('NULL as detail_category'),
                DB::raw('NULL as order_number'),
                DB::raw('NULL as payment_method'),
                DB::raw('NULL as order_type'),
            ])
            ->where('payrolls.user_id', $seller->id);

        if ($hasSearch) {
            $payrollQuery->leftJoin('users', 'payrolls.requested_by_user_id', '=', 'users.id');
        }

        if ($statusGroup === 'pending') {
            $payrollQuery->where('payrolls.status', 'Pending');
        } else {
            $payrollQuery->whereIn('payrolls.status', ['Paid', 'Rejected']);
        }

        $salesQuery = null;
        if ($statusGroup === 'history') {
            $salesQuery = DB::table('orders')
                ->select([
                    'orders.id',
                    DB::raw("'sale' as type"),
                    'orders.status',
                    'orders.created_at',
                    'orders.updated_at',
                    'orders.seller_net_amount as amount',
                    'orders.customer_name as requester_name',
                    DB::raw("'buyer' as requester_role"),
                    'orders.payment_method as detail_name',
                    DB::raw('NULL as detail_category'),
                    'orders.order_number',
                    'orders.payment_method',
                    'orders.order_type',
                ])
                ->where('orders.artisan_id', $seller->id)
                ->where('orders.status', 'Completed')
                ->whereNull('orders.deleted_at');

            if ($paymentChannel !== 'all') {
                $this->reporting->applyPaymentChannelFilter($salesQuery, $paymentChannel);
            }
        }

        $payoutQuery = DB::table('payouts')
            ->select([
                'payouts.id',
                DB::raw("'payout' as type"),
                'payouts.status',
                'payouts.created_at',
                'payouts.updated_at',
                'payouts.amount as amount',
                DB::raw('NULL as requester_name'),
                DB::raw('NULL as requester_role'),
                'payouts.payout_method as detail_name',
                'payouts.reference_number as detail_category',
                DB::raw('NULL as order_number'),
                DB::raw('NULL as payment_method'),
                DB::raw('NULL as order_type'),
            ])
            ->where('payouts.user_id', $seller->id);

        if ($statusGroup === 'pending') {
            $payoutQuery->whereRaw('1 = 0');
        } else {
            $payoutQuery->where('payouts.status', 'Completed');
        }

        if ($paymentChannel !== 'all') {
            $unionQuery = ($typeFilter === 'all' || $typeFilter === 'sale') && $salesQuery
                ? $salesQuery
                : $stockQuery->whereRaw('1 = 0');
        } elseif ($typeFilter !== 'all') {
            $unionQuery = match (true) {
                $typeFilter === 'stock_request' => $stockQuery,
                $typeFilter === 'payroll' => $payrollQuery,
                $typeFilter === 'sale' && $salesQuery !== null => $salesQuery,
                $typeFilter === 'payout' => $payoutQuery,
                default => $stockQuery->whereRaw('1 = 0'),
            };
        } else {
            $unionQuery = $salesQuery
                ? $stockQuery->union($payrollQuery)->union($salesQuery)->union($payoutQuery)
                : $stockQuery->union($payrollQuery)->union($payoutQuery);
        }

        $outerQuery = DB::table(DB::raw("({$unionQuery->toSql()}) as union_table"))
            ->mergeBindings($unionQuery);

        if (!empty($searchQuery)) {
            $outerQuery->where(function ($q) use ($searchQuery) {
                $isPgsql = DB::connection()->getDriverName() === 'pgsql';
                $like = $isPgsql ? 'ILIKE' : 'like';
                $term = '%' . $searchQuery . '%';
                if ($isPgsql) {
                    $q->whereRaw('CAST(id AS TEXT) ILIKE ?', [$term]);
                } else {
                    $q->where('id', 'like', $term);
                }
                $q->orWhere('status', $like, $term)
                    ->orWhere('requester_name', $like, $term)
                    ->orWhere('detail_name', $like, $term)
                    ->orWhere('detail_category', $like, $term)
                    ->orWhere('order_number', $like, $term);
            });
        }

        if (!empty($ledgerStatus) && $ledgerStatus !== 'all') {
            if ($ledgerStatus === 'completed') {
                $outerQuery->whereIn('status', ['Completed', 'Paid', 'Accounting Approved', 'Ordered', 'Partially Received', 'Received']);
            } elseif ($ledgerStatus === 'pending') {
                $outerQuery->where('status', 'Pending');
            } elseif ($ledgerStatus === 'failed') {
                $outerQuery->whereIn('status', ['Rejected', 'Failed', 'Cancelled']);
            }
        }

        $normalizedStartDate = self::normalizeCalendarDate($startDate);
        $normalizedEndDate = self::normalizeCalendarDate($endDate);
        if ($normalizedStartDate !== '') {
            $outerQuery->whereDate('created_at', '>=', $normalizedStartDate);
        }
        if ($normalizedEndDate !== '') {
            $outerQuery->whereDate('created_at', '<=', $normalizedEndDate);
        }

        if ($statusGroup === 'pending') {
            $outerQuery->orderBy('created_at', 'desc');
        } else {
            $outerQuery->orderBy(DB::raw('COALESCE(updated_at, created_at)'), 'desc');
        }

        return $outerQuery;
    }
}
