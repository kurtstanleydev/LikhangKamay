<?php
namespace App\Services;
use App\Models\Order;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
class ShopAnalyticsService {
    public function getAnalyticsRollup(int $sellerId, ?string $date = null, int $stockThreshold = 10): array {
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $targetDate = $date ?: $today;
        $cacheKey = "seller_{$sellerId}_analytics_daily_rollup_{$targetDate}";
        $ttl = ($targetDate === $today) ? 86400 : 2592000;
        return Cache::remember($cacheKey, $ttl, function () use ($sellerId, $targetDate, $stockThreshold) {
            return [
                'date' => $targetDate,
                'daily' => $this->calculateDailySnapshot($sellerId, $targetDate),
                'all_time' => $this->calculateAllTimeSummary($sellerId),
                'low_stock_alerts' => $this->calculateLowStockAlerts($sellerId, $stockThreshold),
                'generated_at' => Carbon::now(config('app.timezone'))->toIso8601String(),
            ];
        });
    }
    public function clearCache(int $sellerId, ?string $date = null): void {
        $targetDate = $date ?: Carbon::now(config('app.timezone'))->toDateString();
        Cache::forget("seller_{$sellerId}_analytics_daily_rollup_{$targetDate}");
    }
    private function calculateDailySnapshot(int $sellerId, string $date): array {
        $dailyOrders = Order::query()
            ->where('artisan_id', $sellerId)
            ->where(function ($q) {
                $q->where('is_test', false)->orWhereNull('is_test');
            })->whereDate('created_at', $date)->get();
        $completedSales = (float) $dailyOrders->where('status', 'Completed')->sum(function (Order $order) {
            return $order->getResolvedSellerNetAmount();
        });
        return ['sales' => round($completedSales, 2), 'orders_count' => $dailyOrders->count(), 'completed_orders_count' => $dailyOrders->where('status', 'Completed')->count()];
    }
    private function calculateAllTimeSummary(int $sellerId): array {
        $orders = Order::query()
            ->where('artisan_id', $sellerId)
            ->where(function ($q) {
                $q->where('is_test', false)->orWhereNull('is_test');
            })->get();
        $completedOrders = $orders->where('status', 'Completed');
        $totalSales = (float) $completedOrders->sum(function (Order $order) {
            return $order->getResolvedSellerNetAmount();
        });
        $completedCount = $completedOrders->count();
        $aov = $completedCount > 0 ? ($totalSales / $completedCount) : 0.0;
        $statusBreakdown = ['Pending' => 0, 'Processing' => 0, 'Shipped' => 0, 'Completed' => 0, 'Cancelled' => 0];
        foreach ($orders as $order) {
            $status = $order->status;
            if (array_key_exists($status, $statusBreakdown)) { $statusBreakdown[$status]++; }
        }
        return ['total_sales' => round($totalSales, 2), 'orders_count' => $completedCount, 'aov' => round($aov, 2), 'orders_by_status' => $statusBreakdown];
    }
    private function calculateLowStockAlerts(int $sellerId, int $threshold): array {
        $lowStockProducts = Product::query()
            ->where('user_id', $sellerId)->whereIn('status', ['Active', 'pending_review', 'flagged', 'rejected'])->where('stock', '<', $threshold)->select(['id', 'sku', 'name', 'stock', 'price'])->get();
        return [
            'count' => $lowStockProducts->count(),
            'threshold' => $threshold,
            'products' => $lowStockProducts->map(fn (Product $p) => ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'stock' => $p->stock, 'price' => round((float) $p->price, 2)])->toArray(),
        ];
    }
}
