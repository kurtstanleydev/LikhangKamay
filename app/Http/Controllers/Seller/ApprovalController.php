<?php
namespace App\Http\Controllers\Seller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Models\OwnerApproval;
use App\Services\OwnerApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
class ApprovalController extends Controller {
    use InteractsWithSellerContext;
    public function index(Request $request, OwnerApprovalService $approvalService): Response {
        $seller = $this->sellerOwner();
        $user = $request->user();
        if (!$seller->canManageStaff() && !$seller->isPremiumTier()) { abort(403, 'Team Requests is available on Premium and Elite plans.'); }
        if ($user->isStaff() && !$user->isStaffManager()) { abort(403, 'Unauthorized access to the approval hub.'); }
        $filters = $request->only(['status', 'domain', 'search']);
        $filters['status'] = $filters['status'] ?? OwnerApproval::STATUS_PENDING;
        $allowedDomains = $approvalService->getReviewableDomainsForUser($user);
        if (!empty($filters['domain']) && !in_array($filters['domain'], $allowedDomains, true)) { $filters['domain'] = ''; }
        try {
            $approvals = $approvalService->getPaginatedApprovals($seller, $filters, 12, $user);
            $stats = $approvalService->getStats($seller, $user);
            return Inertia::render('Seller/Approvals/ApprovalManager', [
                'approvals' => $approvals,
                'stats' => $stats,
                'pendingCount' => $stats['pending_count'],
                'filters' => $filters,
                'isElite' => $seller->isEliteTier(),
                'isPremium' => $seller->isPremiumTier(),
                'isOwnerReviewer' => $user->isSellerOwner(),
                'allowedDomains' => $allowedDomains,
            ]);
        } catch (\Throwable $e) {
            Log::error('ApprovalController index error: ' . $e->getMessage(), ['exception' => $e]);
            $emptyPaginator = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 12);
            $emptyStats = [
                'pending_count' => 0,
                'owner_only_pending_count' => 0,
                'approved_count' => 0,
                'declined_count' => 0,
                'active_staff_count' => 0,
                'pending_exposure_amount' => 0.0,
                'domain_counts' => [],
            ];
            return Inertia::render('Seller/Approvals/ApprovalManager', [
                'approvals' => $emptyPaginator,
                'stats' => $emptyStats,
                'pendingCount' => 0,
                'filters' => $filters,
                'isElite' => $seller->isEliteTier(),
                'isPremium' => $seller->isPremiumTier(),
                'isOwnerReviewer' => $user->isSellerOwner(),
                'allowedDomains' => $allowedDomains,
                'load_error' => 'Unable to load approvals at this moment.',
            ]);
        }
    }
    public function approve(Request $request, OwnerApproval $approval, OwnerApprovalService $approvalService): RedirectResponse {
        $seller = $this->sellerOwner();
        $user = $request->user();
        if (!$seller->canManageStaff() && !$seller->isPremiumTier()) { abort(403, 'Team Requests is available on Premium and Elite plans.'); }
        if ($user->isStaff() && !$user->isStaffManager()) { abort(403, 'Only the shop owner or authorized managers can approve requests.'); }
        if ($approval->seller_id !== $seller->id) { abort(403, 'This approval does not belong to your shop.'); }
        if (!$approvalService->canReviewerActOnDomain($user, $approval->domain)) { abort(403, 'Only the shop owner can approve this request category.'); }
        if ($user->id === $approval->requester_id) { abort(403, 'You cannot approve your own submitted request.'); }
        try {
            $success = $approvalService->approve($approval, $user);
            if ($success) {
                return back()->with('success', "Approved: {$approval->title}");
            }
            return back()->with('error', 'Could not process approval. The item may have already been reviewed.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    public function reject(Request $request, OwnerApproval $approval, OwnerApprovalService $approvalService): RedirectResponse {
        $seller = $this->sellerOwner();
        $user = $request->user();
        if (!$seller->canManageStaff() && !$seller->isPremiumTier()) { abort(403, 'Team Requests is available on Premium and Elite plans.'); }
        if ($user->isStaff() && !$user->isStaffManager()) { abort(403, 'Only the shop owner or authorized managers can decline requests.'); }
        if ($approval->seller_id !== $seller->id) { abort(403, 'This approval does not belong to your shop.'); }
        if (!$approvalService->canReviewerActOnDomain($user, $approval->domain)) { abort(403, 'Only the shop owner can decline this request category.'); }
        if ($user->id === $approval->requester_id) { abort(403, 'You cannot decline your own submitted request.'); }
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'revision_items' => ['nullable', 'array', 'max:20'],
            'revision_items.*.key' => ['required_with:revision_items', 'string', 'max:80'],
            'revision_items.*.label' => ['nullable', 'string', 'max:120'],
            'revision_items.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        $success = $approvalService->reject($approval, $user, $validated['reason'] ?? null, $validated['revision_items'] ?? []);
        if ($success) {
            return back()->with('success', "Declined: {$approval->title}");
        }
        return back()->with('error', 'Could not decline request. The item may have already been reviewed.');
    }
    public function batchApprove(Request $request, OwnerApprovalService $approvalService): RedirectResponse {
        $seller = $this->sellerOwner();
        $user = $request->user();
        if (!$seller->isEliteTier()) { abort(403, 'Batch approvals are exclusively available on the Elite plan.'); }
        if ($user->isStaff() && !$user->isStaffManager()) { abort(403, 'Only the shop owner or authorized managers can batch approve requests.'); }
        $validated = $request->validate([
            'approval_ids' => ['required', 'array', 'min:1'],
            'approval_ids.*' => ['integer', 'exists:owner_approvals,id'],
        ]);
        try {
            $approvedCount = $approvalService->batchApprove($seller, $user, $validated['approval_ids']);
            $totalCount = count($validated['approval_ids']);
            if ($approvedCount === $totalCount) {
                return back()->with('success', "Successfully batch approved {$approvedCount} request(s).");
            } elseif ($approvedCount > 0) {
                return back()->with('success', "Batch approved {$approvedCount} of {$totalCount} request(s). Some items could not be approved due to insufficient funds or conflicting state.");
            }
            return back()->with('error', 'Could not approve the selected requests. Please review available funds or item status.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
