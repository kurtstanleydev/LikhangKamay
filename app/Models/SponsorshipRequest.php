<?php
namespace App\Models;
use App\Traits\HasTargetedRevisions;
use Illuminate\Database\Eloquent\Model;
class SponsorshipRequest extends Model {
    use HasTargetedRevisions;
    protected $fillable = ['user_id', 'product_id', 'status', 'requested_at', 'approved_at', 'rejection_reason'];
    protected $casts = ['requested_at' => 'datetime', 'approved_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
    public function product() { return $this->belongsTo(Product::class)->withTrashed(); }
    public function events() { return $this->hasMany(SponsorshipEvent::class); }
}
