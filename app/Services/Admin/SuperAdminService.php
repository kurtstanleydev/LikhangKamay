<?php
declare(strict_types=1);
namespace App\Services\Admin;
use App\Mail\CustomDynamicMail;
use App\Models\PlatformActivity;
use App\Models\User;
use App\Notifications\ArtisanReengagementNotification;
use App\Support\ArtisanDocumentReviews;
use App\Support\StructuredAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
class SuperAdminService {
    private const ARTISAN_DOCUMENT_FIELDS = ['business_permit', 'dti_registration', 'valid_id', 'tin_id'];
    public function __construct(protected AdminMetricsService $metrics, protected AdminAnalyticsService $analytics) {}
    public function getDashboardData(): array {
        $cutoff = now()->subDays(30)->toDateTimeString();
        $userAgg = User::query()->selectRaw("
                SUM(CASE WHEN role = 'artisan' THEN 1 ELSE 0 END) as artisan_current,
                SUM(CASE WHEN role = 'artisan' AND created_at <= ? THEN 1 ELSE 0 END) as artisan_previous,
                SUM(CASE WHEN (role = 'buyer' OR role IS NULL) THEN 1 ELSE 0 END) as buyer_current,
                SUM(CASE WHEN (role = 'buyer' OR role IS NULL) AND created_at <= ? THEN 1 ELSE 0 END) as buyer_previous,
                SUM(CASE WHEN role = 'artisan' AND artisan_status = 'pending' THEN 1 ELSE 0 END) as pending_current,
                SUM(CASE WHEN role = 'artisan' AND artisan_status = 'approved' THEN 1 ELSE 0 END) as approved_current,
                SUM(CASE WHEN role = 'artisan' AND artisan_status = 'rejected' THEN 1 ELSE 0 END) as rejected_current
            ", [$cutoff, $cutoff])->first();
        $logAgg = \App\Models\ArtisanStatusLog::query()->where('created_at', '>', $cutoff)->selectRaw("
                SUM(CASE WHEN new_status = 'pending' THEN 1 ELSE 0 END) as pending_arrivals,
                SUM(CASE WHEN previous_status = 'pending' THEN 1 ELSE 0 END) as pending_departures,
                SUM(CASE WHEN new_status = 'approved' THEN 1 ELSE 0 END) as approved_arrivals,
                SUM(CASE WHEN previous_status = 'approved' THEN 1 ELSE 0 END) as approved_departures
            ")->first();
        $buildGrowthMetric = static function (int $current, int $previous): array {
            $growth = 0.0;
            if ($previous > 0) {
                $growth = (($current - $previous) / $previous) * 100;
            } elseif ($current > 0) {
                $growth = 100.0;
            }
            return ['value' => $current, 'growth' => round($growth, 1), 'trend' => $growth > 0 ? 'up' : ($growth < 0 ? 'down' : 'neutral')];
        };
        $artisanCurrent = (int) ($userAgg->artisan_current ?? 0);
        $artisanPrevious = (int) ($userAgg->artisan_previous ?? 0);
        $buyerCurrent = (int) ($userAgg->buyer_current ?? 0);
        $buyerPrevious = (int) ($userAgg->buyer_previous ?? 0);
        $currentPending = (int) ($userAgg->pending_current ?? 0);
        $currentApproved = (int) ($userAgg->approved_current ?? 0);
        $rejectedArtisans = (int) ($userAgg->rejected_current ?? 0);
        $previousPending = max(0, $currentPending - ((int) ($logAgg->pending_arrivals ?? 0) - (int) ($logAgg->pending_departures ?? 0)));
        $previousApproved = max(0, $currentApproved - ((int) ($logAgg->approved_arrivals ?? 0) - (int) ($logAgg->approved_departures ?? 0)));
        $stats = [
            'totalArtisans' => $buildGrowthMetric($artisanCurrent, $artisanPrevious),
            'totalBuyers' => $buildGrowthMetric($buyerCurrent, $buyerPrevious),
            'pendingArtisans' => $buildGrowthMetric($currentPending, $previousPending),
            'approvedArtisans' => $buildGrowthMetric($currentApproved, $previousApproved),
            'rejectedArtisans' => $rejectedArtisans,
        ];
        $recentUsers = User::with('sellerOwner:id,name,shop_name')
            ->orderBy('created_at', 'desc')
            ->limit(15)
            ->get(['id', 'name', 'email', 'role', 'artisan_status', 'created_at', 'shop_name', 'avatar', 'premium_tier', 'seller_owner_id', 'email_verified_at', 'must_change_password', 'staff_module_permissions', 'staff_plan_suspended_at'])
            ->map(function (User $user) {
                [$accountState, $accountStateTone] = $this->resolveAdminAccountState($user);
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role ?? 'buyer',
                    'role_label' => $this->resolveAdminRoleLabel($user),
                    'artisan_status' => $user->artisan_status,
                    'created_at' => $user->created_at->toIso8601String(),
                    'shop_name' => $user->shop_name,
                    'avatar' => $user->avatar,
                    'avatar_url' => $user->avatar_url,
                    'premium_tier' => $user->premium_tier,
                    'account_state' => $accountState,
                    'account_state_tone' => $accountStateTone,
                    'seller_shop_name' => $user->sellerOwner?->shop_name,
                ];
            })->values();
        $activities = PlatformActivity::with('user:id,name,shop_name')->latest()->take(10)->get();
        return ['stats' => $stats, 'recentUsers' => $recentUsers, 'activities' => $activities];
    }
    public function getUserManagerData(Request $request): array {
        $tab = $request->get('tab', 'directory');
        $search = trim((string) $request->get('search', ''));
        $roleFilter = in_array($request->get('role'), ['all', 'artisan', 'supplier', 'buyer', 'super_admin'], true) ? $request->get('role') : 'all';
        $statusFilter = in_array($request->get('status'), ['active', 'suspended', 'pending_artisan'], true) ? $request->get('status') : 'all';
        $verificationFilter = in_array($request->get('verification'), ['verified', 'unverified'], true) ? $request->get('verification') : 'all';
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $query = $this->buildUserQuery($roleFilter, $search, $statusFilter, $verificationFilter, $startDate, $endDate);
        $users = $query->orderBy('created_at', 'desc')->paginate(10)->through(fn($user) => $this->mapAdminPrimaryAccount($user, $search));
        $orphanedStaff = $this->getOrphanedStaff();
        $artisans = $this->getPendingArtisansList();
        return [
            'users' => $users,
            'filters' => ['role' => $roleFilter, 'search' => $search, 'tab' => $tab, 'status' => $statusFilter, 'verification' => $verificationFilter, 'start_date' => $startDate, 'end_date' => $endDate],
            'unlinkedStaffGroup' => ['staff_members' => $orphanedStaff, 'staff_count' => $orphanedStaff->count()],
            'artisans' => $artisans,
        ];
    }
    public function markArtisanDocumentViewed(int|string $id, string $documentKey): array {
        $reviewerId = auth()->id();
        return ArtisanDocumentReviews::mark($id, $documentKey, $reviewerId === null ? null : (int) $reviewerId);
    }
    public function reengageArtisan(User $user): void {
        $replacements = [
            '{user_name}' => $user->name,
            '{shop_name}' => $user->shop_name ?? 'your storefront',
            '{site_name}' => 'LikhangKamay',
            '{action_url}' => route('dashboard'),
        ];
        try {
            $mailer = Mail::to($user->email);
            $mailable = new CustomDynamicMail(
                subjectText: 'We miss your craft on LikhangKamay!',
                headlineText: 'Your artisan shop has been quiet lately',
                bodyText: "Hello {user_name},\n\nWe noticed your shop ({shop_name}) has been inactive recently. Handcrafted lovers and buyers are looking for unique Filipino creations every day on LikhangKamay.\n\nLog in now to restock your listings, post new craft updates, and discover what shoppers are searching for.",
                buttonLabel: 'Open Seller Dashboard',
                buttonUrl: route('dashboard'),
                replacements: $replacements
            );
            if (app()->environment('production') && config('queue.default') !== 'sync') {
                $mailer->queue($mailable);
            } else { $mailer->send($mailable); }
        } catch (\Throwable $e) {
            report($e);
            \Illuminate\Support\Facades\Log::warning('Failed to dispatch artisan re-engagement mail: ' . $e->getMessage());
        }
        Notification::send($user, new ArtisanReengagementNotification());
        PlatformActivity::log(
            'ARTISAN_REENGAGED',
            "Sent 1-click re-engagement email and platform notification to artisan {$user->name} ({$user->email})"
        );
    }
    public function toggleUserStatus(User $user, int $adminId): void {
        $user->banned_at = $user->banned_at ? null : now();
        $user->save();
        if ($user->isArtisan()) {
            \App\Services\CatalogService::clearCatalogDefaultCache();
            Cache::forget("seller_{$user->id}_products");
            Cache::forget("seller_{$user->id}_best_sellers");
            Cache::forget("seller_{$user->id}_stats");
            Cache::forget('catalog_materials');
            Cache::forget('catalog_locations');
            Cache::forget('catalog_categories');
            Cache::forget('home_sponsored_products');
            Cache::forget('home_featured_products_pool');
            Cache::forget('home_top_sellers');
        }
        PlatformActivity::create([
            'user_id' => $adminId,
            'action' => $user->banned_at ? 'suspend_user' : 'reactivate_user',
            'description' => ($user->banned_at ? 'Suspended' : 'Reactivated') . " account: {$user->email} ({$user->name})",
        ]);
    }
    public function checkArtisanSlug(string $slug, int|string|null $excludeId = null): bool {
        return User::where('shop_slug', $slug)->when($excludeId, fn($q) => $q->where('id', '!=', $excludeId))->exists();
    }
    public function getArtisanDetail(int|string $id): array {
        $user = User::whereIn('role', ['artisan', 'supplier'])->findOrFail($id);
        return [
            'id' => $user->id,
            'role' => $user->role,
            'name' => $user->name,
            'email' => $user->email,
            'shop_name' => $user->shop_name,
            'artisan_status' => $user->artisan_status,
            'avatar' => $user->avatar,
            'avatar_url' => $user->avatar_url,
            'created_at' => $user->created_at?->format('M d, Y') ?? 'N/A',
            'setup_completed_at' => $user->setup_completed_at?->format('M d, Y'),
        ];
    }
    public function resolveAdminRoleLabel(User $user): string {
        if ($user->isAdmin()) return 'Admin';
        if ($user->isArtisan()) return 'Artisan';
        if ($user->isSupplier()) return 'Supplier';
        if ($user->isStaff()) return 'Staff';
        return 'Buyer';
    }
    public function resolveAdminAccountState(User $user): array {
        if ($user->banned_at !== null) { return ['Access Suspended', 'danger']; }
        if ($user->isArtisan() || $user->isSupplier()) {
            return match ($user->artisan_status) {
                'approved' => ['Approved', 'success'],
                'rejected' => ['Declined', 'danger'],
                default => ['Pending', 'warning'],
            };
        }
        if ($user->isStaff()) {
            if (!$user->isWorkspaceAccessEnabled()) { return ['Access Suspended', 'danger']; }
            if ($user->must_change_password) { return ['Password Reset Required', 'warning']; }
            return ['Access Active', 'success'];
        }
        return [$user->hasVerifiedEmail() ? 'Verified' : 'Unverified', $user->hasVerifiedEmail() ? 'success' : 'warning'];
    }
    public function mapAdminStaffMember(User $s): array {
        [$sState, $sTone] = $this->resolveAdminAccountState($s);
        return [
            'id' => $s->id,
            'name' => $s->name,
            'email' => $s->email,
            'created_at' => $s->created_at ? $s->created_at->format('M d, Y') : null,
            'employee_name' => $s->employee->name ?? $s->name,
            'employee_linked' => (bool)$s->employee_id,
            'email_verified' => (bool)$s->email_verified_at,
            'requires_password_change' => (bool)$s->must_change_password,
            'workspace_access_enabled' => $s->isWorkspaceAccessEnabled(),
            'account_state' => $sState,
            'account_state_tone' => $sTone,
            'staff_role_preset_key' => $s->staff_role_preset_key,
            'module_permissions' => $s->staff_module_permissions,
            'banned_at' => $s->banned_at ? $s->banned_at->toIso8601String() : null,
        ];
    }
    public function mapAdminPrimaryAccount(User $user, string $search): array {
        [$state, $tone] = $this->resolveAdminAccountState($user);
        $allStaff = $user->staffMembers ?? collect([]);
        $staffMembers = $allStaff;
        $matchedStaffCount = 0;
        if ($search !== '') {
            $matchingStaff = $allStaff->filter(function($s) use ($search) {
                return Str::contains(strtolower((string)$s->name), strtolower($search))
                    || Str::contains(strtolower((string)$s->email), strtolower($search));
            });
            $matchedStaffCount = $matchingStaff->count();
            if ($matchingStaff->isNotEmpty()) { $staffMembers = $matchingStaff; }
        }
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role ?? 'buyer',
            'shop_name' => $user->shop_name,
            'account_state' => $state,
            'account_state_tone' => $tone,
            'created_at' => $user->created_at?->format('M d, Y') ?? 'N/A',
            'avatar' => $user->avatar,
            'avatar_url' => $user->avatar_url,
            'premium_tier' => $user->premium_tier,
            'email_verified' => (bool)$user->email_verified_at,
            'workspace_access_enabled' => $user->isWorkspaceAccessEnabled(),
            'staff_count' => $user->staff_members_count ?? 0,
            'matched_staff_count' => $matchedStaffCount,
            'staff_members' => $staffMembers->map(fn($s) => $this->mapAdminStaffMember($s))->values(),
            'banned_at' => $user->banned_at ? $user->banned_at->toIso8601String() : null,
            'ban_reason' => $user->ban_reason,
            'warning_count' => (int)($user->warning_count ?? 0),
            'warning_reason' => $user->warning_reason,
            'warned_at' => $user->warned_at ? $user->warned_at->toIso8601String() : null,
            'suspended_until' => $user->suspended_until ? $user->suspended_until->toIso8601String() : null,
            'suspension_reason' => $user->suspension_reason,
            'suspended_at' => $user->suspended_at ? $user->suspended_at->toIso8601String() : null,
            'is_suspended' => $user->isSuspended(),
            'is_warned' => $user->isWarned(),
            'is_banned' => $user->isBanned(),
            'days_remaining_suspension' => $user->daysRemainingSuspension(),
            'disciplinary_logs' => rescue(function () use ($user) {
                $logs = $user->relationLoaded('disciplinaryLogs')
                    ? $user->getRelation('disciplinaryLogs')->take(10)
                    : $user->disciplinaryLogs()->with('admin:id,name')->take(10)->get();
                return $logs->map(fn($log) => [
                    'id' => $log->id,
                    'action_type' => $log->action_type,
                    'reason' => $log->reason,
                    'duration_days' => $log->duration_days,
                    'suspended_until' => $log->suspended_until?->format('M d, Y'),
                    'created_at' => $log->created_at?->format('M d, Y h:i A'),
                    'admin_name' => $log->admin?->name ?? 'System Admin',
                ])->values();
            }, collect([])),
        ];
    }
    public function getOrphanedStaff() { return User::where('role', 'staff')->whereNull('seller_owner_id')->with('employee')->get()->map(fn($s) => $this->mapAdminStaffMember($s)); }
    public function getPendingArtisansList() {
        $hasRevisionsTable = \App\Support\SchemaCapabilities::hasTable('revision_requests');
        $pendingUsers = User::whereIn('role', ['artisan', 'supplier'])
            ->where('artisan_status', 'pending')->whereNotNull('setup_completed_at')->when($hasRevisionsTable, fn ($q) => $q->with('latestRevision.reviewer:id,name'))->orderBy('setup_completed_at', 'asc')->get();
        $viewedDocsByUser = ArtisanDocumentReviews::keysForMany($pendingUsers->pluck('id')->all());
        return $pendingUsers->map(function ($user) use ($viewedDocsByUser) {
            $viewedDocs = $viewedDocsByUser[$user->id] ?? [];
            return [
                'id' => $user->id,
                'role' => $user->role,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'avatar_url' => $user->avatar_url,
                'shop_name' => $user->shop_name,
                'phone_number' => $user->phone_number,
                'city' => $user->city,
                'barangay' => $user->barangay,
                'address' => rescue(fn() => StructuredAddress::formatPhilippineAddress([
                    'street_address' => $user->street_address,
                    'barangay' => $user->barangay,
                    'city' => $user->city,
                    'region' => $user->region,
                    'postal_code' => $user->zip_code
                ]), $user->street_address ?? 'N/A'),
                'region' => $user->region,
                'business_permit' => \App\Services\StorageUrl::url($user->business_permit),
                'dti_registration' => \App\Services\StorageUrl::url($user->dti_registration),
                'valid_id' => \App\Services\StorageUrl::url($user->valid_id),
                'tin_id' => \App\Services\StorageUrl::url($user->tin_id),
                'kyc_selfie_url' => \App\Services\StorageUrl::url($user->kyc_selfie_path),
                'kyc_liveness_verified_at' => $user->kyc_liveness_verified_at?->toIso8601String(),
                'kyc_verification_meta' => $user->kyc_verification_meta,
                'payout_method' => $user->payout_method,
                'payout_account_name' => $user->payout_account_name,
                'payout_account_number' => $user->payout_account_number,
                'submitted_at' => $user->setup_completed_at?->format('M d, Y h:i A') ?? 'N/A',
                'raw_submitted_at' => $user->setup_completed_at?->toIso8601String(),
                'viewed_documents' => $viewedDocs,
                'viewed_document_keys' => $viewedDocs,
                'revision_review' => $user->formatRevisionReviewForAdmin('artisan_kyc'),
            ];
        });
    }
    public function artisanDocumentReviewSessionKey(int|string $id): string { return ArtisanDocumentReviews::sessionKey($id); }
    public function getViewedArtisanDocumentKeys(int|string $id): array { return ArtisanDocumentReviews::keysFor($id); }
    public function buildUserQuery(string $roleFilter = 'all', string $search = '', string $statusFilter = 'all', string $verificationFilter = 'all', ?string $startDate = null, ?string $endDate = null) {
        $query = User::query()
            ->where(function ($q) {
                $q->whereIn('role', ['artisan', 'supplier', 'buyer', 'super_admin'])->orWhereNull('role');
            })->withCount('staffMembers')->with([
                'staffMembers' => function ($q) {
                    $q->with('employee');
                },
                'disciplinaryLogs' => function ($q) {
                    $q->with('admin:id,name')->latest('created_at');
                },
            ]);
        if ($roleFilter === 'artisan') {
            $query->where('role', 'artisan');
        } elseif ($roleFilter === 'buyer') {
            $query->where(fn($q) => $q->where('role', 'buyer')->orWhereNull('role'));
        } elseif ($roleFilter === 'super_admin') {
            $query->where('role', 'super_admin');
        } elseif ($roleFilter === 'supplier') {
            $query->where('role', 'supplier');
        }
        if ($statusFilter === 'active') {
            $query->whereNull('banned_at');
        } elseif ($statusFilter === 'suspended') {
            $query->whereNotNull('banned_at');
        } elseif ($statusFilter === 'pending_artisan') {
            $query->whereIn('role', ['artisan', 'supplier'])->where('artisan_status', 'pending');
        }
        if ($verificationFilter === 'verified') {
            $query->whereNotNull('email_verified_at');
        } elseif ($verificationFilter === 'unverified') {
            $query->whereNull('email_verified_at');
        }
        if ($startDate) { $query->where('created_at', '>=', $startDate . ' 00:00:00'); }
        if ($endDate) { $query->where('created_at', '<=', $endDate . ' 23:59:59'); }
        if ($search !== '') {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('first_name', $like, "%{$search}%")
                    ->orWhere('last_name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%")
                    ->orWhere('shop_name', $like, "%{$search}%")
                    ->orWhere('phone_number', $like, "%{$search}%")
                    ->orWhereHas('staffMembers', function ($sq) use ($search, $like) {
                        $sq->where('name', $like, "%{$search}%")
                           ->orWhere('first_name', $like, "%{$search}%")
                           ->orWhere('last_name', $like, "%{$search}%")
                           ->orWhere('email', $like, "%{$search}%")
                           ->orWhere('phone_number', $like, "%{$search}%");
                    });
            });
        }
        return $query;
    }
    public function exportInsightsReport(): StreamedResponse {
        $data = $this->analytics->getInsightsData();
        $headers = ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="insights_report.csv"', 'Pragma' => 'no-cache', 'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0', 'Expires' => '0'];
        $callback = function () use ($data) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['PLATFORM OVERVIEW METRICS']);
            fputcsv($file, ['Metric', 'Value']);
            fputcsv($file, ['Total GMV', 'PHP ' . number_format($data['transactions']['currentGmv'] ?? 0, 2)]);
            fputcsv($file, ['GMV Growth Rate', ($data['transactions']['growthRate'] ?? 0) . '%']);
            fputcsv($file, ['Order Completion Rate', ($data['health']['completionRate'] ?? 0) . '%']);
            fputcsv($file, ['Average Order Value (AOV)', 'PHP ' . number_format($data['health']['aov'] ?? 0, 2)]);
            fputcsv($file, ['Review Rate', ($data['health']['reviewRate'] ?? 0) . '%']);
            fputcsv($file, ['Refund Rate', ($data['health']['refundRate'] ?? 0) . '%']);
            fputcsv($file, ['Active Artisans', $data['churn']['active'] ?? 0]);
            fputcsv($file, ['Artisans At Risk', $data['churn']['atRisk'] ?? 0]);
            fputcsv($file, ['Churned Artisans', $data['churn']['churned'] ?? 0]);
            fputcsv($file, []);
            fputcsv($file, ['TRANSACTION VELOCITY (12-MONTH TRENDS)']);
            fputcsv($file, ['Month', 'Orders Count', 'GMV']);
            foreach ($data['transactions']['monthly'] ?? [] as $month) {
                fputcsv($file, [
                    $month['name'],
                    $month['orders'],
                    'PHP ' . number_format($month['gmv'], 2),
                ]);
            }
            fputcsv($file, []);
            fputcsv($file, ['CATEGORY GMV PERFORMANCE']);
            fputcsv($file, ['Category', 'Item Quantity Sold', 'GMV']);
            foreach ($data['categories'] ?? [] as $cat) {
                fputcsv($file, [
                    $cat['category'] ?? $cat['name'] ?? 'Unknown',
                    $cat['value'] ?? $cat['quantity'] ?? 0,
                    'PHP ' . number_format($cat['gmv'] ?? 0, 2),
                ]);
            }
            fputcsv($file, []);
            fputcsv($file, ['TOP PERFORMING ARTISANS']);
            fputcsv($file, ['Rank', 'Artisan Name', 'Shop Name', 'Tier', 'Orders Count', 'Total GMV']);
            foreach ($data['topArtisans'] ?? [] as $idx => $artisan) {
                fputcsv($file, [
                    '#' . ($idx + 1),
                    $artisan['name'],
                    $artisan['shop_name'],
                    $artisan['premium_tier'] ?? 'free',
                    $artisan['orders_count'] ?? 0,
                    'PHP ' . number_format($artisan['total_gmv'] ?? 0, 2),
                ]);
            }
            fclose($file);
        };
        return response()->stream($callback, 200, $headers);
    }
}
