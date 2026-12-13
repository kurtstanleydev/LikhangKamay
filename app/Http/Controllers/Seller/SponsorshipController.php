<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;

use App\Models\Product;
use App\Models\SponsorshipRequest;
use App\Notifications\SponsorshipStatusNotification;
use App\Services\SponsorshipAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SponsorshipController extends Controller
{
    private function getUsedCreditsForUser(\App\Models\User $user): int
    {
        return $user->sponsorshipRequests()
            ->where('created_at', '>=', now()->subDays(30))
            ->whereIn('status', ['pending', 'approved'])
            ->count();
    }

    // Seller View
    public function index()
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        // Only pending/approved requests consume sponsorship credits.
        $creditsUsed = $this->getUsedCreditsForUser($user);
        $creditsAvailable = max(0, 5 - $creditsUsed);

        // Get active products to sponsor
        $activeProducts = $user->products()
            ->where('status', 'Active')
            ->select('id', 'name', 'sku', 'cover_photo_path', 'is_sponsored', 'sponsored_until')
            ->get();
        $activeProducts->each(function (Product $product) {
            $product->is_sponsored = (bool) ($product->is_sponsored && $product->sponsored_until && $product->sponsored_until->isFuture());
        });

        // Get recent requests
        $hasRevisionsTable = \App\Support\SchemaCapabilities::hasTable('revision_requests');
        $requests = $user->sponsorshipRequests()
            ->with($hasRevisionsTable ? ['product:id,name,slug,cover_photo_path', 'activeRevision.reviewer'] : ['product:id,name,slug,cover_photo_path'])
            ->latest()
            ->take(10)
            ->get()
            ->map(function (SponsorshipRequest $req) {
                $arr = $req->toArray();
                $arr['active_revision'] = $req->formatActiveRevisionForFrontend();

                return $arr;
            });

        return Inertia::render('Seller/Settings/Sponsorships', [
            'creditsAvailable' => $creditsAvailable,
            'activeProducts' => $activeProducts,
            'requests' => $requests,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::user();

        if (!$user->canAccessSponsorships()) {
             return back()->with('error', 'Upgrade your plan to request product sponsorship.');
        }

        $creditsUsed = $this->getUsedCreditsForUser($user);
            
        if ($creditsUsed >= 5) {
             return back()->with('error', 'You have used all 5 sponsorship credits for this 30-day cycle.');
        }
        
        // Ensure product belongs to user and is active
        $product = $user->products()->where('id', $validated['product_id'])->where('status', 'Active')->firstOrFail();
        $isCurrentlySponsored = $product->is_sponsored && $product->sponsored_until && $product->sponsored_until->isFuture();

        if ($product->is_sponsored && !$isCurrentlySponsored) {
            $product->update(['is_sponsored' => false]);
            $product->refresh();
        }

        // Ensure product isn't already sponsored or has a pending request
        $hasPending = $user->sponsorshipRequests()
             ->where('product_id', $product->id)
             ->where('status', 'pending')
             ->exists();

        if ($hasPending || $isCurrentlySponsored) {
             return back()->with('error', 'This product is already sponsored or has a pending request.');
        }

        SponsorshipRequest::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'status' => 'pending',
        ]);

        return back()->with('success', 'Sponsorship requested successfully! Used 1 credit.');
    }    // Seller View

    public function track(Request $request, SponsorshipAnalyticsService $analyticsService)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'event_type' => ['required', 'in:impression,click'],
            'placement' => ['required', 'string', 'max:50'],
        ]);

        $product = Product::findOrFail($validated['product_id']);

        $analyticsService->recordEvent(
            $product,
            $validated['event_type'],
            $validated['placement'],
            $request->user()?->id,
            $request->session()->getId()
        );

        return response()->noContent();
    }
}
