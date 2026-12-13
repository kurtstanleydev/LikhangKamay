<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateCatalogItemRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\PlatformActivity;
use App\Models\SponsorshipRequest;
use App\Models\User;
use App\Notifications\SponsorshipStatusNotification;
use App\Support\RevisionSchemaRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CatalogController extends Controller
{
    /**
     * Display unified Product Catalog & Promotions Control Center
     */
    public function index(Request $request)
    {
        Gate::authorize('admin-action');

        if ($request->query('tab') === 'categories') {
            return redirect()->route('admin.categories.index');
        }

        $statusFilter = $request->input('product_status', 'pending_review');
        $shopFilter = $request->input('shop_id');
        $search = $request->input('search');

        $hasRevisionsTable = \App\Support\SchemaCapabilities::hasTable('revision_requests');

        $productQuery = Product::with($hasRevisionsTable
                ? ['user:id,name,shop_name,email,avatar,premium_tier', 'latestResubmission', 'activeRevision.reviewer']
                : ['user:id,name,shop_name,email,avatar,premium_tier', 'latestResubmission'])
            ->when($statusFilter && $statusFilter !== 'all', function ($q) use ($statusFilter) {
                $q->where('status', $statusFilter);
            })
            ->when($shopFilter, function ($q) use ($shopFilter) {
                $q->where('user_id', $shopFilter);
            })
            ->when($search, function ($q) use ($search) {
                $q->search($search, ['name', 'sku']);
            })
            ->latest();

        $rawCounts = Product::query()
            ->when($shopFilter, fn ($q) => $q->where('user_id', $shopFilter))
            ->when($search, fn ($q) => $q->search($search, ['name', 'sku']))
            ->selectRaw("
                COUNT(CASE WHEN status = 'pending_review' THEN 1 END) as pending_review_count,
                COUNT(CASE WHEN status = 'Active' THEN 1 END) as active_count,
                COUNT(CASE WHEN status = 'flagged' THEN 1 END) as flagged_count,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
                COUNT(*) as total_count
            ")
            ->first();

        $statusCounts = [
            'pending_review' => (int) ($rawCounts->pending_review_count ?? 0),
            'Active' => (int) ($rawCounts->active_count ?? 0),
            'flagged' => (int) ($rawCounts->flagged_count ?? 0),
            'rejected' => (int) ($rawCounts->rejected_count ?? 0),
            'all' => (int) ($rawCounts->total_count ?? 0),
        ];

        $shops = User::where('role', 'artisan')
            ->whereHas('products')
            ->select(['id', 'name', 'shop_name'])
            ->orderBy('shop_name')
            ->get();

        $requestsPaginator = SponsorshipRequest::with($hasRevisionsTable ? [
            'user:id,name,email,shop_name,created_at,role,artisan_status',
            'product:id,user_id,name,slug,description,category,status,price,stock,sold,rating,reviews_count,cover_photo_path,gallery_paths,model_3d_path,is_sponsored,sponsored_until,created_at,height,width',
            'activeRevision.reviewer',
        ] : [
            'user:id,name,email,shop_name,created_at,role,artisan_status',
            'product:id,user_id,name,slug,description,category,status,price,stock,sold,rating,reviews_count,cover_photo_path,gallery_paths,model_3d_path,is_sponsored,sponsored_until,created_at,height,width',
        ])
            ->latest()
            ->paginate(10, ['*'], 'requests_page')
            ->through(function (SponsorshipRequest $req) {
                $arr = $req->toArray();
                $arr['active_revision'] = $req->formatActiveRevisionForFrontend();
                $arr['revision_review'] = $req->formatRevisionReviewForAdmin('sponsorship');

                return $arr;
            });

        $productsPaginator = $productQuery
            ->paginate(10, ['*'], 'products_page')
            ->through(function (Product $product) {
                $arr = $product->toArray();
                $arr['active_revision'] = $product->formatActiveRevisionForFrontend();
                $arr['revision_review'] = $product->formatRevisionReviewForAdmin('product');

                return $arr;
            });

        return Inertia::render('Admin/Catalog/CatalogManager', [
            'categories' => Inertia::defer(fn() => Category::withCount('products')->orderBy('name')->get()),
            'requests' => $requestsPaginator,
            'products' => $productsPaginator,
            'statusCounts' => $statusCounts,
            'shops' => $shops,
            'filters' => [
                'product_status' => $statusFilter,
                'shop_id' => $shopFilter,
                'search' => $search
            ]
        ]);
    }

    /**
     * Display dedicated Categories & Taxonomy management dashboard
     */
    public function categories(Request $request)
    {
        Gate::authorize('admin-action');

        return Inertia::render('Admin/Catalog/CategoriesPage', [
            'categories' => Category::withCount('products')->orderBy('name')->get(),
        ]);
    }

    /**
     * Store a new category
     */
    public function storeTaxonomy(Request $request)
    {
        Gate::authorize('admin-action');

        $name = strip_tags($request->name);
        $slug = Str::slug($name);

        Category::withTrashed()
            ->where(function ($q) use ($name, $slug) {
                $q->where('name', $name)->orWhere('slug', $slug);
            })
            ->forceDelete();

        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:categories,name',
            'icon' => 'nullable|string|max:255'
        ]);

        $createdCategory = Category::create([
            'name' => $name,
            'slug' => $slug,
            'icon' => $request->input('icon')
        ]);

        \Illuminate\Support\Facades\Cache::forget('home_categories');
        \Illuminate\Support\Facades\Cache::forget('catalog_categories');

        PlatformActivity::log(
            'taxonomy_created',
            "Administrator created marketplace category '{$name}'.",
            ['category_id' => $createdCategory->id, 'name' => $name, 'slug' => $slug]
        );

        return back()->with('success', 'Category created successfully.');
    }

    /**
     * Update an existing category
     */
    public function updateTaxonomy(Request $request, Category $category)
    {
        Gate::authorize('admin-action');

        $newName = strip_tags($request->name);
        $newSlug = Str::slug($newName);

        Category::withTrashed()
            ->where('id', '!=', $category->id)
            ->where(function ($q) use ($newName, $newSlug) {
                $q->where('name', $newName)->orWhere('slug', $newSlug);
            })
            ->forceDelete();

        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:categories,name,' . $category->id,
            'icon' => 'nullable|string|max:255'
        ]);

        $oldName = $category->name;

        $category->update([
            'name' => $newName,
            'slug' => $newSlug,
            'icon' => $request->input('icon')
        ]);

        // Mass update existing products
        Product::where('category', $oldName)->update(['category' => $newName]);

        \Illuminate\Support\Facades\Cache::forget('home_categories');
        \Illuminate\Support\Facades\Cache::forget('catalog_categories');

        PlatformActivity::log(
            'taxonomy_updated',
            "Administrator updated category from '{$oldName}' to '{$newName}'.",
            ['category_id' => $category->id, 'old_name' => $oldName, 'new_name' => $newName]
        );

        return back()->with('success', 'Category updated and all associated products updated.');
    }

    /**
     * Remove a category
     */
    public function destroyTaxonomy(Category $category)
    {
        Gate::authorize('admin-action');
        if ($category->products()->count() > 0) {
            return back()->with('error', 'Cannot delete a category that contains products. Please reassign the products first.');
        }

        $deletedName = $category->name;
        $category->delete();

        \Illuminate\Support\Facades\Cache::forget('home_categories');
        \Illuminate\Support\Facades\Cache::forget('catalog_categories');

        PlatformActivity::log(
            'taxonomy_deleted',
            "Administrator deleted category '{$deletedName}'.",
            ['category_name' => $deletedName]
        );

        return back()->with('success', 'Category deleted successfully.');
    }

    /**
     * Check if category name exists (Ajax)
     */
    public function checkCategoryName(Request $request)
    {
        Gate::authorize('admin-action');
        $exists = Category::where('name', $request->name)
            ->when($request->exclude_id, fn($q) => $q->where('id', '!=', $request->exclude_id))
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    /**
     * Approve a sponsorship request
     */
    public function approveSponsorship(SponsorshipRequest $sponsorshipRequest)
    {
        Gate::authorize('admin-action');
        if ($sponsorshipRequest->status !== 'pending') {
            return back()->with('error', 'Request is not pending.');
        }

        if (!$sponsorshipRequest->product) {
            return back()->with('error', 'The requested product could not be found.');
        }

        DB::transaction(function () use ($sponsorshipRequest) {
            $approvedAt = now();

            $sponsorshipRequest->update([
                'status' => 'approved',
                'approved_at' => $approvedAt,
                'rejection_reason' => null,
            ]);

            $sponsorshipRequest->resolveActiveRevisions();

            // Sponsor for 7 days
            $sponsorshipRequest->product->update([
                'is_sponsored' => true,
                'sponsored_until' => $approvedAt->copy()->addDays(7),
            ]);
        });

        $sponsorshipRequest->loadMissing('product');
        $sponsorshipRequest->user?->notify(new SponsorshipStatusNotification($sponsorshipRequest));

        PlatformActivity::log(
            'sponsorship_approved',
            "Administrator approved 7-day sponsorship for '{$sponsorshipRequest->product?->name}'.",
            ['sponsorship_id' => $sponsorshipRequest->id, 'product_id' => $sponsorshipRequest->product_id]
        );

        return back()->with('success', 'Sponsorship approved for 7 days.');
    }

    /**
     * Reject a sponsorship request
     */
    public function rejectSponsorship(Request $request, SponsorshipRequest $sponsorshipRequest)
    {
        Gate::authorize('admin-action');
        if ($sponsorshipRequest->status !== 'pending') {
            return back()->with('error', 'Request is not pending.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:500'],
            'revision_items' => ['nullable', 'array', 'max:20'],
            'revision_items.*.key' => ['required_with:revision_items', 'string', 'max:80'],
            'revision_items.*.label' => ['nullable', 'string', 'max:120'],
            'revision_items.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $rawNote = strip_tags((string) ($validated['rejection_reason'] ?? ''));
        $rawItems = $validated['revision_items'] ?? [];
        if (empty($rawItems) && trim($rawNote) === '') {
            return back()->withErrors(['rejection_reason' => 'Select at least one revision item or enter a feedback reason.']);
        }

        $normalizedItems = RevisionSchemaRegistry::normalizeItems('sponsorship', $rawItems);
        $formattedReason = RevisionSchemaRegistry::formatSummaryString($normalizedItems, $rawNote);

        DB::transaction(function () use ($sponsorshipRequest, $formattedReason, $normalizedItems, $rawNote) {
            $sponsorshipRequest->update([
                'status' => 'rejected',
                'approved_at' => null,
                'rejection_reason' => $formattedReason,
            ]);

            $sponsorshipRequest->recordRevision('sponsorship', $normalizedItems, $rawNote, auth()->id());
        });

        $sponsorshipRequest->loadMissing('product');
        $sponsorshipRequest->user?->notify(new SponsorshipStatusNotification($sponsorshipRequest));

        PlatformActivity::log(
            'sponsorship_returned_with_feedback',
            "Administrator returned sponsorship request for '{$sponsorshipRequest->product?->name}' with revision feedback.",
            ['sponsorship_id' => $sponsorshipRequest->id, 'product_id' => $sponsorshipRequest->product_id, 'feedback' => $formattedReason]
        );

        return back()->with('success', 'Feedback sent and request returned to artisan.');
    }

    /**
     * Moderate catalog items (approve, reject, flag)
     */
    public function moderate(ModerateCatalogItemRequest $request)
    {
        Gate::authorize('admin-action');

        $validated = $request->validated();
        $action = $validated['action'];
        $rawFeedback = strip_tags((string) ($validated['feedback'] ?? ''));
        $rawItems = $validated['revision_items'] ?? [];
        $normalizedItems = RevisionSchemaRegistry::normalizeItems('product', $rawItems);
        $formattedFeedback = $action === 'approve'
            ? null
            : RevisionSchemaRegistry::formatSummaryString($normalizedItems, $rawFeedback);

        $products = Product::with('user')->whereIn('id', $validated['ids'])->get();

        DB::transaction(function () use ($products, $action, $formattedFeedback, $normalizedItems, $rawFeedback) {
            Product::$bypassReview = true;

            foreach ($products as $product) {
                $status = match ($action) {
                    'approve' => 'Active',
                    'reject' => 'rejected',
                    'flag' => 'flagged',
                };

                $product->update([
                    'status' => $status,
                    'rejection_reason' => $formattedFeedback,
                ]);

                if ($action === 'approve') {
                    $product->resolveActiveRevisions();
                } else {
                    $product->recordRevision('product', $normalizedItems, $rawFeedback, auth()->id());
                }

                // Notify seller
                $product->user?->notify(new \App\Notifications\ProductModerationNotification(
                    $product,
                    $action === 'approve' ? 'approved' : $action,
                    $formattedFeedback
                ));

                // If approved, notify shop followers of new release
                if ($action === 'approve') {
                    app(\App\Services\FollowerNotificationService::class)->notifyFollowersOfNewProduct($product);
                }
            }
        });

        $actionLabel = match ($action) {
            'approve' => 'approved',
            'reject' => 'rejected',
            'flag' => 'flagged',
        };

        PlatformActivity::log(
            'products_moderated',
            "Administrator applied moderation '{$actionLabel}' to " . count($validated['ids']) . " product(s).",
            ['action' => $action, 'product_ids' => $validated['ids']]
        );

        return back()->with('success', count($validated['ids']) . " product(s) successfully {$actionLabel}.");
    }

    /**
     * Bulk moderate products (approve, reject, flag) - backward compatibility alias
     */
    public function bulkModerateProducts(ModerateCatalogItemRequest $request)
    {
        return $this->moderate($request);
    }
}
