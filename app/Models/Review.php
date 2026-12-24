<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Review extends Model {
    use HasFactory, SoftDeletes;
    protected $fillable = ['user_id', 'product_id', 'rating', 'comment', 'photos', 'seller_reply', 'is_pinned', 'is_hidden_from_marketplace', 'hidden_at', 'hidden_by'];
    protected $casts = ['photos' => 'array', 'is_pinned' => \App\Casts\PostgresCompatibleBoolean::class, 'is_hidden_from_marketplace' => \App\Casts\PostgresCompatibleBoolean::class, 'hidden_at' => 'datetime'];
    protected $appends = ['photo_urls'];
    public function getPhotoUrlsAttribute(): array {
        return collect($this->photos ?? [])->map(function ($photo) {
            return \App\Services\StorageUrl::url($photo);
        })->all();
    }
    protected $with = ['user'];
    public function user() { return $this->belongsTo(User::class)->withTrashed(); }
    public function product() { return $this->belongsTo(Product::class)->withTrashed(); }
    public function moderator() { return $this->belongsTo(User::class, 'hidden_by')->withTrashed(); }
    public function disputes() { return $this->hasMany(ReviewDispute::class)->latest(); }
    public function scopeVisibleToMarketplace($query) {
        return $query->where(function ($q) {
            $q->where('is_hidden_from_marketplace', \App\Casts\PostgresCompatibleBoolean::dbVal(false))->orWhereNull('is_hidden_from_marketplace');
        });
    }
}
