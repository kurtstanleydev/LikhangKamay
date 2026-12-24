<?php
declare(strict_types=1);
namespace App\Actions\Seller\SupplyHub;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\VehicleTypeResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
class FetchB2BCatalog {
    public const SUPPLY_CATEGORIES = ['All', 'Raw Clay & Slips', 'Glazes & Oxides', 'Kiln-Dried Wood', 'Unfinished Blanks', 'Packaging & Crates', 'Tools & Workshop', 'Other'];
    public function __construct(private readonly VehicleTypeResolver $vehicleTypeResolver) {}
    public function execute(Request $request, User $actor): array {
        $query = Product::b2bSupplies()->select([
                'products.id',
                'products.user_id',
                'products.sku',
                'products.name',
                'products.slug',
                'products.description',
                'products.category',
                'products.price',
                'products.stock',
                'products.weight',
                'products.is_b2b_supply',
                'products.moq',
                'products.wholesale_price',
                'products.wholesale_min_qty',
                'products.supply_unit',
                'products.cover_photo_path',
                'products.gallery_paths',
                'products.clay_type',
                'products.glaze_type',
                'products.firing_method',
                'products.food_safe',
                'products.lead_time',
                'products.created_at',
            ])->with(['user:id,name,shop_name,city,avatar,role,artisan_status', 'discounts'])->where('user_id', '!=', $actor->id);
        if ($request->filled('search')) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('description', $like, "%{$search}%")
                  ->orWhere('clay_type', $like, "%{$search}%")
                  ->orWhereHas('user', function ($uq) use ($search, $like) {
                      $uq->where('shop_name', $like, "%{$search}%")
                        ->orWhere('name', $like, "%{$search}%")
                        ->orWhere('city', $like, "%{$search}%");
                  });
            });
        }
        if ($request->filled('category') && $request->category !== 'All') { $query->where('category', $request->category); }
        if ($request->filled('price_min') && is_numeric($request->price_min)) { $query->where('price', '>=', (float) $request->price_min); }
        if ($request->filled('price_max') && is_numeric($request->price_max)) { $query->where('price', '<=', (float) $request->price_max); }
        if ($request->filled('locations')) {
            $locations = array_filter(explode(',', (string) $request->locations));
            if (!empty($locations)) {
                $query->whereHas('user', function ($uq) use ($locations) {
                    $uq->whereIn('city', $locations);
                });
            }
        }
        if ($request->boolean('has_wholesale')) { $query->whereNotNull('wholesale_price'); }
        if ($request->filled('seller_type') && $request->seller_type !== 'all') {
            if ($request->seller_type === 'supplier') {
                $query->whereHas('user', fn($uq) => $uq->where('role', 'supplier'));
            } elseif ($request->seller_type === 'artisan') {
                $query->whereHas('user', fn($uq) => $uq->where('role', 'artisan'));
            }
        }
        if ($request->filled('moq_tier') && $request->moq_tier !== 'all') {
            switch ($request->moq_tier) {
                case 'low':
                    $query->where('moq', '<=', 5);
                    break;
                case 'mid':
                    $query->whereBetween('moq', [6, 15]);
                    break;
                case 'high':
                    $query->where('moq', '>=', 16);
                    break;
            }
        }
        $sort = $request->input('sort', 'newest');
        switch ($sort) {
            case 'price_low':
                $query->orderBy('price', 'asc');
                break;
            case 'price_high':
                $query->orderBy('price', 'desc');
                break;
            case 'moq_low':
                $query->orderBy('moq', 'asc');
                break;
            case 'weight_low':
                $query->orderBy('weight', 'asc');
                break;
            default:
                $query->latest();
                break;
        }
        $supplies = $query->paginate(12)->withQueryString();
        $supplies->getCollection()->transform(function (Product $product) {
            $moq = max(1, (int) ($product->moq ?: 1));
            $unitWeight = (float) ($product->weight ?: 1.0);
            $moqTotalWeight = round($moq * $unitWeight * 1.10, 1);
            $vehicleInfo = $this->vehicleTypeResolver->mapWeightToVehicle($moqTotalWeight);
            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'category' => $product->category,
                'price' => (float) $product->price,
                'effective_price' => (float) $product->effective_price,
                'wholesale_price' => $product->wholesale_price !== null ? (float) $product->wholesale_price : null,
                'wholesale_min_qty' => $product->wholesale_min_qty ? (int) $product->wholesale_min_qty : null,
                'moq' => $moq,
                'supply_unit' => $product->supply_unit ?: 'pcs',
                'weight' => $unitWeight,
                'clay_type' => $product->clay_type,
                'glaze_type' => $product->glaze_type,
                'firing_method' => $product->firing_method,
                'food_safe' => (bool) $product->food_safe,
                'lead_time' => $product->lead_time !== null ? (int) $product->lead_time : 1,
                'stock' => (int) $product->stock,
                'img' => $product->img,
                'seller' => [
                    'id' => $product->user?->id ?? 0,
                    'name' => $product->user?->name ?? 'Artisan Studio',
                    'shop_name' => $product->user?->shop_name ?: ($product->user?->name ?? 'Artisan Studio'),
                    'city' => $product->user?->city ?? 'Cavite',
                    'role' => $product->user?->role ?? 'artisan',
                    'is_supplier' => ($product->user?->role === 'supplier'),
                    'is_verified' => $product->user ? ($product->user->isSupplier() || $product->user->isArtisan()) : true,
                    'avatar' => $product->user?->avatar_url ?? null,
                ],
                'vehicle_preview' => $vehicleInfo,
            ];
        });
        [$categoryCounts, $availableLocations, $locationCounts] = Cache::remember('b2b_supply_facets_v2', 60, function () {
            $rawCategoryCounts = rescue(fn() => Product::b2bSupplies()->selectRaw('products.category, count(*) as count')->groupBy('products.category')->pluck('count', 'category')->toArray(), []);
            $catCounts = [];
            foreach (self::SUPPLY_CATEGORIES as $cat) {
                if ($cat === 'All') continue;
                $catCounts[$cat] = (int) ($rawCategoryCounts[$cat] ?? 0);
            }
            $cities = rescue(fn() => Product::b2bSupplies()
                ->join('users', 'products.user_id', '=', 'users.id')
                ->whereNotNull('users.city')->selectRaw('users.city as city_name, count(*) as count')->groupBy('users.city')->pluck('count', 'city_name')->toArray(), []);
            return [$catCounts, array_keys($cities), $cities];
        });
        $myPublishedCount = rescue(fn() => Product::where('user_id', $actor->id)->where('is_b2b_supply', DB::raw('true'))->count(), 0);
        $activeOrdersCount = rescue(fn() => Order::where('user_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count(), 0);
        $wholesaleSalesCount = rescue(fn() => Order::where('artisan_id', $actor->id)
            ->whereHas('items', fn($q) => $q->where('is_b2b_supply', DB::raw('true')))->whereIn('status', ['Pending', 'Accepted', 'Processing', 'Shipped', 'Ready for Pickup', 'Delivered'])->count(), 0);
        return [
            'supplies' => $supplies,
            'categories' => self::SUPPLY_CATEGORIES,
            'categoryCounts' => $categoryCounts,
            'availableLocations' => $availableLocations,
            'locationCounts' => $locationCounts,
            'myPublishedCount' => $myPublishedCount,
            'activeOrdersCount' => $activeOrdersCount,
            'openOrdersCount' => $activeOrdersCount,
            'wholesaleSalesCount' => $wholesaleSalesCount,
            'cart' => (array) Session::get('cart', []),
            'filters' => [
                'search' => $request->input('search', ''),
                'category' => $request->input('category', 'All'),
                'price_min' => $request->input('price_min', ''),
                'price_max' => $request->input('price_max', ''),
                'locations' => $request->input('locations', ''),
                'has_wholesale' => $request->boolean('has_wholesale'),
                'seller_type' => $request->input('seller_type', 'all'),
                'moq_tier' => $request->input('moq_tier', 'all'),
                'sort' => $sort,
            ],
        ];
    }
}
