<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductReviewsPaginationTest extends TestCase {
    use RefreshDatabase;

    public function test_product_show_paginates_large_review_sets_and_hydrates_current_user_review(): void {
        $seller = User::factory()->artisanApproved()->create();
        $product = Product::create([
            'user_id' => $seller->id, 'name' => 'Popular Terracotta Pot', 'sku' => 'POT-MANY-01',
            'category' => 'Pots', 'price' => 450, 'stock' => 20, 'status' => 'Active',
        ]);

        $earlyBuyer = User::factory()->create(['role' => 'buyer']);
        Review::create([
            'user_id' => $earlyBuyer->id, 'product_id' => $product->id, 'rating' => 4,
            'comment' => 'My older review on page 3', 'created_at' => now()->subDays(30),
        ]);

        for ($i = 1; $i <= 23; $i++) {
            $buyer = User::factory()->create(['role' => 'buyer']);
            Review::create([
                'user_id' => $buyer->id, 'product_id' => $product->id, 'rating' => $i <= 5 ? 5 : 3,
                'comment' => "Review #{$i}", 'photos' => $i <= 3 ? ["reviews/photo_{$i}.jpg"] : null,
                'is_pinned' => $i === 1, 'created_at' => now()->subDays(25 - $i),
            ]);
        }

        // Hidden review must be excluded from counts and pages
        Review::create([
            'user_id' => User::factory()->create(['role' => 'buyer'])->id, 'product_id' => $product->id,
            'rating' => 1, 'comment' => 'Hidden spam', 'is_hidden_from_marketplace' => true,
        ]);

        $this->actingAs($earlyBuyer)->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Consumer/Shop/ProductShow')
                ->has('product.reviews', 10)
                ->where('product.reviews.0.is_pinned', true)
                ->where('reviewsMeta.total', 24)
                ->where('reviewsMeta.has_more', true)
                ->where('reviewsMeta.breakdown.5', 5)
                ->where('reviewsMeta.breakdown.4', 1)
                ->where('currentUserReview.user_id', $earlyBuyer->id)
            );

        // Page 2 & Page 3 pagination
        $this->getJson(route('product.reviews', [$product->slug, 'page' => 2, 'per_page' => 10]))
            ->assertOk()
            ->assertJsonCount(10, 'reviews')
            ->assertJsonPath('has_more', true);

        $this->getJson(route('product.reviews', [$product->slug, 'page' => 3, 'per_page' => 10]))
            ->assertOk()
            ->assertJsonCount(4, 'reviews')
            ->assertJsonPath('has_more', false);

        // Rating & photo filters
        $this->getJson(route('product.reviews', [$product->slug, 'rating' => 5]))
            ->assertOk()
            ->assertJsonCount(5, 'reviews')
            ->assertJsonPath('has_more', false);

        $this->getJson(route('product.reviews', [$product->slug, 'with_photos' => 1]))
            ->assertOk()
            ->assertJsonCount(3, 'reviews')
            ->assertJsonPath('has_more', false);
    }

    public function test_inactive_product_reviews_endpoint_returns_404_for_guests(): void {
        $seller = User::factory()->artisanApproved()->create();
        $draft = Product::create([
            'user_id' => $seller->id, 'name' => 'Draft Vase', 'sku' => 'DRAFT-VASE-01',
            'category' => 'Vases', 'price' => 300, 'stock' => 5, 'status' => 'Draft',
        ]);

        $this->getJson(route('product.reviews', $draft->slug))->assertNotFound();
    }
}
