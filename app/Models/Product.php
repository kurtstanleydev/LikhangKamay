<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use App\Traits\Searchable;
use App\Traits\HasTransformableImages;
use App\Traits\HasTargetedRevisions;
/**
 * @property int $id
 * @property int $user_id
 * @property string $sku
 * @property string $name
 * @property string|null $description
 * @property string $category
 * @property string $status
 * @property string|null $clay_type
 * @property string|null $glaze_type
 * @property string|null $firing_method
 * @property bool $food_safe
 * @property array|null $colors
 * @property float|null $height
 * @property float|null $width
 * @property float|null $weight
 * @property float $price
 * @property float|null $cost_price
 * @property int $stock
 * @property int|null $lead_time
 * @property int $sold
 * @property string|null $cover_photo_path
 * @property array|null $gallery_paths
 * @property string|null $model_3d_path
 * @property string $slug
 * @property bool $track_as_supply
 * @property string|null $production_method
 * @property-read string $img
 * @property-read bool $has3D
 * @property-read float $rating
 * @property-read int $reviews_count
 */
class Product extends Model {
    use HasFactory, SoftDeletes, HasTransformableImages, Searchable, HasTargetedRevisions;
    public static $bypassReview = false;
    protected $fillable = [
        'user_id', 'sku', 'name', 'description', 'category', 'status',
        'clay_type', 'glaze_type', 'firing_method', 'food_safe', 'colors',
        'height', 'width', 'weight',
        'price', 'cost_price', 'stock', 'lead_time', 'sold',
        'cover_photo_path', 'gallery_paths', 'model_3d_path', 'slug',
        'track_as_supply', 'is_sponsored', 'sponsored_until', 'production_method',
        'rejection_reason',
        'is_b2b_supply', 'moq', 'wholesale_price', 'wholesale_min_qty', 'supply_unit'
    ];
    protected $casts = [
        'food_safe' => \App\Casts\PostgresCompatibleBoolean::class,
        'track_as_supply' => \App\Casts\PostgresCompatibleBoolean::class,
        'is_b2b_supply' => \App\Casts\PostgresCompatibleBoolean::class,
        'is_sponsored' => \App\Casts\PostgresCompatibleBoolean::class,
        'sponsored_until' => 'datetime',
        'moq' => 'integer',
        'wholesale_min_qty' => 'integer',
        'wholesale_price' => 'decimal:2',
        'colors' => 'array',
        'gallery_paths' => 'array',
        'has3D' => 'boolean',
    ];
    protected $appends = ['img', 'has3D', 'model_3d_url', 'gallery_urls', 'effective_price', 'has_discount', 'discount_info'];
    public function getImgAttribute() {
        if (!$this->cover_photo_path) return '/images/placeholder.svg';
        return $this->getTransformedUrl($this->cover_photo_path, ['width' => 600, 'quality' => 80, 'format' => 'webp']);
    }
    public function getHas3DAttribute() { return !empty($this->model_3d_path); }
    public function getModel3dUrlAttribute() { return \App\Services\StorageUrl::url($this->model_3d_path); }
    public function getGalleryUrlsAttribute() {
        return collect($this->gallery_paths ?? [])->map(function ($path) {
            return \App\Services\StorageUrl::url($path);
        })->all();
    }
    public function discounts() { return $this->belongsToMany(Discount::class, 'discount_product'); }
    public function activeDiscounts() { return $this->belongsToMany(Discount::class, 'discount_product')->active(); }
    public function getDiscountInfoAttribute() {
        try {
            $activeDiscounts = $this->relationLoaded('discounts')
                ? $this->discounts->filter(fn($d) => $d->is_currently_active)
                : $this->activeDiscounts()->get();
            if ($activeDiscounts->isEmpty()) { return null; }
            $originalPrice = (float) $this->price;
            $bestDiscount = $activeDiscounts->sortBy(fn($d) => $d->calculateDiscountedPrice($originalPrice))->first();
            if (!$bestDiscount) { return null; }
            $activeDiscount = $bestDiscount;
            $discountedPrice = $activeDiscount->calculateDiscountedPrice($originalPrice);
            $savedAmount = max(0, round($originalPrice - $discountedPrice, 2));
            $percentageOff = $originalPrice > 0
                ? round(($savedAmount / $originalPrice) * 100)
                : 0;
            return [
                'id' => $activeDiscount->id,
                'name' => $activeDiscount->name,
                'type' => $activeDiscount->type,
                'value' => (float) $activeDiscount->value,
                'is_followers_only' => (bool) $activeDiscount->is_followers_only,
                'original_price' => $originalPrice,
                'discounted_price' => $discountedPrice,
                'saved_amount' => $savedAmount,
                'percentage_off' => $percentageOff,
                'start_at' => $activeDiscount->start_at ? $activeDiscount->start_at->toIso8601String() : null,
                'end_at' => $activeDiscount->end_at ? $activeDiscount->end_at->toIso8601String() : null,
                'end_at_formatted' => $activeDiscount->end_at ? $activeDiscount->end_at->format('M d, Y') : null,
                'max_purchase_limit' => $activeDiscount->max_purchase_limit,
                'remaining_promo_stock' => $activeDiscount->remaining_promo_stock,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }
    public function calculateTotalPriceForQuantity(int $qty): float {
        $info = $this->discount_info;
        if (!$info) { return (float) $this->price * $qty; }
        $discountedPrice = (float) $info['discounted_price'];
        $maxLimit = isset($info['max_purchase_limit']) ? (int) $info['max_purchase_limit'] : null;
        if ($maxLimit !== null && $maxLimit > 0 && $qty > $maxLimit) {
            $promoQty = $maxLimit;
            $regularQty = $qty - $maxLimit;
            return ($promoQty * $discountedPrice) + ($regularQty * (float) $this->price);
        }
        return $discountedPrice * $qty;
    }
    public function getEffectivePriceAttribute(): float {
        $info = $this->discount_info;
        return $info ? (float) $info['discounted_price'] : (float) $this->price;
    }
    public function getHasDiscountAttribute(): bool { return $this->discount_info !== null; }
    public function user() { return $this->belongsTo(User::class)->withTrashed(); }
    public function resubmissions() { return $this->hasMany(ProductResubmission::class); }
    public function latestResubmission() { return $this->hasOne(ProductResubmission::class)->latestOfMany(); }
    public function reviews() { return $this->hasMany(Review::class)->latest(); }
    public function publicReviews() { return $this->hasMany(Review::class)->visibleToMarketplace()->latest(); }
    public function supply() { return $this->hasOne(Supply::class); }
    public function sponsorshipRequests() { return $this->hasMany(SponsorshipRequest::class); }
    public function recipes() { return $this->hasMany(ProductRecipe::class); }
    public function orderItems() { return $this->hasMany(OrderItem::class); }
    protected static function boot() {
        parent::boot();
        static::creating(function ($product) {
            $product->slug = \Illuminate\Support\Str::slug($product->name . '-' . \Illuminate\Support\Str::random(6));
            if (!static::$bypassReview) {
                $user = \Illuminate\Support\Facades\Auth::guard()->user();
                if ($user && ($user->role === 'artisan' || $user->role === 'staff')) {
                    if ($product->status === 'Active') {
                        $product->status = 'pending_review';
                        $product->rejection_reason = null;
                    }
                }
            }
        });
        static::updating(function ($product) {
            if ($product->isDirty('name')) { $product->slug = \Illuminate\Support\Str::slug($product->name . '-' . \Illuminate\Support\Str::random(6)); }
            if (!static::$bypassReview) {
                $user = \Illuminate\Support\Facades\Auth::guard()->user();
                if ($user && ($user->role === 'artisan' || $user->role === 'staff')) {
                    if ($product->status !== 'Draft' && $product->status !== 'Archived' && $product->status !== 'rejected' && $product->status !== 'flagged') {
                        $product->status = 'pending_review';
                        $product->rejection_reason = null;
                    }
                }
            }
        });
        static::saved(function ($product) {
            \Illuminate\Support\Facades\Cache::forget('shop_catalog_default_page_1');
            \Illuminate\Support\Facades\Cache::forget('shop_catalog_default_page_1_12');
            \Illuminate\Support\Facades\Cache::forget('shop_catalog_default_page_1_24');
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_products");
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_best_sellers");
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_stats");
            \Illuminate\Support\Facades\Cache::forget('catalog_materials');
            \Illuminate\Support\Facades\Cache::forget('catalog_locations');
            \Illuminate\Support\Facades\Cache::forget('catalog_categories');
            \Illuminate\Support\Facades\Cache::forget('catalog_category_counts');
            \Illuminate\Support\Facades\Cache::forget('catalog_material_counts');
            \Illuminate\Support\Facades\Cache::forget('catalog_location_counts');
            \Illuminate\Support\Facades\Cache::forget('home_sponsored_products');
            \Illuminate\Support\Facades\Cache::forget('home_featured_products_pool');
            \Illuminate\Support\Facades\Cache::forget('home_top_sellers');
            \Illuminate\Support\Facades\Cache::forget('home_categories');
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_analytics_daily_rollup_" . \Carbon\Carbon::now(config('app.timezone'))->toDateString());
            if ($product->status === 'pending_review' && ($product->wasRecentlyCreated || $product->wasChanged('status'))) {
                $admins = \App\Models\User::where('role', 'super_admin')->get();
                \Illuminate\Support\Facades\Notification::send($admins, new \App\Notifications\ProductPendingReviewNotification($product));
            }
        });
        static::deleted(function ($product) {
            \Illuminate\Support\Facades\Cache::forget('shop_catalog_default_page_1');
            \Illuminate\Support\Facades\Cache::forget('shop_catalog_default_page_1_12');
            \Illuminate\Support\Facades\Cache::forget('shop_catalog_default_page_1_24');
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_products");
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_best_sellers");
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_stats");
            \Illuminate\Support\Facades\Cache::forget('catalog_materials');
            \Illuminate\Support\Facades\Cache::forget('catalog_locations');
            \Illuminate\Support\Facades\Cache::forget('catalog_categories');
            \Illuminate\Support\Facades\Cache::forget('catalog_category_counts');
            \Illuminate\Support\Facades\Cache::forget('catalog_material_counts');
            \Illuminate\Support\Facades\Cache::forget('catalog_location_counts');
            \Illuminate\Support\Facades\Cache::forget('home_sponsored_products');
            \Illuminate\Support\Facades\Cache::forget('home_featured_products_pool');
            \Illuminate\Support\Facades\Cache::forget('home_top_sellers');
            \Illuminate\Support\Facades\Cache::forget('home_categories');
            \Illuminate\Support\Facades\Cache::forget("seller_{$product->user_id}_analytics_daily_rollup_" . \Carbon\Carbon::now(config('app.timezone'))->toDateString());
        });
    }
    public function getRouteKeyName() { return 'slug'; }
    public function getRouteKey() { return \App\Support\RouteObfuscator::encode($this->id); }
    public function resolveRouteBinding($value, $field = null) {
        $decodedId = \App\Support\RouteObfuscator::decode($value);
        if ($decodedId) { return $this->where('id', $decodedId)->firstOrFail(); }
        $targetField = $field ?? 'slug';
        return $this->where(function ($q) use ($targetField, $value) {
            $q->where($targetField, $value);
            if (is_numeric($value)) { $q->orWhere('id', (int) $value); }
        })->firstOrFail();
    }
    public function getSlugAttribute(?string $value = null) { return $this->id ? \App\Support\RouteObfuscator::encode($this->id) : $value; }
    public function scopeApproved(\Illuminate\Database\Eloquent\Builder $query) {
        return $query->where('status', 'Active')
            ->whereHas('user', function ($q) {
                $q->whereNull('banned_at')
                    ->where(function ($sub) {
                        $sub->whereNull('suspended_until')->orWhere('suspended_until', '<=', now());
                    })
                    ->where(function ($sub) {
                        $sub->where('last_seen_at', '>=', now()->subDays(60))->orWhereNull('last_seen_at');
                    });
            });
    }
    public function evaluateActivationReadiness(): array {
        $missing = [];
        if (!$this->cover_photo_path) { $missing[] = 'a cover image'; }
        $galleryCount = count($this->gallery_paths ?? []);
        if ($galleryCount < 3 || $galleryCount > 5) { $missing[] = '3 to 5 gallery images'; }
        if (!$this->model_3d_path) { $missing[] = 'a 3D model'; }
        return ['canBeActive' => empty($missing), 'missing' => $missing];
    }
    public function getRelatedProducts(): \Illuminate\Support\Collection {
        $preferredMatches = self::query()->retailOnly()->where('status', 'Active')->where('id', '!=', $this->id)->where('category', $this->category)->select([
                'id', 'user_id', 'name', 'slug', 'price', 'category', 'clay_type',
                'glaze_type', 'firing_method', 'cover_photo_path', 'rating',
                'reviews_count', 'sold', 'is_sponsored', 'sponsored_until',
                'status', 'is_b2b_supply', 'created_at',
            ])->with(['user:id,name,shop_name,city', 'discounts'])->orderByRaw("
                CASE
                    WHEN user_id = ? THEN 1
                    WHEN clay_type IS NOT NULL AND clay_type = ? THEN 2
                    WHEN glaze_type IS NOT NULL AND glaze_type = ? THEN 3
                    WHEN firing_method IS NOT NULL AND firing_method = ? THEN 4
                    ELSE 5
                END
            ", [$this->user_id, $this->clay_type, $this->glaze_type, $this->firing_method])->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('reviews_count')->latest()->take(4)->get();
        $fallbackProducts = collect();
        if ($preferredMatches->count() < 4) {
            $fallbackProducts = self::query()->retailOnly()->where('status', 'Active')->where('id', '!=', $this->id)->whereNotIn('id', $preferredMatches->pluck('id'))->select([
                    'id', 'user_id', 'name', 'slug', 'price', 'category', 'clay_type',
                    'cover_photo_path', 'rating', 'reviews_count', 'sold',
                    'is_sponsored', 'sponsored_until', 'status', 'is_b2b_supply', 'created_at',
                ])->with(['user:id,name,shop_name,city', 'discounts'])->orderByRaw("
                    CASE
                        WHEN category = ? THEN 1
                        WHEN user_id = ? THEN 2
                        ELSE 3
                    END
                ", [$this->category, $this->user_id])->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('reviews_count')->latest()->take(4 - $preferredMatches->count())->get();
        }
        return $preferredMatches
            ->concat($fallbackProducts)
            ->take(4)
            ->map(function (Product $relatedProduct) {
                return [
                    'id' => $relatedProduct->id,
                    'name' => $relatedProduct->name,
                    'slug' => $relatedProduct->slug,
                    'price' => $relatedProduct->effective_price,
                    'original_price' => $relatedProduct->price,
                    'image' => $relatedProduct->img,
                    'rating' => (float) ($relatedProduct->rating ?? 0),
                    'reviews_count' => $relatedProduct->reviews_count ?? 0,
                    'sold' => $relatedProduct->sold,
                    'location' => $relatedProduct->user?->city ?? 'Philippines',
                    'seller' => $relatedProduct->user?->shop_name ?? $relatedProduct->user?->name ?? 'LikhangKamay Artisan',
                    'has_discount' => $relatedProduct->has_discount,
                    'discount_info' => $relatedProduct->discount_info,
                    'is_sponsored' => $relatedProduct->is_sponsored && $relatedProduct->sponsored_until && \Carbon\Carbon::parse($relatedProduct->sponsored_until)->isFuture(),
                ];
            })->values();
    }
    public function scopeRetailOnly(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder {
        return $query->where(function ($q) {
            $driver = $q->getConnection()->getDriverName();
            if ($driver === 'pgsql') {
                $q->whereRaw('("products"."is_b2b_supply" IS NOT TRUE)');
            } else { $q->where('products.is_b2b_supply', false)->orWhereNull('products.is_b2b_supply'); }
        })->whereDoesntHave('user', function ($q) {
            $q->where('role', 'supplier');
        });
    }
    public function scopeB2BSupplies($query) { return $query->where('products.is_b2b_supply', DB::raw('true'))->where('products.status', 'Active')->where('products.stock', '>', 0); }
    public function scopeWhereGalleryCount(\Illuminate\Database\Eloquent\Builder $query, string $operator, int $count, string $boolean = 'and'): \Illuminate\Database\Eloquent\Builder {
        $driver = $query->getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            return $query->whereRaw(
                "(CASE
                    WHEN products.gallery_paths IS NOT NULL
                         AND jsonb_typeof((products.gallery_paths)::jsonb) = 'array'
                    THEN jsonb_array_length((products.gallery_paths)::jsonb)
                    ELSE 0
                 END) {$operator} ?",
                [$count],
                $boolean
            );
        }
        if ($driver === 'sqlite') {
            return $query->whereRaw(
                "(CASE
                    WHEN products.gallery_paths IS NOT NULL
                         AND json_valid(products.gallery_paths)
                         AND json_type(products.gallery_paths) = 'array'
                    THEN json_array_length(products.gallery_paths)
                    ELSE 0
                 END) {$operator} ?",
                [$count],
                $boolean
            );
        }
        return $query->whereRaw(
            "(CASE
                WHEN products.gallery_paths IS NOT NULL
                     AND JSON_VALID(products.gallery_paths)
                     AND JSON_TYPE(products.gallery_paths) = 'ARRAY'
                THEN JSON_LENGTH(products.gallery_paths)
                ELSE 0
             END) {$operator} ?",
            [$count],
            $boolean
        );
    }
    public function scopeOrWhereGalleryCount(\Illuminate\Database\Eloquent\Builder $query, string $operator, int $count): \Illuminate\Database\Eloquent\Builder {
        return $this->scopeWhereGalleryCount($query, $operator, $count, 'or');
    }
    public function getEffectiveB2BPrice(int $qty): float {
        if ($this->wholesale_price !== null && $this->wholesale_min_qty !== null && $qty >= (int) $this->wholesale_min_qty) { return (float) $this->wholesale_price; }
        return (float) $this->effective_price;
    }
}
