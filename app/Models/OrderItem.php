<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class OrderItem extends Model {
    use HasFactory;
    protected $fillable = ['order_id', 'product_id', 'discount_id', 'product_name', 'variant', 'price', 'cost', 'quantity', 'product_img', 'was_sponsored', 'sponsorship_request_id', 'sponsored_at_checkout', 'is_b2b_supply', 'supply_unit'];
    protected $casts = ['was_sponsored' => \App\Casts\PostgresCompatibleBoolean::class, 'is_b2b_supply' => \App\Casts\PostgresCompatibleBoolean::class, 'sponsored_at_checkout' => 'datetime'];
    public function order() { return $this->belongsTo(Order::class)->withTrashed(); }
    public function product() { return $this->belongsTo(Product::class)->withTrashed(); }
    public function discount() { return $this->belongsTo(Discount::class); }
    public function sponsorshipRequest() { return $this->belongsTo(SponsorshipRequest::class); }
}
