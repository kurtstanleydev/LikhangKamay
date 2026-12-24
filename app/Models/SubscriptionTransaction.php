<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class SubscriptionTransaction extends Model {
    use HasFactory;
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_FAILED = 'failed';
    protected $fillable = ['user_id', 'artisan_id', 'from_plan', 'to_plan', 'tier_purchased', 'amount', 'amount_paid', 'currency', 'status', 'reference_number', 'paymongo_session_id', 'paid_at', 'cancelled_at', 'metadata'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime', 'metadata' => 'array']; }
    public function user() { return $this->belongsTo(User::class); }
}
