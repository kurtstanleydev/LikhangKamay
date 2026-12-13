<?php

namespace App\Services;

use App\Mail\ReturnRequestRejected;
use App\Models\Discount;
use App\Models\Employee;
use App\Models\Order;
use App\Models\OwnerApproval;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\SellerActivityLog;
use App\Models\StockRequest;
use App\Models\Supply;
use App\Models\User;
use App\Models\Voucher;
use App\Notifications\OwnerApprovalDecisionNotification;
use App\Notifications\TeamRequestSubmittedNotification;
use App\Services\Approvals\OwnerApprovalDomainExecutor;
use App\Services\Approvals\OwnerApprovalPayloadBuilder;
use App\Support\RevisionSchemaRegistry;
use App\Support\SchemaCapabilities;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OwnerApprovalService
{
    /** @var array<int, string> */
    public const OWNER_ONLY_DOMAINS = [
        OwnerApproval::DOMAIN_HR_PAYROLL,
        OwnerApproval::DOMAIN_PROCUREMENT,
        OwnerApproval::DOMAIN_STAFF_RATE,
        OwnerApproval::DOMAIN_REFUND,
    ];

    /** @var array<int, string> */
    public const MANAGER_REVIEWABLE_DOMAINS = [
        OwnerApproval::DOMAIN_DISCOUNT,
        OwnerApproval::DOMAIN_PRODUCT_DRAFT,
    ];

    protected OwnerApprovalPayloadBuilder $payloadBuilder;
    protected OwnerApprovalDomainExecutor $domainExecutor;

    public function __construct(
        protected ?AccountingLedgerService $ledgerService = null,
        ?OwnerApprovalPayloadBuilder $payloadBuilder = null,
        ?OwnerApprovalDomainExecutor $domainExecutor = null
    ) {
        $this->ledgerService ??= app(AccountingLedgerService::class);
        $this->payloadBuilder = $payloadBuilder ?? app(OwnerApprovalPayloadBuilder::class);
        $this->domainExecutor = $domainExecutor ?? new OwnerApprovalDomainExecutor($this->ledgerService);
    }

    /**
     * @return array<int, string>
     */
    public function getReviewableDomainsForUser(?User $user): array
    {
        if (!$user || $user->isSellerOwner() || !$user->isStaff()) {
            return array_merge(self::OWNER_ONLY_DOMAINS, self::MANAGER_REVIEWABLE_DOMAINS);
        }

        if ($user->isStaffManager()) {
            return self::MANAGER_REVIEWABLE_DOMAINS;
        }

        return [];
    }

    public function canReviewerActOnDomain(User $reviewer, string $domain): bool
    {
        if ($reviewer->isSellerOwner()) {
            return true;
        }

        if ($reviewer->isStaffManager()) {
            return in_array($domain, self::MANAGER_REVIEWABLE_DOMAINS, true);
        }

        return false;
    }

    public function forgetPendingCountCache(int $sellerId): void
    {
        Cache::forget("seller_{$sellerId}_pending_approvals_count");
        Cache::forget("seller_{$sellerId}_manager_pending_approvals_count");
    }

    public function syncExternalDecision(
        int $sellerId,
        string $domain,
        string $approvableType,
        int $approvableId,
        string $decision,
        User $reviewer,
        ?string $reason = null
    ): int {
        $status = $decision === OwnerApproval::STATUS_REJECTED
            ? OwnerApproval::STATUS_REJECTED
            : OwnerApproval::STATUS_APPROVED;

        $attributes = [
            'status' => $status,
            'reviewer_id' => $reviewer->id,
            'reviewed_at' => now(),
        ];

        if ($status === OwnerApproval::STATUS_REJECTED && $reason !== null) {
            $attributes['rejection_reason'] = $reason;
        }

        $updated = OwnerApproval::query()
            ->where('seller_id', $sellerId)
            ->where('domain', $domain)
            ->where('approvable_type', $approvableType)
            ->where('approvable_id', $approvableId)
            ->where('status', OwnerApproval::STATUS_PENDING)
            ->update($attributes);

        $this->forgetPendingCountCache($sellerId);

        return $updated;
    }

    public function cancelPendingForTarget(
        int $sellerId,
        string $approvableType,
        int $approvableId,
        ?string $domain = null
    ): int {
        if (!$this->supportsOwnerApprovals()) {
            return 0;
        }

        $query = OwnerApproval::query()
            ->where('seller_id', $sellerId)
            ->where('approvable_type', $approvableType)
            ->where('approvable_id', $approvableId)
            ->where('status', OwnerApproval::STATUS_PENDING);

        if ($domain !== null) {
            $query->where('domain', $domain);
        }

        $deleted = $query->delete();
        $this->forgetPendingCountCache($sellerId);

        return $deleted;
    }

    public function submitRequest(
        User $seller,
        User $requester,
        string $domain,
        string $title,
        ?string $summary = null,
        ?Model $approvable = null,
        ?array $payload = null
    ): OwnerApproval {
        $approval = OwnerApproval::create([
            'seller_id' => $seller->id,
            'requester_id' => $requester->id,
            'domain' => $domain,
            'approvable_type' => $approvable ? get_class($approvable) : null,
            'approvable_id' => $approvable?->getKey(),
            'title' => $title,
            'summary' => $summary,
            'changes_payload' => $payload,
            'status' => OwnerApproval::STATUS_PENDING,
        ]);

        SellerActivityLog::recordEvent([
            'seller_owner_id' => $seller->id,
            'actor_user_id' => $requester->id,
            'actor_type' => SellerActivityLog::resolveActorType($requester, 'staff'),
            'category' => 'operations',
            'module' => 'approvals',
            'event_type' => 'approval_requested',
            'severity' => 'info',
            'status' => 'pending',
            'title' => 'Approval Requested',
            'summary' => "{$requester->name} submitted approval request: {$title}",
            'subject_type' => OwnerApproval::class,
            'subject_id' => $approval->id,
            'subject_label' => $title,
            'reference' => 'REQ-' . str_pad((string) $approval->id, 5, '0', STR_PAD_LEFT),
            'details' => [
                'domain' => $domain,
                'summary' => $summary,
            ],
            'target_url' => route('seller.approvals.index', ['status' => 'pending']),
            'target_label' => 'View Approvals',
        ]);

        $this->forgetPendingCountCache($seller->id);
        Cache::forget("user_{$seller->id}_unread_notif_count");
        Cache::forget("user_{$seller->id}_unread_counts");

        if ($seller->id !== $requester->id) {
            rescue(fn () => $seller->notify(new TeamRequestSubmittedNotification($approval, $requester)));
        }

        if (in_array($domain, self::MANAGER_REVIEWABLE_DOMAINS, true)) {
            $managers = $seller->staffMembers()
                ->whereNull('suspended_at')
                ->where('id', '!=', $requester->id)
                ->get()
                ->filter(fn (User $staff) => $staff->isStaffManager() && $staff->isWorkspaceAccessEnabled());

            foreach ($managers as $manager) {
                Cache::forget("user_{$manager->id}_unread_notif_count");
                Cache::forget("user_{$manager->id}_unread_counts");
                rescue(fn () => $manager->notify(new TeamRequestSubmittedNotification($approval, $requester)));
            }
        }

        return $approval;
    }

    public function buildPayrollPayload(Payroll $payroll, User $seller): array
    {
        return $this->payloadBuilder->buildPayrollPayload($payroll, $seller);
    }

    public function buildStaffRatePayload(
        Employee $employee,
        float $newRate,
        ?string $justification = null,
        ?string $effectiveDate = null
    ): array {
        return $this->payloadBuilder->buildStaffRatePayload($employee, $newRate, $justification, $effectiveDate);
    }

    /**
     * @param  array<string, mixed>  $proposed
     */
    public function buildProductDraftPayload(
        Product $product,
        array $proposed,
        string $action = 'publish',
        ?string $notes = null
    ): array {
        return $this->payloadBuilder->buildProductDraftPayload($product, $proposed, $action, $notes);
    }

    /**
     * @param  array<string, mixed>  $proposed
     */
    public function queueProductDraftRequest(
        User $seller,
        User $requester,
        Product $product,
        array $proposed,
        string $action = 'publish',
        ?string $notes = null
    ): OwnerApproval {
        $payload = $this->buildProductDraftPayload($product, $proposed, $action, $notes);
        $title = $action === 'publish'
            ? "Publish Product: {$product->name}"
            : "Price Update: {$product->name}";

        $summary = $action === 'publish'
            ? "Staff requested publishing {$product->name} at PHP " . number_format((float) ($payload['proposed_price'] ?? $product->price), 2) . '.'
            : 'Old Price: PHP ' . number_format((float) $product->price, 2) . ' -> Proposed: PHP ' . number_format((float) ($payload['proposed_price'] ?? $product->price), 2);

        $existingPending = OwnerApproval::query()
            ->where('seller_id', $seller->id)
            ->where('domain', OwnerApproval::DOMAIN_PRODUCT_DRAFT)
            ->where('approvable_type', Product::class)
            ->where('approvable_id', $product->id)
            ->where('status', OwnerApproval::STATUS_PENDING)
            ->first();

        if ($existingPending) {
            $existingPending->update([
                'requester_id' => $requester->id,
                'title' => $title,
                'summary' => $summary,
                'changes_payload' => $payload,
            ]);
            $this->forgetPendingCountCache($seller->id);

            return $existingPending->fresh();
        }

        return $this->submitRequest(
            seller: $seller,
            requester: $requester,
            domain: OwnerApproval::DOMAIN_PRODUCT_DRAFT,
            title: $title,
            summary: $summary,
            approvable: $product,
            payload: $payload
        );
    }

    public function buildProcurementPayload(Supply $supply, int $quantity, ?string $notes = null): array
    {
        return $this->payloadBuilder->buildProcurementPayload($supply, $quantity, $notes);
    }

    /**
     * @param  array<int, int>  $productIds
     */
    public function buildDiscountPayload(Discount $discount, array $productIds): array
    {
        return $this->payloadBuilder->buildDiscountPayload($discount, $productIds);
    }

    public function buildVoucherPayload(Voucher $voucher): array
    {
        return $this->payloadBuilder->buildVoucherPayload($voucher);
    }

    public function buildRefundPayload(
        Order $order,
        string $actionType = 'refund',
        ?string $resolutionDescription = null
    ): array {
        return $this->payloadBuilder->buildRefundPayload($order, $actionType, $resolutionDescription);
    }

    public function approve(OwnerApproval $approval, User $reviewer): bool
    {
        if ($reviewer->id === $approval->requester_id) {
            throw new AuthorizationException('You cannot approve your own submitted request.');
        }

        if (!$this->canReviewerActOnDomain($reviewer, $approval->domain)) {
            throw new AuthorizationException('Only the shop owner can approve this request category.');
        }

        if ($approval->status !== OwnerApproval::STATUS_PENDING) {
            return false;
        }

        return DB::transaction(function () use ($approval, $reviewer) {
            $locked = OwnerApproval::query()->lockForUpdate()->findOrFail($approval->id);
            if ($locked->status !== OwnerApproval::STATUS_PENDING) {
                return false;
            }

            if ($reviewer->id === $locked->requester_id) {
                throw new AuthorizationException('You cannot approve your own submitted request.');
            }

            if (!$this->canReviewerActOnDomain($reviewer, $locked->domain)) {
                throw new AuthorizationException('Only the shop owner can approve this request category.');
            }

            $this->executeApprovedDomainAction($locked, $reviewer);

            $locked->update([
                'status' => OwnerApproval::STATUS_APPROVED,
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            $locked->resolveActiveRevisions();
            $this->forgetPendingCountCache($locked->seller_id);

            SellerActivityLog::recordEvent([
                'seller_owner_id' => $locked->seller_id,
                'actor_user_id' => $reviewer->id,
                'actor_type' => SellerActivityLog::resolveActorType($reviewer, 'owner'),
                'category' => 'operations',
                'module' => 'approvals',
                'event_type' => 'approval_approved',
                'severity' => 'success',
                'status' => 'approved',
                'title' => 'Approval Granted',
                'summary' => "Executive approval granted for: {$locked->title}",
                'subject_type' => OwnerApproval::class,
                'subject_id' => $locked->id,
                'subject_label' => $locked->title,
                'reference' => 'REQ-' . str_pad((string) $locked->id, 5, '0', STR_PAD_LEFT),
                'details' => [
                    'domain' => $locked->domain,
                    'requester_id' => $locked->requester_id,
                ],
                'target_url' => route('seller.approvals.index', ['status' => 'approved']),
                'target_label' => 'View Approvals',
            ]);

            $locked->loadMissing('requester');
            if ($locked->requester && $locked->requester_id !== $reviewer->id) {
                rescue(fn () => $locked->requester->notify(new OwnerApprovalDecisionNotification(
                    approval: $locked,
                    status: OwnerApproval::STATUS_APPROVED,
                    reviewer: $reviewer
                )));
            }

            return true;
        });
    }

    public function reject(OwnerApproval $approval, User $reviewer, ?string $reason = null, array $revisionItems = []): bool
    {
        if (!$this->canReviewerActOnDomain($reviewer, $approval->domain)) {
            throw new AuthorizationException('Only the shop owner can decline this request category.');
        }

        if ($approval->status !== OwnerApproval::STATUS_PENDING) {
            return false;
        }

        $schemaKey = match ($approval->approvable_type) {
            StockRequest::class => 'stock_request',
            Payroll::class => 'payroll',
            default => 'owner_approval',
        };

        $normalizedItems = RevisionSchemaRegistry::normalizeItems($schemaKey, $revisionItems);
        $rawNote = trim(strip_tags((string) $reason));
        $formattedReason = RevisionSchemaRegistry::formatSummaryString($normalizedItems, $rawNote);
        $effectiveReason = $formattedReason !== '' ? $formattedReason : ($rawNote !== '' ? $rawNote : null);
        $refundRejectedOrder = null;

        $result = DB::transaction(function () use ($approval, $reviewer, $effectiveReason, $normalizedItems, $rawNote, $schemaKey, &$refundRejectedOrder) {
            $locked = OwnerApproval::query()->lockForUpdate()->findOrFail($approval->id);
            if ($locked->status !== OwnerApproval::STATUS_PENDING) {
                return false;
            }

            if (!$this->canReviewerActOnDomain($reviewer, $locked->domain)) {
                throw new AuthorizationException('Only the shop owner can decline this request category.');
            }

            $refundRejectedOrder = $this->executeRejectedDomainAction($locked, $effectiveReason);

            $locked->update([
                'status' => OwnerApproval::STATUS_REJECTED,
                'reviewer_id' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => $effectiveReason,
            ]);

            $locked->recordRevision($schemaKey, $normalizedItems, $rawNote, $reviewer->id);

            $approvable = $locked->approvable;
            if ($approvable && method_exists($approvable, 'recordRevision')) {
                $approvable->recordRevision($schemaKey, $normalizedItems, $rawNote, $reviewer->id);
            }

            $this->forgetPendingCountCache($locked->seller_id);

            SellerActivityLog::recordEvent([
                'seller_owner_id' => $locked->seller_id,
                'actor_user_id' => $reviewer->id,
                'actor_type' => SellerActivityLog::resolveActorType($reviewer, 'owner'),
                'category' => 'operations',
                'module' => 'approvals',
                'event_type' => 'approval_declined',
                'severity' => 'warning',
                'status' => 'rejected',
                'title' => 'Approval Declined',
                'summary' => "Executive request declined for: {$locked->title}" . ($effectiveReason ? ": {$effectiveReason}" : ''),
                'subject_type' => OwnerApproval::class,
                'subject_id' => $locked->id,
                'subject_label' => $locked->title,
                'reference' => 'REQ-' . str_pad((string) $locked->id, 5, '0', STR_PAD_LEFT),
                'details' => [
                    'domain' => $locked->domain,
                    'requester_id' => $locked->requester_id,
                    'reason' => $effectiveReason,
                    'flagged_keys' => array_column($normalizedItems, 'key'),
                ],
                'target_url' => route('seller.approvals.index', ['status' => 'rejected']),
                'target_label' => 'View Approvals',
            ]);

            $locked->loadMissing('requester');
            if ($locked->requester && $locked->requester_id !== $reviewer->id) {
                rescue(fn () => $locked->requester->notify(new OwnerApprovalDecisionNotification(
                    approval: $locked,
                    status: OwnerApproval::STATUS_REJECTED,
                    reviewer: $reviewer,
                    reason: $effectiveReason
                )));
            }

            return true;
        });

        if ($result && $refundRejectedOrder instanceof Order) {
            $refundRejectedOrder->loadMissing('user');
            $buyerEmail = $refundRejectedOrder->user?->email;
            if ($buyerEmail) {
                rescue(fn () => Mail::to($buyerEmail)->queue(new ReturnRequestRejected($refundRejectedOrder, $effectiveReason)));
            }
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $approvalIds
     */
    public function batchApprove(User $seller, User $reviewer, array $approvalIds): int
    {
        $approvals = OwnerApproval::query()
            ->where('seller_id', $seller->id)
            ->whereIn('id', $approvalIds)
            ->where('status', OwnerApproval::STATUS_PENDING)
            ->get();

        $count = 0;
        foreach ($approvals as $approval) {
            try {
                if ($this->approve($approval, $reviewer)) {
                    $count++;
                }
            } catch (\Throwable $e) {
                Log::warning("Batch approve failed for approval #{$approval->id}: " . $e->getMessage());
            }
        }

        $this->forgetPendingCountCache($seller->id);

        return $count;
    }

    public function supportsOwnerApprovals(): bool
    {
        return SchemaCapabilities::hasTable('owner_approvals');
    }

    public function getStats(User $seller, ?User $viewer = null): array
    {
        $allowedDomains = $this->getReviewableDomainsForUser($viewer);
        if (!$this->supportsOwnerApprovals() || empty($allowedDomains)) {
            return [
                'pending_count' => 0,
                'owner_only_pending_count' => 0,
                'approved_count' => 0,
                'declined_count' => 0,
                'active_staff_count' => 0,
                'pending_exposure_amount' => 0.0,
                'domain_counts' => [],
            ];
        }

        $activeStaffCount = rescue(fn () => $seller->staffMembers()->count(), 0);
        if ($activeStaffCount === 0) {
            $activeStaffCount = rescue(fn () => Employee::query()
                ->where('user_id', $seller->id)
                ->where('status', 'active')
                ->count(), 0);
        }

        $pendingRows = rescue(fn () => OwnerApproval::query()
            ->where('seller_id', $seller->id)
            ->where('status', OwnerApproval::STATUS_PENDING)
            ->whereIn('domain', $allowedDomains)
            ->get(['id', 'domain', 'changes_payload']), collect());

        $pendingExposure = (float) $pendingRows->sum(function (OwnerApproval $row) {
            $payload = is_array($row->changes_payload) ? $row->changes_payload : [];

            return match ($row->domain) {
                OwnerApproval::DOMAIN_HR_PAYROLL => (float) ($payload['total_payout'] ?? $payload['net_total'] ?? 0),
                OwnerApproval::DOMAIN_PROCUREMENT => (float) ($payload['estimated_cost'] ?? 0),
                OwnerApproval::DOMAIN_REFUND => (float) ($payload['refund_amount'] ?? $payload['amount'] ?? 0),
                default => 0.0,
            };
        });

        $approvedCount = rescue(fn () => OwnerApproval::query()
            ->where('seller_id', $seller->id)
            ->where('status', OwnerApproval::STATUS_APPROVED)
            ->whereIn('domain', $allowedDomains)
            ->where('reviewed_at', '>=', now()->subDays(30))
            ->count(), 0);

        $declinedCount = rescue(fn () => OwnerApproval::query()
            ->where('seller_id', $seller->id)
            ->where('status', OwnerApproval::STATUS_REJECTED)
            ->whereIn('domain', $allowedDomains)
            ->where('reviewed_at', '>=', now()->subDays(30))
            ->count(), 0);

        return [
            'pending_count' => $pendingRows->count(),
            'owner_only_pending_count' => $pendingRows->whereIn('domain', self::OWNER_ONLY_DOMAINS)->count(),
            'approved_count' => $approvedCount,
            'declined_count' => $declinedCount,
            'active_staff_count' => $activeStaffCount,
            'pending_exposure_amount' => round($pendingExposure, 2),
            'domain_counts' => $pendingRows->groupBy('domain')->map->count()->all(),
        ];
    }

    public function getPendingCount(User $seller, ?User $viewer = null): int
    {
        $allowedDomains = $this->getReviewableDomainsForUser($viewer);
        if (!$this->supportsOwnerApprovals() || empty($allowedDomains)) {
            return 0;
        }

        return rescue(fn () => OwnerApproval::query()
            ->where('seller_id', $seller->id)
            ->where('status', OwnerApproval::STATUS_PENDING)
            ->whereIn('domain', $allowedDomains)
            ->count(), 0);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function getPaginatedApprovals(User $seller, array $filters = [], int $perPage = 15, ?User $viewer = null): LengthAwarePaginator
    {
        $allowedDomains = $this->getReviewableDomainsForUser($viewer);
        if (!$this->supportsOwnerApprovals() || empty($allowedDomains)) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
        }

        try {
            $hasRevisionsTable = SchemaCapabilities::hasTable('revision_requests');
            $query = OwnerApproval::query()
                ->with($hasRevisionsTable
                    ? ['requester:id,name,email,role,staff_role_preset_key', 'reviewer:id,name,email,role', 'activeRevision.reviewer']
                    : ['requester:id,name,email,role,staff_role_preset_key', 'reviewer:id,name,email,role'])
                ->where('seller_id', $seller->id)
                ->whereIn('domain', $allowedDomains);

            if (!empty($filters['status'])) {
                if ($filters['status'] === 'reviewed') {
                    $query->whereIn('status', [OwnerApproval::STATUS_APPROVED, OwnerApproval::STATUS_REJECTED]);
                } elseif (in_array($filters['status'], [OwnerApproval::STATUS_PENDING, OwnerApproval::STATUS_APPROVED, OwnerApproval::STATUS_REJECTED], true)) {
                    $query->where('status', $filters['status']);
                }
            }

            if (!empty($filters['domain'])) {
                $query->where('domain', $filters['domain']);
            }

            if (!empty($filters['search'])) {
                $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'like';
                $search = '%' . trim((string) $filters['search']) . '%';
                $query->where(function ($q) use ($search, $like) {
                    $q->where('title', $like, $search)
                        ->orWhere('summary', $like, $search);
                });
            }

            return $query->latest()->paginate($perPage)->withQueryString()->through(function (OwnerApproval $approval) {
                $arr = $approval->toArray();
                $arr['active_revision'] = $approval->formatActiveRevisionForFrontend();
                $arr['authority_scope'] = in_array($approval->domain, self::MANAGER_REVIEWABLE_DOMAINS, true)
                    ? 'manager_or_owner'
                    : 'owner_only';

                return $arr;
            });
        } catch (\Throwable $e) {
            Log::warning('OwnerApprovalService getPaginatedApprovals fallback: ' . $e->getMessage());
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
        }
    }

    protected function executeApprovedDomainAction(OwnerApproval $approval, ?User $reviewer = null): void
    {
        $this->domainExecutor->executeApproved($approval, $reviewer);
    }

    protected function executeRejectedDomainAction(OwnerApproval $approval, ?string $reason = null): mixed
    {
        return $this->domainExecutor->executeRejected($approval, $reason);
    }
}
