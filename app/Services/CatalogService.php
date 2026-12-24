<?php
namespace App\Services;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
class CatalogService {
    public const CATALOG_CARD_COLUMNS = [
        'products.id', 'products.sku', 'products.user_id', 'products.name', 'products.slug', 'products.price', 'products.stock',
        'products.category', 'products.clay_type', 'products.rating', 'products.reviews_count', 'products.sold',
        'products.cover_photo_path', 'products.is_sponsored', 'products.sponsored_until', 'products.status', 'products.is_b2b_supply',
        'products.deleted_at', 'products.created_at',
    ];
    public function getSponsoredProducts(): array {
        return Cache::remember('home_sponsored_products', 1800, function () {
            return Product::with(['user:id,name,shop_name,shop_slug,city', 'discounts'])
                ->select(self::CATALOG_CARD_COLUMNS)
                ->approved()
                ->retailOnly()
                ->whereHas('user', function ($q) {
                    $q->where('role', 'artisan')
                      ->where('artisan_status', 'approved')
                      ->activeSubscription()
                      ->whereHas('complianceAgreements', function ($cq) {
                          $cq->where('document_type', 'seller_terms');
                      });
                })
                ->where('is_sponsored', \App\Casts\PostgresCompatibleBoolean::dbVal(true))
                ->where('sponsored_until', '>', now())->inRandomOrder()->take(8)->get()->map(fn(Product $product) => $this->formatProductForHome($product, false, true))->all();
        });
    }
    public function getFeaturedProducts(array $sponsoredProductIds = []): array {
        $pool = Cache::remember('home_featured_products_pool', 1800, function () {
            return Product::with(['user:id,name,shop_name,shop_slug,city', 'discounts'])
                ->select(self::CATALOG_CARD_COLUMNS)
                ->approved()
                ->retailOnly()
                ->whereHas('user', function ($q) {
                    $q->where('role', 'artisan')
                      ->where('artisan_status', 'approved')
                      ->activeSubscription()
                      ->whereHas('complianceAgreements', function ($cq) {
                          $cq->where('document_type', 'seller_terms');
                      });
                })->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('created_at')->take(30)->get()->all();
        });
        $sponsoredSet = array_flip($sponsoredProductIds);
        $featured = [];
        foreach ($pool as $product) {
            $isSponsored = $product->is_sponsored && $product->sponsored_until && \Carbon\Carbon::parse($product->sponsored_until)->isFuture();
            if (!isset($sponsoredSet[$product->id]) && !$isSponsored) { $featured[] = $this->formatProductForHome($product); }
            if (count($featured) >= 12) { break; }
        }
        if (empty($featured) && !empty($sponsoredProductIds)) {
            foreach ($pool as $product) {
                if (count($featured) >= 12) { break; }
                $formatted = $this->formatProductForHome($product);
                if (!in_array($formatted['id'], array_column($featured, 'id'))) { $featured[] = $formatted; }
            }
        }
        return $featured;
    }
    public function getTopSellers(): array {
        return Cache::remember('home_top_sellers', 1800, function () {
            $topStores = Product::approved()
                ->retailOnly()
                ->whereHas('user', function ($q) {
                    $q->where('role', 'artisan')
                      ->where('artisan_status', 'approved')
                      ->activeSubscription()
                      ->whereHas('complianceAgreements', function ($cq) {
                          $cq->where('document_type', 'seller_terms');
                      });
                })->selectRaw('user_id, SUM(sold) as total_sold')->groupBy('user_id')->orderByDesc('total_sold')->orderBy('user_id')->take(3)->get();
            if ($topStores->isEmpty()) { return []; }
            $storeIds = $topStores->pluck('user_id')->all();
            $sellers = User::whereIn('id', $storeIds)->select(['id', 'name', 'shop_name', 'shop_slug', 'avatar', 'premium_tier'])->get()->keyBy('id');
            // Load top products per seller cleanly without query-wide limit bugs
            $productsBySeller = Product::approved()
                ->retailOnly()
                ->whereIn('user_id', $storeIds)
                ->select(self::CATALOG_CARD_COLUMNS)->with(['user:id,name,shop_name,shop_slug,city', 'discounts'])->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('created_at')->get()->groupBy('user_id');
            $topSellers = [];
            foreach ($topStores as $rank => $store) {
                $userId = (int) $store->user_id;
                $seller = $sellers->get($userId);
                if (!$seller) continue;
                $products = ($productsBySeller->get($userId) ?? collect())->take(3)->map(fn(Product $product) => $this->formatProductForHome($product, true))->values();
                $topSellers[] = [
                    'rank' => $rank + 1,
                    'store_name' => $seller->shop_name ?? $seller->name,
                    'store_slug' => $seller->shop_slug,
                    'store_avatar' => $seller->avatar_url,
                    'premium_tier' => $seller->premium_tier,
                    'total_sold' => (int) $store->total_sold,
                    'products' => $products->all(),
                ];
            }
            return $topSellers;
        });
    }
    public function getCategories(): array {
        return Cache::remember('home_categories', 86400, function () {
            return Category::orderBy('name')->get(['id', 'name', 'slug', 'icon'])->toArray();
        });
    }
    public function getHomePageData(): array {
        $cached = Cache::many(['home_sponsored_products', 'home_featured_products_pool', 'home_top_sellers', 'home_categories']);
        $sponsoredProducts = is_array($cached['home_sponsored_products'] ?? null)
            ? $cached['home_sponsored_products']
            : $this->getSponsoredProducts();
        $sponsoredIds = array_column($sponsoredProducts, 'id');
        if (is_array($cached['home_featured_products_pool'] ?? null)) {
            $pool = $cached['home_featured_products_pool'];
            $sponsoredSet = array_flip($sponsoredIds);
            $featuredProducts = [];
            foreach ($pool as $product) {
                $isSponsored = $product->is_sponsored && $product->sponsored_until && \Carbon\Carbon::parse($product->sponsored_until)->isFuture();
                if (!isset($sponsoredSet[$product->id]) && !$isSponsored) { $featuredProducts[] = $this->formatProductForHome($product); }
                if (count($featuredProducts) >= 12) { break; }
            }
            if (empty($featuredProducts) && !empty($sponsoredIds)) {
                foreach ($pool as $product) {
                    if (count($featuredProducts) >= 12) { break; }
                    $formatted = $this->formatProductForHome($product);
                    if (!in_array($formatted['id'], array_column($featuredProducts, 'id'))) { $featuredProducts[] = $formatted; }
                }
            }
        } else { $featuredProducts = $this->getFeaturedProducts($sponsoredIds); }
        $topSellers = is_array($cached['home_top_sellers'] ?? null)
            ? $cached['home_top_sellers']
            : $this->getTopSellers();
        $categories = is_array($cached['home_categories'] ?? null)
            ? $cached['home_categories']
            : $this->getCategories();
        return ['sponsoredProducts' => $sponsoredProducts, 'featuredProducts' => $featuredProducts, 'topSellers' => $topSellers, 'categories' => $categories];
    }
    public function getFollowedShopsProducts(?User $user, int $limit = 8): array {
        if (!$user) { return []; }
        $followedShopIds = $user->followingShops()->pluck('users.id')->all();
        if (empty($followedShopIds)) { return []; }
        return Product::with(['user:id,name,shop_name,shop_slug,city', 'discounts'])
            ->select(self::CATALOG_CARD_COLUMNS)
            ->approved()
            ->retailOnly()
            ->whereIn('user_id', $followedShopIds)
            ->whereHas('user', function ($q) {
                $q->where('role', 'artisan')
                  ->where('artisan_status', 'approved')
                  ->activeSubscription()
                  ->whereHas('complianceAgreements', function ($cq) {
                      $cq->where('document_type', 'seller_terms');
                  });
            })->latest()->take($limit)->get()->map(fn(Product $product) => $this->formatProductForHome($product))->all();
    }
    public function buildCatalogQuery(array $filters, ?User $user = null) {
        $query = Product::approved()
            ->retailOnly()
            ->whereHas('user', function ($q) {
                $q->where('role', 'artisan')
                  ->where('artisan_status', 'approved')
                  ->activeSubscription()
                  ->whereHas('complianceAgreements', function ($cq) {
                      $cq->where('document_type', 'seller_terms');
                  });
            })->select(self::CATALOG_CARD_COLUMNS)->with(['user:id,name,shop_name,shop_slug,city', 'discounts']);
        if (!empty($filters['followed_only'])) {
            $followedShopIds = [];
            if ($user) { $followedShopIds = $user->followingShops()->pluck('users.id')->all(); }
            if (!empty($filters['followed_shop_ids'])) {
                $passedIds = is_array($filters['followed_shop_ids'])
                    ? $filters['followed_shop_ids']
                    : explode(',', (string) $filters['followed_shop_ids']);
                $passedIds = array_filter(array_map('intval', $passedIds));
                $followedShopIds = array_unique(array_merge($followedShopIds, $passedIds));
            }
            $query->whereIn('user_id', !empty($followedShopIds) ? $followedShopIds : [0]);
        }
        if (!empty($filters['category']) && $filters['category'] !== 'All') { $query->where('category', $filters['category']); }
        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($sub) use ($search) {
                $sub->search($search, ['name', 'description', 'category'])
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('role', 'artisan')->search($search, ['shop_name', 'name']);
                    });
            });
        }
        if (isset($filters['price_min']) && $filters['price_min'] !== '') { $query->where('price', '>=', $filters['price_min']); }
        if (isset($filters['price_max']) && $filters['price_max'] !== '') { $query->where('price', '<=', $filters['price_max']); }
        if (!empty($filters['locations'])) {
            $locations = is_array($filters['locations']) ? $filters['locations'] : explode(',', $filters['locations']);
            $query->whereHas('user', fn ($q) => $q->whereIn('city', $locations));
        }
        if (!empty($filters['materials'])) {
            $materials = is_array($filters['materials']) ? $filters['materials'] : explode(',', $filters['materials']);
            $query->whereIn('clay_type', $materials);
        }
        if (isset($filters['min_rating']) && $filters['min_rating'] !== '') { $query->where('rating', '>=', (float) $filters['min_rating']); }
        $this->applyCatalogSorting($query, $filters['sort'] ?? null, $filters['search'] ?? null);
        return $query;
    }
    private function applyCatalogSorting(\Illuminate\Database\Eloquent\Builder $query, ?string $sort, ?string $search = null) {
        $query->orderByRaw('CASE WHEN products.stock > 0 THEN 0 ELSE 1 END ASC');
        if (!empty($search) && (empty($sort) || in_array($sort, ['popular', 'relevance', 'top_sales']))) {
            $searchLower = '%' . mb_strtolower(trim($search)) . '%';
            $query->orderByRaw(
                'CASE WHEN (EXISTS (SELECT 1 FROM users WHERE users.id = products.user_id AND (LOWER(users.shop_name) LIKE ? OR LOWER(users.name) LIKE ?)) OR LOWER(products.name) LIKE ?) THEN 0 ELSE 1 END ASC',
                [$searchLower, $searchLower, $searchLower]
            );
        }
        switch ($sort) {
            case 'price_low':
                $query->orderBy('price', 'asc')->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('created_at');
                break;
            case 'price_high':
                $query->orderBy('price', 'desc')->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('created_at');
                break;
            case 'newest':
            case 'latest':
                $query->orderByDesc('created_at')->orderByDesc('sold')->orderByDesc('rating');
                break;
            case 'rating':
                $query->orderByDesc('rating')->orderByDesc('sold')->orderByDesc('created_at');
                break;
            case 'popular':
            case 'top_sales':
            default:
                $query->orderByDesc('sold')->orderByDesc('rating')->orderByDesc('created_at');
                break;
        }
    }
    public function formatProductForHome(Product $product, bool $shortMode = false, bool $isSponsored = false): array {
        $discountInfo = $product->discount_info;
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'price' => $product->effective_price,
            'original_price' => $product->price,
            'discount_info' => $discountInfo,
            'has_discount' => $product->has_discount,
            'sold' => $product->sold ?? 0,
            'rating' => (float) ($product->rating ?? 0),
            'img' => $product->img,
            'slug' => $product->slug,
            'seller_slug' => $product->user?->shop_slug ?? null,
            'seller_name' => $product->user?->shop_name ?? $product->user?->name ?? 'LikhangKamay Artisan',
        ];
        if (!$shortMode) {
            $data['location'] = $product->user?->city ?? 'Philippines';
            $data['category'] = $product->category;
        }
        if ($isSponsored) { $data['is_sponsored'] = true; }
        return $data;
    }
    public function getCatalogMetadata(): array {
        $cached = Cache::many(['catalog_locations', 'catalog_materials', 'catalog_categories', 'catalog_category_counts', 'catalog_material_counts', 'catalog_location_counts']);
        $locations = is_array($cached['catalog_locations'] ?? null)
            ? $cached['catalog_locations']
            : Cache::remember('catalog_locations', 3600, function () {
                return User::whereHas('products', fn ($q) => $q->approved()->retailOnly())->whereNotNull('city')->distinct()->pluck('city')->filter()->values()->toArray();
            });
        $materials = is_array($cached['catalog_materials'] ?? null)
            ? $cached['catalog_materials']
            : Cache::remember('catalog_materials', 3600, function () {
                return Product::approved()->retailOnly()->whereNotNull('clay_type')->distinct()->pluck('clay_type')->filter()->values()->toArray();
            });
        $categories = is_array($cached['catalog_categories'] ?? null)
            ? $cached['catalog_categories']
            : Cache::remember('catalog_categories', 86400, function () {
                return ['All', ...Category::orderBy('name')->pluck('name')->toArray()];
            });
        $categoryCounts = is_array($cached['catalog_category_counts'] ?? null)
            ? $cached['catalog_category_counts']
            : Cache::remember('catalog_category_counts', 3600, function () {
                $counts = Product::approved()
                    ->retailOnly()
                    ->whereHas('user', function ($q) {
                        $q->where('role', 'artisan')
                          ->where('artisan_status', 'approved')
                          ->activeSubscription()
                          ->whereHas('complianceAgreements', function ($cq) {
                              $cq->where('document_type', 'seller_terms');
                          });
                    })->selectRaw('category, COUNT(*) as aggregate')->groupBy('category')->pluck('aggregate', 'category')->toArray();
                $total = array_sum($counts);
                return array_merge(['All' => $total], $counts);
            });
        $materialCounts = is_array($cached['catalog_material_counts'] ?? null)
            ? $cached['catalog_material_counts']
            : Cache::remember('catalog_material_counts', 3600, function () {
                return Product::approved()
                    ->retailOnly()
                    ->whereHas('user', function ($q) {
                        $q->where('role', 'artisan')
                          ->where('artisan_status', 'approved')
                          ->activeSubscription()
                          ->whereHas('complianceAgreements', function ($cq) {
                              $cq->where('document_type', 'seller_terms');
                          });
                    })->whereNotNull('clay_type')->where('clay_type', '!=', '')->selectRaw('clay_type, COUNT(*) as aggregate')->groupBy('clay_type')->pluck('aggregate', 'clay_type')->toArray();
            });
        $locationCounts = is_array($cached['catalog_location_counts'] ?? null)
            ? $cached['catalog_location_counts']
            : Cache::remember('catalog_location_counts', 3600, function () {
                return Product::approved()
                    ->retailOnly()
                    ->whereHas('user', function ($q) {
                        $q->where('role', 'artisan')
                          ->where('artisan_status', 'approved')
                          ->activeSubscription()
                          ->whereHas('complianceAgreements', function ($cq) {
                              $cq->where('document_type', 'seller_terms');
                          });
                    })
                    ->join('users', 'products.user_id', '=', 'users.id')
                    ->whereNotNull('users.city')->where('users.city', '!=', '')->selectRaw('users.city, COUNT(*) as aggregate')->groupBy('users.city')->pluck('aggregate', 'users.city')->toArray();
            });
        return ['locations' => $locations, 'materials' => $materials, 'categories' => $categories, 'categoryCounts' => $categoryCounts, 'materialCounts' => $materialCounts, 'locationCounts' => $locationCounts];
    }
    public function serializeCatalogProduct(Product $product): array {
        $discountInfo = $product->discount_info;
        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'slug' => $product->slug,
            'name' => $product->name,
            'price' => number_format($product->effective_price, 2),
            'raw_price' => $product->effective_price,
            'original_price' => $product->price,
            'discount_info' => $discountInfo,
            'has_discount' => $product->has_discount,
            'category' => $product->category,
            'rating' => (float) ($product->rating ?? 0),
            'reviews_count' => $product->reviews_count ?? 0,
            'sold' => $product->sold ?? 0,
            'image' => $product->img,
            'seller' => $product->user?->shop_name ?? $product->user?->name ?? 'LikhangKamay Artisan',
            'seller_slug' => $product->user?->shop_slug,
            'location' => $product->user?->city ?? 'Philippines',
            'clay_type' => $product->clay_type,
            'is_new' => $product->created_at ? $product->created_at->diffInDays(now()) < 7 : false,
            'is_sponsored' => $product->is_sponsored && $product->sponsored_until && \Carbon\Carbon::parse($product->sponsored_until)->isFuture(),
        ];
    }
    public function paginateCatalog(Request $request, ?User $user, int $perPage): \Illuminate\Pagination\LengthAwarePaginator {
        $isDefaultRequest = !$request->filled('search') &&
                            (!$request->filled('category') || $request->category === 'All') &&
                            !$request->filled('price_min') &&
                            !$request->filled('price_max') &&
                            !$request->filled('locations') &&
                            !$request->filled('materials') &&
                            !$request->filled('min_rating') &&
                            !$request->boolean('followed_only') &&
                            (!$request->filled('sort') || $request->sort === 'popular') &&
                            ((int) $request->get('page', 1) === 1);
        if ($isDefaultRequest) {
            $cacheKey = $perPage === 24 ? 'shop_catalog_default_page_1' : "shop_catalog_default_page_1_{$perPage}";
            $cacheData = Cache::remember($cacheKey, 600, function () use ($request, $perPage) {
                $query = $this->buildCatalogQuery($request->all());
                $paginator = $query->paginate($perPage)->withQueryString();
                $paginator->through(fn ($product) => $this->serializeCatalogProduct($product));
                return ['items' => $paginator->items(), 'total' => $paginator->total(), 'per_page' => $paginator->perPage(), 'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage()];
            });
            return new \Illuminate\Pagination\LengthAwarePaginator(
                $cacheData['items'],
                $cacheData['total'],
                $cacheData['per_page'],
                $cacheData['current_page'],
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }
        $query = $this->buildCatalogQuery($request->all(), $user);
        $paginator = $query->paginate($perPage)->withQueryString();
        $paginator->through(fn ($product) => $this->serializeCatalogProduct($product));
        return $paginator;
    }
    public function getEmptyCatalogMetadata(): array {
        return [
            'categories' => ['All'],
            'locations' => [],
            'materials' => [],
            'categoryCounts' => [],
            'materialCounts' => [],
            'locationCounts' => [],
        ];
    }
    public static function clearCatalogDefaultCache(): void {
        Cache::forget('shop_catalog_default_page_1');
        Cache::forget('shop_catalog_default_page_1_12');
        Cache::forget('shop_catalog_default_page_1_24');
    }
}
