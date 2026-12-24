<?php
namespace App\Http\Controllers\Seller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Services\Audit\AuditLogAggregationService;
use App\Actions\Seller\Audit\ExportAuditLogCsv;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
class AuditLogController extends Controller {
    use InteractsWithSellerContext;
    public function index(Request $request, AuditLogAggregationService $auditService): Response {
        $user = $request->user();
        $seller = $this->sellerOwner();
        $isStaff = $user->id !== $seller->id;
        $sources = $auditService->getAuditSources($seller);
        $entries = collect($sources)
            ->pluck('entries')
            ->flatten(1)
            ->when($isStaff, function ($collection) use ($user) {
                return $collection->filter(function (array $entry) use ($user) {
                    return (isset($entry['actor_id']) && (int)$entry['actor_id'] === (int)$user->id)
                        || (isset($entry['actor_user_id']) && (int)$entry['actor_user_id'] === (int)$user->id)
                        || (isset($entry['user_id']) && (int)$entry['user_id'] === (int)$user->id);
                });
            })->sortByDesc('sort_at')->take(120)->values()->map(fn (array $entry) => collect($entry)->except('sort_at')->all())->all();
        $coverage = collect($sources)->map(function (array $source, string $key) {
            return [
                'key' => $key,
                'label' => $source['label'],
                'available' => $source['available'],
                'count' => $source['count'],
                'note' => $source['available']
                    ? null
                    : 'This source is not fully tracked in the current database state.',
            ];
        })->values()->all();
        return Inertia::render('Seller/Profile/AuditLog', [
            'auditLog' => [
                'summary' => [
                    'total_events' => count($entries),
                    'operations_events' => $isStaff
                        ? collect($entries)->where('category', 'operations')->count()
                        : $sources['operations']['count'],
                    'staff_events' => $isStaff
                        ? collect($entries)->where('category', 'staff')->count()
                        : $sources['staff']['count'],
                    'finance_events' => $isStaff
                        ? collect($entries)->where('category', 'finance')->count()
                        : $sources['payroll']['count'] + $sources['procurement']['count'] + $sources['capital']['count'],
                    'billing_events' => $isStaff
                        ? collect($entries)->where('category', 'billing')->count()
                        : $sources['billing']['count'],
                    'latest_event_at' => $entries[0]['occurred_at'] ?? null,
                    'coverage' => $coverage,
                    'is_staff_view' => $isStaff,
                    'missing_sources' => collect($coverage)->filter(fn (array $source) => !$source['available'])->pluck('label')->values()->all(),
                ],
                'entries' => $entries,
            ],
        ]);
    }
    public function apiData(Request $request, AuditLogAggregationService $auditService) {
        $user = $request->user();
        if ($user && in_array($user->role, ['admin', 'super_admin'])) {
            $activities = \App\Models\PlatformActivity::with('user:id,name,email,role')
                ->latest()
                ->take(100)
                ->get()
                ->map(function ($activity) {
                    $action = strtolower((string) $activity->action);
                    $category = match (true) {
                        str_contains($action, 'payout') => 'Finance',
                        str_contains($action, 'artisan') || str_contains($action, 'user') => 'Directory',
                        str_contains($action, 'flag') || str_contains($action, 'dispute') || str_contains($action, 'moderation') || str_contains($action, 'suspend') || str_contains($action, 'takedown') => 'Safety',
                        str_contains($action, 'setting') || str_contains($action, 'config') || str_contains($action, 'taxonomy') || str_contains($action, 'cache') || str_contains($action, 'branding') => 'Settings',
                        default => 'System',
                    };
                    $severity = match (true) {
                        str_contains($action, 'rejected') || str_contains($action, 'deleted') || str_contains($action, 'suspended') || str_contains($action, 'takedown') => 'danger',
                        str_contains($action, 'flagged') || str_contains($action, 'dispute') || str_contains($action, 'pending') => 'warning',
                        str_contains($action, 'approved') || str_contains($action, 'restored') || str_contains($action, 'disbursed') || str_contains($action, 'resolved') => 'success',
                        default => 'info',
                    };
                    return [
                        'id' => $activity->id,
                        'title' => str_replace('_', ' ', ucwords(strtolower($activity->action))),
                        'description' => $activity->description ?? $activity->details ?? '',
                        'category' => $category,
                        'module' => 'Platform Ops',
                        'severity' => $severity,
                        'status' => 'success',
                        'actor' => $activity->user?->name ?? 'System Admin',
                        'actor_type' => $activity->user?->role ? ucwords(str_replace('_', ' ', $activity->user->role)) : 'Super Admin',
                        'occurred_at' => $activity->created_at?->diffForHumans() ?? 'Just now',
                        'timestamp' => $activity->created_at?->toIso8601String(),
                        'ip_address' => $activity->ip_address ?? '127.0.0.1',
                    ];
                });
            return response()->json(['entries' => $activities]);
        }
        $seller = $this->sellerOwner();
        $isStaff = $user->id !== $seller->id;
        $sources = $auditService->getAuditSources($seller);
        $entries = collect($sources)
            ->pluck('entries')
            ->flatten(1)
            ->when($isStaff, function ($collection) use ($user) {
                return $collection->filter(function (array $entry) use ($user) {
                    return (isset($entry['actor_id']) && (int)$entry['actor_id'] === (int)$user->id)
                        || (isset($entry['actor_user_id']) && (int)$entry['actor_user_id'] === (int)$user->id)
                        || (isset($entry['user_id']) && (int)$entry['user_id'] === (int)$user->id);
                });
            })->sortByDesc('sort_at')->take(100)->values()->map(fn (array $entry) => collect($entry)->except('sort_at')->all())->all();
        return response()->json(['entries' => $entries]);
    }
    public function export(Request $request, AuditLogAggregationService $auditService, ExportAuditLogCsv $exporter): StreamedResponse {
        $seller = $this->sellerOwner();
        return $exporter->execute($seller, $auditService, $request->only(['category', 'module', 'status', 'severity', 'actor_type', 'start_date', 'end_date', 'search']));
    }
}
