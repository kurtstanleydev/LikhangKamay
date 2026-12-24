<?php
namespace App\Http\Resources\Consumer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\RichTextSanitizer;
use App\Models\Order;
use App\Models\Message;
class ProductDetailResource extends JsonResource {
    public static $wrap = null;
    public static function formatReview(\App\Models\Review $review): array {
        $photoUrls = collect($review->photos ?? [])->map(fn ($p) => \App\Services\StorageUrl::url($p))->all();
        $reviewer = $review->relationLoaded('user') ? $review->user : null;

        return [
            'id' => $review->id,
            'user_id' => $review->user_id,
            'product_id' => $review->product_id,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'photos' => $photoUrls,
            'photo_urls' => $photoUrls,
            'seller_reply' => RichTextSanitizer::sanitize($review->seller_reply),
            'is_pinned' => (bool) $review->is_pinned,
            'created_at' => $review->created_at?->toIso8601String(),
            'user' => $reviewer ? [
                'id' => $reviewer->id,
                'name' => $reviewer->name,
                'avatar' => $reviewer->avatar,
                'avatar_url' => $reviewer->avatar_url,
            ] : null,
        ];
    }

    public function toArray(Request $request): array {
        $viewer = $request->user();
        $seller = $this->user;
        $viewerCanChatSeller = false;
        if ($viewer && $seller && $viewer->id !== $seller->id && $viewer->isBuyer() && $seller->isArtisan()) {
            $viewerCanChatSeller = Order::query()->where('artisan_id', $seller->id)->where('user_id', $viewer->id)->exists()
                || Message::query()
                    ->where(function ($query) use ($viewer, $seller) {
                        $query->where('sender_id', $viewer->id)->where('receiver_id', $seller->id);
                    })
                    ->orWhere(function ($query) use ($viewer, $seller) {
                        $query->where('sender_id', $seller->id)->where('receiver_id', $viewer->id);
                    })->exists();
        }
        $viewerCanReview = $viewer
            ? Order::query()
                ->where('user_id', $viewer->id)
                ->where('status', 'Completed')
                ->whereHas('items', function ($query) {
                    $query->where('product_id', $this->id);
                })->exists()
            : false;
        $sellerLocation = ($seller && $seller->city)
            ? $seller->city . ', PH'
            : 'Philippines';
        return array_merge(parent::toArray($request), [
            'model_url' => $this->model_3d_path ? \App\Services\StorageUrl::url($this->model_3d_path) : null,
            'image' => $this->img,
            'gallery_urls' => $this->gallery_urls,
            'reviews' => $this->relationLoaded('reviews')
                ? $this->reviews->map(fn ($review) => self::formatReview($review))->values()->all()
                : [],
            'viewer_can_review' => $viewerCanReview,
            'viewer_can_chat_seller' => $viewerCanChatSeller,
            'discount_info' => $this->discount_info,
            'effective_price' => $this->effective_price,
            'has_discount' => $this->has_discount,
            'seller' => $seller ? [
                'id' => $seller->id,
                'name' => $seller->name ?? 'Artisan',
                'shop_name' => $seller->shop_name ?? null,
                'slug' => $seller->shop_slug,
                'avatar' => $seller->avatar,
                'avatar_url' => $seller->avatar_url,
                'role' => 'artisan',
                'location' => $sellerLocation,
                'premium_tier' => $seller->premium_tier,
            ] : null,
        ]);
    }
}
