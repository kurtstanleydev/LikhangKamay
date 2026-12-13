<?php

namespace App\Services\HR;

use App\Models\Employee;
use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Payroll;
use App\Models\Review;
use App\Models\StockRequest;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Support\Carbon;

class StaffHubPayloadService
{
    /**
     * Build the role-specific Staff Dashboard hub payload, executing only the
     * metric COUNT queries actually displayed for the staff member's variant and modules.
     *
     * @param  array<int, string>  $visibleModules
     * @return array<string, mixed>
     */
    public function buildHubPayload(User $user, User $seller, array $visibleModules, int $unreadTeamMessages): array
    {
        $presetKey = $user->staff_role_preset_key ?: 'custom';
        $variant = match ($presetKey) {
            'customer_support', 'custom' => 'crm',
            'stock_clerk' => 'procurement',
            'accountant' => 'accounting',
            'shop_manager' => 'crm',
            default => $presetKey,
        };

        $variantOrder = $this->resolveVariantCardOrder($variant);
        $activeCards = array_values(array_filter(
            $variantOrder,
            fn (string $key) => $key === 'deliveries' || in_array($key, $visibleModules, true)
        ));

        $metrics = $this->resolveRequiredMetrics($user, $seller->id, $variant, $activeCards, $unreadTeamMessages);
        $variantMeta = $this->buildVariantMeta($user, $seller->id, $presetKey, $variant, $metrics);

        return [
            'variant' => $variant,
            'presetKey' => $presetKey,
            'sellerName' => $seller->shop_name ?: $seller->name,
            'staffName' => $user->name,
            'visibleModules' => array_values($visibleModules),
            'teamMessagesRoute' => 'team-messages.index',
            ...$variantMeta,
            'cards' => $this->buildCards($activeCards, $metrics),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function resolveVariantCardOrder(string $variant): array
    {
        return match ($variant) {
            'hr' => ['hr', 'team_messages', 'accounting'],
            'accounting' => ['accounting', 'team_messages', 'orders'],
            'procurement' => ['procurement', 'stock_requests', 'team_messages'],
            'driver' => ['deliveries', 'orders', 'team_messages'],
            default => ['orders', 'reviews', 'team_messages', 'products', 'analytics', 'hr', 'accounting', 'procurement', 'stock_requests'],
        };
    }

    /**
     * Query only the counters needed by the active variant header stats and visible cards.
     *
     * @param  array<int, string>  $activeCards
     * @return array<string, int>
     */
    private function resolveRequiredMetrics(User $user, int $sellerId, string $variant, array $activeCards, int $unreadTeamMessages): array
    {
        $hasCard = fn (string $key): bool => in_array($key, $activeCards, true);

        $needEmployees = $variant === 'hr' || $hasCard('hr');
        $needPayrolls = ($variant === 'hr' && $user->hasStaffCapability(User::CAP_VIEW_PAYROLL))
            || ($variant === 'accounting' && $user->hasStaffCapability(User::CAP_VIEW_PAYROLL))
            || $hasCard('accounting');
        $needPendingReleases = $variant === 'accounting' || $hasCard('accounting');
        $needInboundRequests = $variant === 'procurement' || $hasCard('stock_requests');
        $needSupplies = $variant === 'procurement' || $hasCard('procurement') || $hasCard('products');
        $needOrdersAttention = $variant === 'crm' || $hasCard('orders');
        $needActiveReturns = $variant === 'crm' || $hasCard('analytics');
        $needReviews = $variant === 'crm' || $hasCard('reviews');
        $needDriverDeliveries = $variant === 'driver' || $hasCard('deliveries');

        $employeeCount = 0;
        $activeEmployees = 0;
        if ($needEmployees) {
            $empAgg = Employee::where('user_id', $sellerId)
                ->selectRaw("COUNT(*) as total_count, SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) as active_count")
                ->first();
            $employeeCount = (int) ($empAgg->total_count ?? 0);
            $activeEmployees = (int) ($empAgg->active_count ?? 0);
        }

        $pendingPayrolls = $needPayrolls
            ? Payroll::where('user_id', $sellerId)->where('status', 'Pending')->count()
            : 0;

        $pendingReleases = $needPendingReleases
            ? StockRequest::where('user_id', $sellerId)->where('status', StockRequest::STATUS_PENDING)->count()
            : 0;

        $inboundRequests = $needInboundRequests
            ? StockRequest::where('user_id', $sellerId)
                ->whereIn('status', [
                    StockRequest::STATUS_ACCOUNTING_APPROVED,
                    StockRequest::STATUS_ORDERED,
                    StockRequest::STATUS_PARTIALLY_RECEIVED,
                    StockRequest::STATUS_RECEIVED,
                ])
                ->count()
            : 0;

        $supplyCount = 0;
        $lowStockCount = 0;
        if ($needSupplies) {
            $supAgg = Supply::where('user_id', $sellerId)
                ->selectRaw('COUNT(*) as total_count, SUM(CASE WHEN quantity <= 5 THEN 1 ELSE 0 END) as low_count')
                ->first();
            $supplyCount = (int) ($supAgg->total_count ?? 0);
            $lowStockCount = (int) ($supAgg->low_count ?? 0);
        }

        $ordersNeedingAttention = 0;
        $activeReturns = 0;
        if ($needOrdersAttention || $needActiveReturns) {
            $orderAgg = Order::where('artisan_id', $sellerId)
                ->whereIn('status', ['Pending', 'Refund/Return'])
                ->selectRaw("COUNT(*) as attention_count, SUM(CASE WHEN status = 'Refund/Return' THEN 1 ELSE 0 END) as returns_count")
                ->first();
            $ordersNeedingAttention = (int) ($orderAgg->attention_count ?? 0);
            $activeReturns = (int) ($orderAgg->returns_count ?? 0);
        }

        $unresolvedReviews = $needReviews
            ? Review::query()
                ->whereNull('seller_reply')
                ->whereHas('product', fn ($query) => $query->where('user_id', $sellerId))
                ->count()
            : 0;

        $driverDeliveriesToday = 0;
        if ($needDriverDeliveries) {
            $employeeId = $user->employee?->id ?? ($user->employee_id ?? null);
            $driverDeliveriesToday = OrderDelivery::query()
                ->where('provider', OrderDelivery::PROVIDER_IN_HOUSE)
                ->where(function ($q) use ($user, $employeeId) {
                    $q->where('driver_user_id', $user->id);
                    if ($employeeId) {
                        $q->orWhere('driver_employee_id', $employeeId);
                    }
                })
                ->where(function ($q) {
                    $q->whereDate('dispatched_at', Carbon::today())
                        ->orWhereDate('delivered_at', Carbon::today());
                })
                ->count();
        }

        return [
            'employeeCount' => $employeeCount,
            'activeEmployees' => $activeEmployees,
            'pendingPayrolls' => $pendingPayrolls,
            'pendingReleases' => $pendingReleases,
            'inboundRequests' => $inboundRequests,
            'supplyCount' => $supplyCount,
            'lowStockCount' => $lowStockCount,
            'ordersNeedingAttention' => $ordersNeedingAttention,
            'activeReturns' => $activeReturns,
            'unresolvedReviews' => $unresolvedReviews,
            'unreadTeamMessages' => $unreadTeamMessages,
            'driverDeliveriesToday' => $driverDeliveriesToday,
        ];
    }

    /**
     * @param  array<string, int>  $metrics
     * @return array<string, mixed>
     */
    private function buildVariantMeta(User $user, int $sellerId, string $presetKey, string $variant, array $metrics): array
    {
        return match ($variant) {
            'driver' => [
                'title' => 'Logistics Hub',
                'subtitle' => 'Local delivery dispatches, route runs, and proof-of-delivery checkpoints.',
                'eyebrow' => 'Driver Workspace',
                'focus' => 'Logistics & Dispatch',
                'theme' => 'clay',
                'stats' => [
                    ['label' => 'Today Deliveries', 'value' => $metrics['driverDeliveriesToday'], 'tone' => 'emerald', 'routeName' => 'staff.deliveries'],
                    ['label' => 'Unread Team Messages', 'value' => $metrics['unreadTeamMessages'], 'tone' => 'sky', 'routeName' => 'team-messages.index'],
                ],
                'highlights' => [
                    'Complete your quick face photo and store location check to start your shift.',
                    'Once on duty, your local delivery dispatches will appear in your delivery console.',
                ],
            ],
            'hr' => [
                'title' => 'HR Hub',
                'subtitle' => 'Employee records, payroll preparation, and people operations.',
                'eyebrow' => 'Staff Workspace',
                'focus' => 'Human Resources',
                'theme' => 'clay',
                'stats' => array_values(array_filter([
                    ['label' => 'Employees', 'value' => $metrics['employeeCount'], 'routeName' => 'hr.index'],
                    ['label' => 'Active Staff', 'value' => $metrics['activeEmployees'], 'routeName' => 'hr.index'],
                    $user->hasStaffCapability(User::CAP_VIEW_PAYROLL)
                        ? ['label' => 'Pending Payrolls', 'value' => $metrics['pendingPayrolls'], 'routeName' => 'hr.index']
                        : null,
                    ['label' => 'Unread Team Messages', 'value' => $metrics['unreadTeamMessages'], 'routeName' => 'team-messages.index'],
                ])),
                'highlights' => [
                    'Keep employee records accurate and payroll drafts ready for accounting review.',
                    'Use the team inbox to confirm staffing updates with the shop owner.',
                ],
            ],
            'accounting' => [
                'title' => 'Accounting Hub',
                'subtitle' => 'Fund releases, payroll approvals, and finance checkpoints.',
                'eyebrow' => 'Staff Workspace',
                'focus' => 'Accounting',
                'theme' => 'emerald',
                'stats' => array_values(array_filter([
                    ['label' => 'Requests Awaiting Release', 'value' => $metrics['pendingReleases'], 'tone' => 'emerald', 'routeName' => 'accounting.index'],
                    $user->hasStaffCapability(User::CAP_VIEW_PAYROLL)
                        ? ['label' => 'Pending Payroll Approvals', 'value' => $metrics['pendingPayrolls'], 'tone' => 'amber', 'routeName' => 'hr.index']
                        : null,
                    ['label' => 'Unread Team Messages', 'value' => $metrics['unreadTeamMessages'], 'tone' => 'sky', 'routeName' => 'team-messages.index'],
                    $user->hasStaffCapability(User::CAP_VIEW_REVENUE)
                        ? ['label' => 'Completed Orders', 'value' => Order::where('artisan_id', $sellerId)->where('status', 'Completed')->count(), 'tone' => 'violet', 'routeName' => 'orders.index']
                        : null,
                ])),
                'highlights' => [
                    'Prioritize stock-request releases and payroll approvals that unblock operations.',
                    'Coordinate handoffs with HR and procurement without leaving the workspace.',
                ],
            ],
            'procurement' => [
                'title' => 'Procurement Hub',
                'subtitle' => 'Inventory health, supply requests, and inbound stock coordination.',
                'eyebrow' => 'Staff Workspace',
                'focus' => 'Procurement',
                'theme' => 'amber',
                'stats' => [
                    ['label' => 'Tracked Supplies', 'value' => $metrics['supplyCount'], 'tone' => 'amber', 'routeName' => 'procurement.index'],
                    ['label' => 'Low Stock Items', 'value' => $metrics['lowStockCount'], 'tone' => 'red', 'routeName' => 'procurement.index'],
                    ['label' => 'Inbound Requests', 'value' => $metrics['inboundRequests'], 'tone' => 'indigo', 'routeName' => 'procurement.index'],
                    ['label' => 'Unread Team Messages', 'value' => $metrics['unreadTeamMessages'], 'tone' => 'sky', 'routeName' => 'team-messages.index'],
                ],
                'highlights' => [
                    'Monitor inventory pressure points before stockouts affect production.',
                    'Track incoming stock requests from approval through receiving.',
                ],
            ],
            default => [
                'title' => $presetKey === 'customer_support' ? 'Customer Support Hub' : 'Custom CRM Hub',
                'subtitle' => 'Orders, returns, reviews, and team coordination in one place.',
                'eyebrow' => 'Staff Workspace',
                'focus' => $presetKey === 'customer_support' ? 'Customer Support' : 'Custom Access',
                'theme' => 'sky',
                'stats' => [
                    ['label' => 'Orders Needing Attention', 'value' => $metrics['ordersNeedingAttention'], 'tone' => 'sky', 'routeName' => 'orders.index'],
                    ['label' => 'Active Returns', 'value' => $metrics['activeReturns'], 'tone' => 'amber', 'routeName' => 'orders.index'],
                    ['label' => 'Reviews Awaiting Reply', 'value' => $metrics['unresolvedReviews'], 'tone' => 'violet', 'routeName' => 'reviews.index'],
                    ['label' => 'Unread Team Messages', 'value' => $metrics['unreadTeamMessages'], 'tone' => 'emerald', 'routeName' => 'team-messages.index'],
                ],
                'highlights' => [
                    'Stay on top of orders, replacements, and customer feedback without using the owner dashboard.',
                    'Custom access only surfaces tools the shop owner explicitly granted to this staff account.',
                ],
            ],
        };
    }

    /**
     * @param  array<int, string>  $activeCards
     * @param  array<string, int>  $metrics
     * @return array<int, array<string, mixed>>
     */
    private function buildCards(array $activeCards, array $metrics): array
    {
        $catalog = [
            'hr' => [
                'module' => 'hr',
                'title' => 'Employee Directory',
                'description' => 'Manage employees, linked staff accounts, and payroll preparation.',
                'routeName' => 'hr.index',
                'metricLabel' => 'Employees',
                'metricValue' => $metrics['employeeCount'],
                'tone' => 'clay',
            ],
            'accounting' => [
                'module' => 'accounting',
                'title' => 'Accounting Queue',
                'description' => 'Review fund releases and payroll approvals waiting for action.',
                'routeName' => 'accounting.index',
                'metricLabel' => 'Pending Items',
                'metricValue' => $metrics['pendingReleases'] + $metrics['pendingPayrolls'],
                'tone' => 'emerald',
            ],
            'procurement' => [
                'module' => 'procurement',
                'title' => 'Inventory Control',
                'description' => 'Track supply levels and restocking activity.',
                'routeName' => 'procurement.index',
                'metricLabel' => 'Tracked Supplies',
                'metricValue' => $metrics['supplyCount'],
                'tone' => 'amber',
            ],
            'stock_requests' => [
                'module' => 'stock_requests',
                'title' => 'Stock Requests',
                'description' => 'Monitor requests moving through approval and receiving.',
                'routeName' => 'stock-requests.index',
                'metricLabel' => 'Inbound',
                'metricValue' => $metrics['inboundRequests'],
                'tone' => 'indigo',
            ],
            'orders' => [
                'module' => 'orders',
                'title' => 'Orders Needing Attention',
                'description' => 'Jump into pending orders and active replacements quickly.',
                'routeName' => 'orders.index',
                'metricLabel' => 'Needs Action',
                'metricValue' => $metrics['ordersNeedingAttention'],
                'tone' => 'sky',
            ],
            'reviews' => [
                'module' => 'reviews',
                'title' => 'Reviews Queue',
                'description' => 'Reply to customer feedback and close the loop on issues.',
                'routeName' => 'reviews.index',
                'metricLabel' => 'Awaiting Reply',
                'metricValue' => $metrics['unresolvedReviews'],
                'tone' => 'violet',
            ],
            'products' => [
                'module' => 'products',
                'title' => 'Product Manager',
                'description' => 'Review listings and stock-sensitive products from your granted access.',
                'routeName' => 'products.index',
                'metricLabel' => 'Low Stock Items',
                'metricValue' => $metrics['lowStockCount'],
                'tone' => 'rose',
            ],
            'analytics' => [
                'module' => 'analytics',
                'title' => 'Analytics Snapshot',
                'description' => 'Open the allowed analytics view for shop performance context.',
                'routeName' => 'analytics.index',
                'metricLabel' => 'Returns in Flow',
                'metricValue' => $metrics['activeReturns'],
                'tone' => 'slate',
            ],
            'deliveries' => [
                'module' => 'deliveries',
                'title' => 'Delivery Console',
                'description' => 'View route dispatches and complete drop-offs with proof-of-delivery.',
                'routeName' => 'staff.deliveries',
                'metricLabel' => 'Deliveries',
                'metricValue' => $metrics['driverDeliveriesToday'] ?? 0,
                'tone' => 'clay',
            ],
            'team_messages' => [
                'module' => 'team_messages',
                'title' => 'Team Inbox',
                'description' => 'Coordinate with the owner and teammates without using buyer chat.',
                'routeName' => 'team-messages.index',
                'metricLabel' => 'Unread',
                'metricValue' => $metrics['unreadTeamMessages'],
                'tone' => 'emerald',
            ],
        ];

        return array_values(array_filter(array_map(
            fn (string $key) => $catalog[$key] ?? null,
            $activeCards
        )));
    }
}
