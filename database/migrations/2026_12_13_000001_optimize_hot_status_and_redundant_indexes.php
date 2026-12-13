<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add missing indexes on hot status-filtered tables
        $indexesToAdd = [
            ['table' => 'disputes', 'columns' => ['status'], 'name' => 'idx_disputes_status'],
            ['table' => 'flagged_contents', 'columns' => ['status'], 'name' => 'idx_flagged_contents_status'],
            ['table' => 'stock_requests', 'columns' => ['status'], 'name' => 'idx_stock_requests_status'],
            ['table' => 'stock_requests', 'columns' => ['user_id', 'status'], 'name' => 'idx_stock_requests_user_status'],
            ['table' => 'payouts', 'columns' => ['status'], 'name' => 'idx_payouts_status'],
            ['table' => 'subscription_transactions', 'columns' => ['status'], 'name' => 'idx_subscription_transactions_status'],
        ];

        foreach ($indexesToAdd as $spec) {
            if (!Schema::hasTable($spec['table'])) {
                continue;
            }
            $allColumnsExist = true;
            foreach ($spec['columns'] as $col) {
                if (!Schema::hasColumn($spec['table'], $col)) {
                    $allColumnsExist = false;
                    break;
                }
            }
            if (!$allColumnsExist || Schema::hasIndex($spec['table'], $spec['name'])) {
                continue;
            }

            Schema::table($spec['table'], function (Blueprint $table) use ($spec) {
                $table->index($spec['columns'], $spec['name']);
            });
        }

        // 2. Drop strictly redundant duplicate single-column indexes already covered by unique/composite indexes
        $redundantIndexes = [
            ['table' => 'orders', 'name' => 'orders_order_number_index'],
            ['table' => 'products', 'name' => 'products_sku_index'],
            ['table' => 'products', 'name' => 'products_is_b2b_supply_index'],
            ['table' => 'users', 'name' => 'users_role_index'],
        ];

        foreach ($redundantIndexes as $spec) {
            if (Schema::hasTable($spec['table']) && Schema::hasIndex($spec['table'], $spec['name'])) {
                Schema::table($spec['table'], function (Blueprint $table) use ($spec) {
                    $table->dropIndex($spec['name']);
                });
            }
        }
    }

    public function down(): void
    {
        $indexesToDrop = [
            ['table' => 'disputes', 'name' => 'idx_disputes_status'],
            ['table' => 'flagged_contents', 'name' => 'idx_flagged_contents_status'],
            ['table' => 'stock_requests', 'name' => 'idx_stock_requests_status'],
            ['table' => 'stock_requests', 'name' => 'idx_stock_requests_user_status'],
            ['table' => 'payouts', 'name' => 'idx_payouts_status'],
            ['table' => 'subscription_transactions', 'name' => 'idx_subscription_transactions_status'],
        ];

        foreach ($indexesToDrop as $spec) {
            if (Schema::hasTable($spec['table']) && Schema::hasIndex($spec['table'], $spec['name'])) {
                Schema::table($spec['table'], function (Blueprint $table) use ($spec) {
                    $table->dropIndex($spec['name']);
                });
            }
        }

        $indexesToRestore = [
            ['table' => 'orders', 'columns' => ['order_number'], 'name' => 'orders_order_number_index'],
            ['table' => 'products', 'columns' => ['sku'], 'name' => 'products_sku_index'],
            ['table' => 'products', 'columns' => ['is_b2b_supply'], 'name' => 'products_is_b2b_supply_index'],
            ['table' => 'users', 'columns' => ['role'], 'name' => 'users_role_index'],
        ];

        foreach ($indexesToRestore as $spec) {
            if (
                Schema::hasTable($spec['table'])
                && Schema::hasColumn($spec['table'], $spec['columns'][0])
                && !Schema::hasIndex($spec['table'], $spec['name'])
            ) {
                Schema::table($spec['table'], function (Blueprint $table) use ($spec) {
                    $table->index($spec['columns'], $spec['name']);
                });
            }
        }
    }
};
