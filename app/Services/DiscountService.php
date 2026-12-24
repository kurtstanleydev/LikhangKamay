<?php
namespace App\Services;
use App\Models\Discount;
use App\Models\Product;
use App\Models\User;
use App\Models\SellerActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
class DiscountService {
    public function createDiscounts(User $seller, array $data): array {
        return DB::transaction(function () use ($seller, $data) {
            $createdDiscounts = [];
            $allValidProductIds = [];
            if (!empty($data['items']) && is_array($data['items'])) {
                $grouped = [];
                foreach ($data['items'] as $item) {
                    $pid = (int) $item['product_id'];
                    $type = $item['type'] ?? ($data['type'] ?? 'percentage');
                    $val = (float) ($item['value'] ?? ($data['value'] ?? 0));
                    $key = "{$type}_{$val}";
                    if (!isset($grouped[$key])) {
                        $grouped[$key] = [
                            'type' => $type,
                            'value' => $val,
                            'product_ids' => [],
                        ];
                    }
                    $grouped[$key]['product_ids'][] = $pid;
                }
                foreach ($grouped as $group) {
                    $validProductIds = Product::where('user_id', $seller->id)->whereIn('id', $group['product_ids'])->pluck('id')->all();
                    if (empty($validProductIds)) { continue; }
                    $discount = Discount::create([
                        'user_id' => $seller->id,
                        'name' => $data['name'] ?? null,
                        'type' => $group['type'],
                        'value' => $group['value'],
                        'promo_stock' => isset($data['promo_stock']) ? (int) $data['promo_stock'] : null,
                        'max_purchase_limit' => isset($data['max_purchase_limit']) ? (int) $data['max_purchase_limit'] : null,
                        'start_at' => $data['start_at'],
                        'end_at' => $data['end_at'],
                        'is_active' => $data['is_active'] ?? true,
                        'is_followers_only' => (bool) ($data['is_followers_only'] ?? false),
                    ]);
                    $discount->products()->sync($validProductIds);
                    $createdDiscounts[] = $discount;
                    $allValidProductIds = array_merge($allValidProductIds, $validProductIds);
                    SellerActivityLog::recordEvent([
                        'seller_owner_id' => $seller->id,
                        'actor_user_id' => auth()->id() ?? $seller->id,
                        'actor_type' => SellerActivityLog::resolveActorType(auth()->user() ?? $seller, 'owner'),
                        'category' => 'operations',
                        'module' => 'discounts',
                        'event_type' => 'discount_created',
                        'severity' => 'success',
                        'status' => 'active',
                        'title' => 'Discount Promotion Created',
                        'summary' => 'Created promotion: ' . ($discount->name ?: ($discount->type === 'percentage' ? "{$discount->value}% OFF" : "PHP {$discount->value} OFF")),
                        'subject_type' => Discount::class,
                        'subject_id' => $discount->id,
                        'subject_label' => $discount->name ?: "Promo #{$discount->id}",
                        'reference' => "PROMO-{$discount->id}",
                        'amount_label' => $discount->type === 'percentage' ? "{$discount->value}%" : 'PHP ' . number_format((float) $discount->value, 2),
                        'details' => ['type' => $discount->type, 'value' => (float) $discount->value, 'products_count' => count($validProductIds)],
                        'target_url' => route('discounts.index'),
                        'target_label' => 'View Discounts',
                    ]);
                }
            } else {
                $discount = $this->createDiscount($seller, $data, $data['product_ids'] ?? []);
                $createdDiscounts[] = $discount;
                $allValidProductIds = $discount->products()->pluck('products.id')->all();
            }
            $this->clearSellerProductCaches($seller->id, array_unique($allValidProductIds));
            return $createdDiscounts;
        });
    }
    public function createDiscount(User $seller, array $data, array $productIds): Discount {
        $discount = Discount::create([
            'user_id' => $seller->id,
            'name' => $data['name'] ?? null,
            'type' => $data['type'],
            'value' => (float) $data['value'],
            'promo_stock' => isset($data['promo_stock']) ? (int) $data['promo_stock'] : null,
            'max_purchase_limit' => isset($data['max_purchase_limit']) ? (int) $data['max_purchase_limit'] : null,
            'start_at' => $data['start_at'],
            'end_at' => $data['end_at'],
            'is_active' => $data['is_active'] ?? true,
            'is_followers_only' => (bool) ($data['is_followers_only'] ?? false),
        ]);
        $validProductIds = Product::where('user_id', $seller->id)->whereIn('id', $productIds)->pluck('id')->all();
        $discount->products()->sync($validProductIds);
        SellerActivityLog::recordEvent([
            'seller_owner_id' => $seller->id,
            'actor_user_id' => auth()->id() ?? $seller->id,
            'actor_type' => SellerActivityLog::resolveActorType(auth()->user() ?? $seller, 'owner'),
            'category' => 'operations',
            'module' => 'discounts',
            'event_type' => 'discount_created',
            'severity' => 'success',
            'status' => 'active',
            'title' => 'Discount Promotion Created',
            'summary' => 'Created promotion: ' . ($discount->name ?: ($discount->type === 'percentage' ? "{$discount->value}% OFF" : "PHP {$discount->value} OFF")),
            'subject_type' => Discount::class,
            'subject_id' => $discount->id,
            'subject_label' => $discount->name ?: "Promo #{$discount->id}",
            'reference' => "PROMO-{$discount->id}",
            'amount_label' => $discount->type === 'percentage' ? "{$discount->value}%" : 'PHP ' . number_format((float) $discount->value, 2),
            'details' => ['type' => $discount->type, 'value' => (float) $discount->value, 'products_count' => count($validProductIds)],
            'target_url' => route('discounts.index'),
            'target_label' => 'View Discounts',
        ]);
        return $discount;
    }
    public function updateDiscount(Discount $discount, array $data): Discount {
        return DB::transaction(function () use ($discount, $data) {
            $discount->update([
                'name' => $data['name'] ?? null,
                'type' => $data['type'] ?? $discount->type,
                'value' => isset($data['value']) ? (float) $data['value'] : $discount->value,
                'promo_stock' => isset($data['promo_stock']) ? (int) $data['promo_stock'] : $discount->promo_stock,
                'max_purchase_limit' => isset($data['max_purchase_limit']) ? (int) $data['max_purchase_limit'] : $discount->max_purchase_limit,
                'start_at' => $data['start_at'] ?? $discount->start_at,
                'end_at' => $data['end_at'] ?? $discount->end_at,
                'is_followers_only' => isset($data['is_followers_only']) ? (bool) $data['is_followers_only'] : $discount->is_followers_only,
            ]);
            if (isset($data['product_ids']) && is_array($data['product_ids'])) {
                $validProductIds = Product::where('user_id', $discount->user_id)->whereIn('id', $data['product_ids'])->pluck('id')->all();
                $discount->products()->sync($validProductIds);
            } elseif (isset($data['items']) && is_array($data['items'])) {
                $pids = array_column($data['items'], 'product_id');
                $validProductIds = Product::where('user_id', $discount->user_id)->whereIn('id', $pids)->pluck('id')->all();
                $discount->products()->sync($validProductIds);
            }
            $productIds = $discount->products()->pluck('products.id')->all();
            $this->clearSellerProductCaches($discount->user_id, $productIds);
            SellerActivityLog::recordEvent([
                'seller_owner_id' => $discount->user_id,
                'actor_user_id' => auth()->id() ?? $discount->user_id,
                'actor_type' => SellerActivityLog::resolveActorType(auth()->user(), 'owner'),
                'category' => 'operations',
                'module' => 'discounts',
                'event_type' => 'discount_updated',
                'severity' => 'info',
                'status' => $discount->is_active ? 'active' : 'inactive',
                'title' => 'Discount Promotion Updated',
                'summary' => 'Updated promotion: ' . ($discount->name ?: "Promo #{$discount->id}"),
                'subject_type' => Discount::class,
                'subject_id' => $discount->id,
                'subject_label' => $discount->name ?: "Promo #{$discount->id}",
                'reference' => "PROMO-{$discount->id}",
                'amount_label' => $discount->type === 'percentage' ? "{$discount->value}%" : 'PHP ' . number_format((float) $discount->value, 2),
                'details' => [
                    'after' => ['name' => $discount->name, 'type' => $discount->type, 'value' => (float) $discount->value, 'is_active' => (bool) $discount->is_active],
                ],
                'target_url' => route('discounts.index'),
                'target_label' => 'View Discounts',
            ]);
            return $discount;
        });
    }
    public function deactivateDiscount(Discount $discount): void {
        DB::transaction(function () use ($discount) {
            $discount->update(['is_active' => false]);
            $productIds = $discount->products()->pluck('products.id')->all();
            $this->clearSellerProductCaches($discount->user_id, $productIds);
            SellerActivityLog::recordEvent([
                'seller_owner_id' => $discount->user_id,
                'actor_user_id' => auth()->id() ?? $discount->user_id,
                'actor_type' => SellerActivityLog::resolveActorType(auth()->user(), 'owner'),
                'category' => 'operations',
                'module' => 'discounts',
                'event_type' => 'discount_deactivated',
                'severity' => 'warning',
                'status' => 'expired',
                'title' => 'Discount Promotion Deactivated',
                'summary' => 'Deactivated promotion: ' . ($discount->name ?: "Promo #{$discount->id}"),
                'subject_type' => Discount::class,
                'subject_id' => $discount->id,
                'subject_label' => $discount->name ?: "Promo #{$discount->id}",
                'reference' => "PROMO-{$discount->id}",
                'target_url' => route('discounts.index'),
                'target_label' => 'View Discounts',
            ]);
        });
    }
    public function clearSellerProductCaches(int $sellerId, array $productIds = []): void {
        \App\Services\CatalogService::clearCatalogDefaultCache();
        Cache::forget("seller_{$sellerId}_products");
        Cache::forget("seller_{$sellerId}_best_sellers");
        Cache::forget("seller_{$sellerId}_stats");
        Cache::forget('home_sponsored_products');
        Cache::forget('home_featured_products_pool');
    }
}
