<?php

namespace App\Models;

use App\Services\SellerEntitlementService;
use App\Services\EmailVerificationCodeService;
use App\Models\UserAddress;
use App\Support\PersonName;
use App\Support\StructuredAddress;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Str;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

use App\Traits\Searchable;
use App\Traits\HasTransformableImages;
use App\Traits\HasTargetedRevisions;
use App\Models\Traits\ManagesStaffAccountFlags;
use App\Models\Traits\HasStaffCapabilities;
use App\Models\Traits\HasArtisanSubscriptions;
use App\Models\Traits\HasWorkspaceNotifications;

/**
 * @property int $id
 * @property string $name
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string $email
 * @property string $password
 * @property string $role
 * @property int|null $seller_owner_id
 * @property string|null $shop_name
 * @property string|null $bio
 * @property string|null $avatar
 * @property string|null $phone_number
 * @property string|null $street_address
 * @property string|null $city
 * @property string|null $barangay
 * @property string|null $region
 * @property string|null $zip_code
 * @property string|null $business_permit
 * @property string|null $dti_registration
 * @property string|null $valid_id
 * @property string|null $tin_id
 * @property string|null $artisan_status
 * @property string|null $artisan_rejection_reason
 * @property string|null $premium_tier
 * @property string|null $payout_method
 * @property string|null $payout_account_name
 * @property string|null $payout_account_number
 * @property \Illuminate\Support\Carbon|null $setup_completed_at
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property bool $artisan_welcomed
 * @property array|null $staff_module_permissions
 * @property bool $must_change_password
 * @property \Illuminate\Support\Carbon|null $staff_plan_suspended_at
 * @property array|null $document_flags
 * @property int|null $employee_id
 * @property string|null $staff_role_preset_key
 * @property-read bool $can_edit_hr_records
 * @property-read bool $can_access_accounting
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class User extends Authenticatable implements AuthenticatableContract, MustVerifyEmail
{
    use HasFactory, Notifiable, SoftDeletes, HasTransformableImages, Searchable, HasTargetedRevisions;
    use ManagesStaffAccountFlags, HasStaffCapabilities, HasArtisanSubscriptions, HasWorkspaceNotifications;

    protected static ?bool $hasSplitNameColumns = null;

    // Artisan Setup Fields
    protected $appends = ['avatar_url', 'banner_image_url'];

    public function getAvatarUrlAttribute()
    {
        if (!$this->avatar) return null;
        
        // Use Supabase Transformation to request a 200px width version
        return $this->getTransformedUrl($this->avatar, [
            'width' => 200,
            'height' => 200,
            'resize' => 'cover',
            'quality' => 80,
            'format' => 'webp'
        ]);
    }

    public function getBannerImageUrlAttribute()
    {
        if (!$this->banner_image) return null;
        
        return $this->getTransformedUrl($this->banner_image, [
            'width' => 1200,
            'quality' => 85,
            'format' => 'webp'
        ]);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'email',
        'password',
        'role',
        'seller_owner_id',
        'staff_role_preset_key',
        'staff_module_permissions',
        'must_change_password',
        'staff_plan_suspended_at',
        'created_by_user_id',
        'current_session_id',
        'current_device_uuid',
        'banned_at',
        'ban_reason',
        'warning_count',
        'warning_reason',
        'warned_at',
        'suspended_until',
        'suspension_reason',
        'suspended_at',
        'employee_id',
        'shop_name',
        'bio',
        'banner_image',
        // 'shop_slug', // REMOVED: Auto-generated
        // 'is_verified', // REMOVED: Managed by email verification
        // Artisan Setup Fields
        'phone_number',
        'street_address',
        'city',
        'barangay',
        'region',
        'zip_code',
        'business_permit',
        'dti_registration',
        'valid_id',
        'kyc_selfie_path',
        'kyc_liveness_verified_at',
        'requires_checkout_face_check',
        'face_descriptor',
        'kyc_verification_meta',
        'tin_id',
        'tin',
        'is_vat_registered',
        'tax_business_name',
        'setup_completed_at',
        'saved_address',
        // Artisan Approval Fields
        'artisan_status',
        'artisan_rejection_reason',
        'approved_at',
        'approved_by',
        'artisan_welcomed',
        // Payout Details & Walk-In POS QR
        'payout_method',
        'payout_account_name',
        'payout_account_number',
        'pos_gcash_qr_path',
        'pos_maya_qr_path',
        // Social Auth Fields
        'social_provider',
        'social_id',
        'avatar',
        'email_verified_at',
        'last_seen_at',
        'overtime_rate',
        'overtime_multiplier',
        'payroll_factor_method',
        'enable_statutory_deductions',
        'rest_day_ot_multiplier',
        'holiday_ot_multiplier',
        'payroll_working_days',
        'default_absences',
        'default_undertime',
        'default_overtime',
        'base_funds',
        'premium_tier',
        'subscription_expires_at',
        'subscription_cancelled_at',
        'pending_downgrade_tier',
        'trial_ends_at',
        'has_used_trial',
        'billing_cycle',
        'document_flags',
        'auto_reply_on_completion',
        'auto_reply_completion_message',
        'shift_start_time',
        'shift_end_time',
        'shift_schedule_mode',
        'daily_shifts',
        'grace_period_minutes',
        'earliest_clock_in_minutes',
        'enforce_strict_shift_window',
        'break_window_start',
        'break_window_end',
        'break_allowance_minutes',
        'is_test',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pos_void_pin',
        'remember_token',
        'face_descriptor',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_verification_code_expires_at' => 'datetime',
            'email_verification_code_sent_at' => 'datetime',
            'password' => 'hashed',
            'pos_void_pin' => 'hashed',
            'pos_void_pin_updated_at' => 'datetime',
            'setup_completed_at' => 'datetime',
            'approved_at' => 'datetime',
            'kyc_liveness_verified_at' => 'datetime',
            'requires_checkout_face_check' => \App\Casts\PostgresCompatibleBoolean::class,
            'face_descriptor' => 'array',
            'kyc_verification_meta' => 'array',
            'subscription_expires_at' => 'datetime',
            'subscription_cancelled_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'has_used_trial' => \App\Casts\PostgresCompatibleBoolean::class,
            'modules_enabled' => 'array',
            'staff_module_permissions' => 'array',
            'must_change_password' => \App\Casts\PostgresCompatibleBoolean::class,
            'is_vat_registered' => \App\Casts\PostgresCompatibleBoolean::class,
            'staff_plan_suspended_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'grace_period_minutes' => 'integer',
            'earliest_clock_in_minutes' => 'integer',
            'enforce_strict_shift_window' => \App\Casts\PostgresCompatibleBoolean::class,
            'break_allowance_minutes' => 'integer',
            'shift_schedule_mode' => 'string',
            'daily_shifts' => 'array',
            'document_flags' => 'array',
            'banned_at' => 'datetime',
            'warning_count' => 'integer',
            'warned_at' => 'datetime',
            'suspended_until' => 'datetime',
            'suspended_at' => 'datetime',
            'auto_reply_on_completion' => \App\Casts\PostgresCompatibleBoolean::class,
            'artisan_welcomed' => \App\Casts\PostgresCompatibleBoolean::class,
            'is_verified' => \App\Casts\PostgresCompatibleBoolean::class,
            'is_test' => \App\Casts\PostgresCompatibleBoolean::class,
            'enable_statutory_deductions' => \App\Casts\PostgresCompatibleBoolean::class,
        ];
    }

    /**
     * Normalize email attribute to lowercase for PostgreSQL and MySQL parity.
     */
    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = $value !== null ? strtolower(trim($value)) : null;
    }

    /**
     * Disciplinary action audit logs relationship.
     */
    public function disciplinaryLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\UserDisciplinaryLog::class, 'user_id')->latest('created_at');
    }

    /**
     * Check if user is currently banned.
     */
    public function isBanned(): bool
    {
        return !is_null($this->banned_at);
    }

    public function hasPosVoidPin(): bool
    {
        return filled($this->pos_void_pin);
    }

    /**
     * Check if user is currently under temporary suspension.
     */
    public function isSuspended(): bool
    {
        return !is_null($this->suspended_until) && $this->suspended_until->isFuture();
    }

    /**
     * Check if user has active warning notices.
     */
    public function isWarned(): bool
    {
        return ($this->warning_count ?? 0) > 0;
    }

    /**
     * Calculate days remaining in active temporary suspension.
     */
    public function daysRemainingSuspension(): int
    {
        if (!$this->isSuspended()) {
            return 0;
        }

        return max(1, (int) ceil(now()->floatDiffInDays($this->suspended_until, false)));
    }

    /**
     * Send the email verification notification using custom branded template.
     */
    public function sendEmailVerificationNotification(): void
    {
        [$code, $expiresAt] = app(EmailVerificationCodeService::class)->issue($this);
        $this->notifyNow(new \App\Notifications\VerifyEmailNotification($code, $expiresAt));
    }

    /**
     * Send the password reset notification using custom branded template.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notifyNow(new \App\Notifications\ResetPasswordNotification($token));
    }

    // ========== ROLE CONSTANTS & HELPERS ==========

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ARTISAN = 'artisan';
    public const ROLE_STAFF = 'staff';
    public const ROLE_BUYER = 'buyer';
    public const ROLE_SUPPLIER = 'supplier';

    public function isAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isArtisan(): bool
    {
        return $this->role === 'artisan';
    }

    public function isSupplier(): bool
    {
        return $this->role === 'supplier';
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    public function isBuyer(): bool
    {
        return $this->role === 'buyer' || $this->role === null;
    }

    public function isSellerOwner(): bool
    {
        return $this->isArtisan();
    }

    public function scopeSuppliers($query)
    {
        return $query->where('role', 'supplier');
    }

    public function scopeArtisans($query)
    {
        return $query->where('role', 'artisan');
    }

    // ========== RELATIONSHIPS ==========

    public function products()
    {
        return $this->hasMany(\App\Models\Product::class);
    }

    public function vouchers()
    {
        return $this->hasMany(\App\Models\Voucher::class, 'shop_id');
    }

    public function voucherRedemptions()
    {
        return $this->hasMany(\App\Models\VoucherRedemption::class, 'user_id');
    }

    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }

    public function wishlistProducts()
    {
        return $this->belongsToMany(Product::class, 'wishlists', 'user_id', 'product_id')->withTimestamps();
    }

    public function followedShops()
    {
        return $this->hasMany(FollowedShop::class, 'user_id');
    }

    public function followingShops()
    {
        return $this->belongsToMany(User::class, 'followed_shops', 'user_id', 'shop_id')->withTimestamps();
    }

    public function shopFollowers()
    {
        return $this->belongsToMany(User::class, 'followed_shops', 'shop_id', 'user_id')->withTimestamps();
    }

    public function addresses()
    {
        return $this->hasMany(UserAddress::class);
    }

    public function pickupSchedule()
    {
        return $this->hasOne(\App\Models\SellerPickupSchedule::class, 'user_id');
    }

    public function getPickupSchedule(): \App\Models\SellerPickupSchedule
    {
        $effectiveSeller = $this->getEffectiveSeller() ?: $this;
        $schedule = $effectiveSeller->pickupSchedule;

        if (!$schedule) {
            $schedule = rescue(fn() => \App\Models\SellerPickupSchedule::firstOrCreate(
                ['user_id' => $effectiveSeller->id],
                [
                    'is_enabled' => true,
                    'operating_days' => \App\Models\SellerPickupSchedule::DEFAULT_OPERATING_DAYS,
                    'time_slots' => \App\Models\SellerPickupSchedule::DEFAULT_TIME_SLOTS,
                ]
            ), new \App\Models\SellerPickupSchedule([
                'user_id' => $effectiveSeller->id,
                'is_enabled' => true,
                'operating_days' => \App\Models\SellerPickupSchedule::DEFAULT_OPERATING_DAYS,
                'time_slots' => \App\Models\SellerPickupSchedule::DEFAULT_TIME_SLOTS,
            ]));
        }

        return $schedule;
    }

    public const SHIFT_MODE_UNIFORM = 'uniform';
    public const SHIFT_MODE_PER_DAY = 'per_day';

    public function isDailyShiftMode(): bool
    {
        return ($this->shift_schedule_mode ?? self::SHIFT_MODE_UNIFORM) === self::SHIFT_MODE_PER_DAY;
    }

    /**
     * Resolve effective shift policy for a specific date (or general fallback).
     *
     * @param \Carbon\CarbonInterface|string|null $date
     * @return array<string, mixed>
     */
    public function getEffectiveShiftPolicy(\Carbon\CarbonInterface|string|null $date = null): array
    {
        $isPerDay = $this->isDailyShiftMode();
        $dayKey = null;
        if ($date) {
            $carbonDate = is_string($date) ? \Carbon\Carbon::parse($date) : $date;
            $dayKey = strtolower($carbonDate->format('D'));
        }

        $startTime = $this->shift_start_time ?? '08:00';
        $endTime = $this->shift_end_time ?? '17:00';
        $breakStart = $this->break_window_start ?? '11:30';
        $breakEnd = $this->break_window_end ?? '13:30';
        $breakAllowance = (int) ($this->break_allowance_minutes ?? 60);
        $hasBreak = true;
        $isWork = true;

        if ($isPerDay && $dayKey && is_array($this->daily_shifts) && isset($this->daily_shifts[$dayKey])) {
            $dayConfig = $this->daily_shifts[$dayKey];
            $isWork = (bool) ($dayConfig['is_work'] ?? true);
            if (!empty($dayConfig['start'])) {
                $startTime = $dayConfig['start'];
            }
            if (!empty($dayConfig['end'])) {
                $endTime = $dayConfig['end'];
            }
            $hasBreak = (bool) ($dayConfig['has_break'] ?? true);
            if ($hasBreak) {
                if (!empty($dayConfig['break_start'])) {
                    $breakStart = $dayConfig['break_start'];
                }
                if (!empty($dayConfig['break_end'])) {
                    $breakEnd = $dayConfig['break_end'];
                }
                if (isset($dayConfig['break_minutes'])) {
                    $breakAllowance = (int) $dayConfig['break_minutes'];
                }
            } else {
                $breakStart = null;
                $breakEnd = null;
                $breakAllowance = 0;
            }
        }

        return [
            'shift_schedule_mode' => $this->shift_schedule_mode ?? self::SHIFT_MODE_UNIFORM,
            'is_per_day' => $isPerDay,
            'is_work' => $isWork,
            'shift_start_time' => $startTime,
            'shift_end_time' => $endTime,
            'grace_period_minutes' => (int) ($this->grace_period_minutes ?? 15),
            'earliest_clock_in_minutes' => (int) ($this->earliest_clock_in_minutes ?? 30),
            'enforce_strict_shift_window' => (bool) ($this->enforce_strict_shift_window ?? true),
            'has_break' => $hasBreak,
            'break_window_start' => $breakStart,
            'break_window_end' => $breakEnd,
            'break_allowance_minutes' => $breakAllowance,
            'daily_shifts' => $this->daily_shifts,
        ];
    }

    public function sponsorshipRequests()
    {
        return $this->hasMany(\App\Models\SponsorshipRequest::class);
    }

    public function complianceAgreements()
    {
        return $this->hasMany(\App\Models\SellerComplianceAgreement::class);
    }

    public function policyConsents()
    {
        return $this->hasMany(\App\Models\UserPolicyConsent::class);
    }

    public function sellerOwner()
    {
        return $this->belongsTo(self::class, 'seller_owner_id')->withTrashed();
    }

    public function staffMembers()
    {
        return $this->hasMany(self::class, 'seller_owner_id')
            ->where('role', 'staff');
    }

    public function createdBy()
    {
        return $this->belongsTo(self::class, 'created_by_user_id');
    }

    public function employee()
    {
        return $this->belongsTo(\App\Models\Employee::class);
    }

    public function attendanceSessions()
    {
        return $this->hasMany(\App\Models\StaffAttendanceSession::class, 'staff_user_id');
    }

    public function driverDeliveries()
    {
        return $this->hasMany(\App\Models\OrderDelivery::class, 'driver_user_id');
    }

    public function sellerLocations()
    {
        return $this->hasMany(\App\Models\SellerLocation::class, 'user_id');
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($user) {
            $firstNameChanged = $user->isDirty('first_name');
            $lastNameChanged = $user->isDirty('last_name');
            $nameChanged = $user->isDirty('name');

            if (!static::supportsSplitNameColumns()) {
                $normalized = PersonName::normalize(
                    $user->first_name,
                    $user->last_name,
                    $user->name,
                );

                if ($normalized['name'] !== '') {
                    $user->name = $normalized['name'];
                }

                unset($user->attributes['first_name'], $user->attributes['last_name']);

                return;
            }

            if ($nameChanged) {
                $normalized = PersonName::normalize(null, null, $user->name);
                $user->first_name = $normalized['first_name'];
                $user->last_name = $normalized['last_name'];

                return;
            }

            if ($firstNameChanged || $lastNameChanged) {
                $normalized = PersonName::normalize($user->first_name, $user->last_name);

                if ($normalized['name'] !== '') {
                    $user->name = $normalized['name'];
                }

                $user->first_name = $normalized['first_name'];
                $user->last_name = $normalized['last_name'];
            }
        });

        static::creating(function ($user) {
            if ($user->role === 'artisan' && !empty($user->shop_name)) {
                $user->shop_slug = Str::slug($user->shop_name . '-' . Str::random(6));
            }
        });

        static::updating(function ($user) {
            // BUG-M6 Fix: Regenerate slug if empty and user is artisan
            if (empty($user->shop_slug) && !empty($user->shop_name) && $user->role === 'artisan') {
                $user->shop_slug = Str::slug($user->shop_name . '-' . Str::random(6));
            } elseif ($user->isDirty('shop_name') && !empty($user->shop_name) && empty($user->shop_slug)) {
                $user->shop_slug = Str::slug($user->shop_name . '-' . Str::random(6));
            }
        });
    }

    public function getRouteKeyName()
    {
        return 'shop_slug';
    }

    /**
     * @return array<string, mixed>
     */
    public static function persistableNameAttributes(array $normalizedName): array
    {
        $attributes = [
            'name' => $normalizedName['name'] ?? null,
        ];

        if (static::supportsSplitNameColumns()) {
            $attributes['first_name'] = $normalizedName['first_name'] ?? null;
            $attributes['last_name'] = $normalizedName['last_name'] ?? null;
        }

        return $attributes;
    }

    public static function supportsSplitNameColumns(): bool
    {
        if (static::$hasSplitNameColumns !== null) {
            return static::$hasSplitNameColumns;
        }

        try {
            /** @var SchemaBuilder $schema */
            $schema = Schema::connection((new static())->getConnectionName());
            static::$hasSplitNameColumns = $schema->hasColumns('users', ['first_name', 'last_name']);
        } catch (\Throwable) {
            static::$hasSplitNameColumns = false;
        }

        return static::$hasSplitNameColumns;
    }

    /**
     * Get the resolved URL for the artisan's uploaded Walk-In GCash QR image.
     */
    public function getPosGcashQrUrlAttribute(): ?string
    {
        return $this->pos_gcash_qr_path ? \App\Services\StorageUrl::url($this->pos_gcash_qr_path) : null;
    }

    /**
     * Get the resolved URL for the artisan's uploaded Walk-In Maya QR image.
     */
    public function getPosMayaQrUrlAttribute(): ?string
    {
        return $this->pos_maya_qr_path ? \App\Services\StorageUrl::url($this->pos_maya_qr_path) : null;
    }

    /**
     * Whether this user must complete their one-time face liveness check before checkout.
     */
    public function requiresCheckoutFaceVerification(): bool
    {
        if ($this->is_test) {
            return false;
        }

        $hasFlagColumn = array_key_exists('requires_checkout_face_check', $this->attributes)
            || \App\Support\SchemaCapabilities::hasColumn('users', 'requires_checkout_face_check');

        if (!$hasFlagColumn) {
            return false;
        }

        $hasVerifiedColumn = array_key_exists('kyc_liveness_verified_at', $this->attributes)
            || \App\Support\SchemaCapabilities::hasColumn('users', 'kyc_liveness_verified_at');

        if ($hasVerifiedColumn && $this->kyc_liveness_verified_at !== null) {
            return false;
        }

        return (bool) $this->requires_checkout_face_check;
    }

    protected static function booted()
    {
        $forgetUserCaches = static function ($user): void {
            if ($user->role === 'artisan' || $user->getOriginal('role') === 'artisan') {
                \Illuminate\Support\Facades\Cache::forget('approved_artisans_list');
                \Illuminate\Support\Facades\Cache::forget('approved_artisans_search_list');
                \Illuminate\Support\Facades\Cache::forget('home_top_sellers');
            }
            if ($user->role === 'staff' || $user->getOriginal('role') === 'staff') {
                $ownerIds = array_unique(array_filter([
                    $user->seller_owner_id,
                    $user->getOriginal('seller_owner_id'),
                ]));
                foreach ($ownerIds as $ownerId) {
                    \Illuminate\Support\Facades\Cache::forget("seller_{$ownerId}_staff_count");
                }
            }
            if ($user->wasChanged('banned_at') || $user->trashed()) {
                \Illuminate\Support\Facades\Cache::forget("user_{$user->id}_is_banned");
            }
        };

        static::saved($forgetUserCaches);
        static::deleted(static function ($user) use ($forgetUserCaches): void {
            \Illuminate\Support\Facades\Cache::forget("user_{$user->id}_is_banned");
            $forgetUserCaches($user);
        });
    }
}
