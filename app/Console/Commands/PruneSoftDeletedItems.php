<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
class PruneSoftDeletedItems extends Command {
    protected $signature = 'system:prune-trash';
    protected $description = 'Permanently delete items from the Restoration Center (Trash) that are older than 30 days.';
    public function handle() {
        $cutoffDate = now()->subDays(30);
        $productCount = \App\Models\Product::onlyTrashed()->where('deleted_at', '<=', $cutoffDate)->forceDelete();
        $categoryCount = \App\Models\Category::onlyTrashed()->where('deleted_at', '<=', $cutoffDate)->forceDelete();
        $this->info("System optimization complete:");
        $this->info("- $productCount products purged.");
        $this->info("- $categoryCount categories purged.");
        $this->info("- Orders are permanently preserved for audit and accounting compliance.");
        return 0;
    }
}
