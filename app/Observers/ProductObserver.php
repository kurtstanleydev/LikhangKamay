<?php
namespace App\Observers;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
class ProductObserver {
    public function saved(Product $product): void { $this->clearProductCache($product); }
    public function deleted(Product $product): void { $this->clearProductCache($product); }
    public function restored(Product $product): void { $this->clearProductCache($product); }
    public function forceDeleted(Product $product): void { $this->clearProductCache($product); }
    protected function clearProductCache(Product $product): void {
        if ($product->user_id) {
            Cache::forget("seller_{$product->user_id}_products");
            Cache::forget("seller_{$product->user_id}_best_sellers");
            Cache::forget("seller_{$product->user_id}_active_products_count");
        }
    }
}
