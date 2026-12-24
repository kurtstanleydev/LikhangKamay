<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('reviews')) {
            return;
        }

        Schema::table('reviews', function (Blueprint $table) {
            if (Schema::hasColumn('reviews', 'is_hidden_from_marketplace') && Schema::hasColumn('reviews', 'is_pinned')) {
                try {
                    $table->index(
                        ['product_id', 'is_hidden_from_marketplace', 'is_pinned', 'created_at'],
                        'reviews_product_visible_pinned_created_idx'
                    );
                } catch (\Throwable) {
                }
            }

            try {
                $table->index(['product_id', 'user_id'], 'reviews_product_user_idx');
            } catch (\Throwable) {
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('reviews')) {
            return;
        }

        Schema::table('reviews', function (Blueprint $table) {
            foreach (['reviews_product_visible_pinned_created_idx', 'reviews_product_user_idx'] as $idx) {
                try {
                    $table->dropIndex($idx);
                } catch (\Throwable) {
                }
            }
        });
    }
};
