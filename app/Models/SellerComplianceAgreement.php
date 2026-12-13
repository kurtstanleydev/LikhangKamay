<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class SellerComplianceAgreement extends Model
{
    protected $fillable = [
        'user_id',
        'document_type',
        'accepted_at',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        $forgetCache = static function (self $agreement): void {
            if ($agreement->user_id && $agreement->document_type) {
                Cache::forget("user_{$agreement->user_id}_compliance_{$agreement->document_type}");
            }
        };

        static::saved($forgetCache);
        static::deleted($forgetCache);
    }
}
