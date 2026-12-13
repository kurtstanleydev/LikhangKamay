<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;

class OrderStockRestorationService
{
    /**
     * Restore product stock, synchronized finished-goods supply quantity, and promo_sold quotas
     * for all items in a cancelled/rejected order. Must be invoked inside a DB::transaction().
     */
    public function restoreForOrder(Order $order, bool $lockForUpdate = true): void
    {
        $order->loadMissing(['items']);
        $productIds = $order->items
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if (empty($productIds)) {
            return;
        }

        $productQuery = Product::query()
            ->with(['supply', 'discounts'])
            ->whereIn('id', $productIds)
            ->orderBy('id');

        if ($lockForUpdate) {
            $productQuery->lockForUpdate();
        }

        $products = $productQuery->get()->keyBy('id');

        $discountIds = $order->items
            ->map(function ($item) use ($products) {
                if (!empty($item->discount_id)) {
                    return (int) $item->discount_id;
                }
                $product = $products->get((int) $item->product_id);
                if ($product && $product->has_discount && $product->discount_info) {
                    return isset($product->discount_info['id']) ? (int) $product->discount_info['id'] : null;
                }
                return null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $discounts = !empty($discountIds)
            ? Discount::whereIn('id', $discountIds)->get()->keyBy('id')
            : collect();

        foreach ($order->items as $item) {
            /** @var Product|null $product */
            $product = $products->get((int) $item->product_id);
            if (!$product) {
                continue;
            }

            $product->increment('stock', $item->quantity);

            if ($product->track_as_supply && $product->supply) {
                $product->supply->update(['quantity' => (int) $product->stock]);
            }

            $targetDiscountId = $item->discount_id
                ?: ($product->has_discount && $product->discount_info ? ($product->discount_info['id'] ?? null) : null);

            if ($targetDiscountId) {
                $discount = $discounts->get((int) $targetDiscountId);
                $maxLimit = $discount?->max_purchase_limit ?? ($product->discount_info['max_purchase_limit'] ?? null);
                $promoCount = ($maxLimit !== null && $maxLimit > 0) ? min($item->quantity, $maxLimit) : $item->quantity;

                if ($promoCount > 0) {
                    Discount::where('id', $targetDiscountId)
                        ->where('promo_sold', '>=', $promoCount)
                        ->decrement('promo_sold', $promoCount);
                }
            }
        }
    }
}
