<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Category extends Model {
    use SoftDeletes;
    protected $fillable = ['name', 'slug', 'icon'];
    protected static function booted() {
        $forgetCategoryCaches = static function (): void {
            \Illuminate\Support\Facades\Cache::forget('home_categories');
            \Illuminate\Support\Facades\Cache::forget('catalog_categories');
            \Illuminate\Support\Facades\Cache::forget('product_manager_categories');
        };
        static::saved($forgetCategoryCaches);
        static::deleted($forgetCategoryCaches);
        static::restored($forgetCategoryCaches);
        static::forceDeleted($forgetCategoryCaches);
    }
    public function products() { return $this->hasMany(Product::class, 'category', 'name'); }
}
