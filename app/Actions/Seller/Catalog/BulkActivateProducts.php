<?php
namespace App\Actions\Seller\Catalog;
use App\Models\Product;
use App\Models\User;
use App\Models\SellerActivityLog;
use App\Services\OwnerApprovalService;
use Illuminate\Support\Facades\DB;
class BulkActivateProducts {
    public function execute(User $seller, array $productIds, User $actor): array {
        $products = Product::query()->where('user_id', $seller->id)->whereIn('id', $productIds)->get();
        if ($products->isEmpty()) { return ['status' => 'error', 'message' => 'No matching products were found.', 'activated' => 0, 'drafted' => 0, 'skipped' => 0]; }
        $approvalService = app(OwnerApprovalService::class);
        $requiresOwnerApproval = $actor->isStaff()
            && !$actor->isStaffManager()
            && ($seller->canManageStaff() || $seller->isPremiumTier())
            && $approvalService->supportsOwnerApprovals();
        $queuedProducts = [];
        $result = DB::transaction(function () use ($seller, $products, $productIds, $actor, $requiresOwnerApproval, &$queuedProducts) {
            $remainingActivationSlots = max(0, $seller->getActiveProductLimit() - $seller->products()->where('status', 'Active')->count());
            $activated = 0;
            $queued = 0;
            $draftedForMissingMedia = 0;
            $skippedForLimit = 0;
            $selectedIds = collect($productIds)->map(fn ($id) => (int) $id)->unique()->values();
            foreach ($selectedIds as $selectedId) {
                $product = $products->firstWhere('id', $selectedId);
                if (!$product || $product->status === 'Active') continue;
                $activationReadiness = $product->evaluateActivationReadiness();
                if (!$activationReadiness['canBeActive']) {
                    $product->update(['status' => 'Draft']);
                    $draftedForMissingMedia++;
                    continue;
                }
                if ($remainingActivationSlots <= 0) {
                    $skippedForLimit++;
                    continue;
                }
                if ($requiresOwnerApproval) {
                    $queuedProducts[] = $product;
                    $remainingActivationSlots--;
                    $queued++;
                    continue;
                }
                $product->update(['status' => 'pending_review', 'rejection_reason' => null]);
                $remainingActivationSlots--;
                $activated++;
            }
            \Illuminate\Support\Facades\Cache::forget("seller_{$seller->id}_products");
            \Illuminate\Support\Facades\Cache::forget("seller_{$seller->id}_best_sellers");
            SellerActivityLog::recordEvent([
                'seller_owner_id' => $seller->id,
                'actor_user_id' => $actor->id,
                'actor_type' => SellerActivityLog::resolveActorType($actor, 'owner'),
                'category' => 'operations',
                'module' => 'products',
                'event_type' => 'product_bulk_status',
                'severity' => $skippedForLimit > 0 || $draftedForMissingMedia > 0 ? 'warning' : 'info',
                'status' => $requiresOwnerApproval ? 'pending' : 'active',
                'title' => $requiresOwnerApproval ? 'Bulk Activation Queued for Review' : 'Bulk Product Activation',
                'summary' => $requiresOwnerApproval
                    ? "{$queued} product(s) submitted to Team Requests for approval."
                    : "{$activated} product(s) were activated.",
                'subject_label' => 'Bulk product update',
                'details' => [
                    'lines' => array_values(array_filter([
                        $activated > 0 ? "Activated {$activated} selected product(s)." : null,
                        $queued > 0 ? "Queued {$queued} selected product(s) for Owner/Manager approval." : null,
                        $draftedForMissingMedia > 0 ? "{$draftedForMissingMedia} product(s) remained Draft due to missing media requirements." : null,
                        $skippedForLimit > 0 ? "{$skippedForLimit} product(s) were skipped because your current plan limit is full." : null,
                    ])),
                ],
                'target_url' => route('products.index'),
                'target_label' => 'Open Products',
            ]);
            return [
                'status' => (($activated === 0 && $queued === 0) && ($draftedForMissingMedia > 0 || $skippedForLimit > 0)) ? 'error' : 'success',
                'activated' => $activated,
                'queued' => $queued,
                'drafted' => $draftedForMissingMedia,
                'skipped' => $skippedForLimit
            ];
        });
        foreach ($queuedProducts as $queuedProduct) {
            $approvalService->queueProductDraftRequest(
                seller: $seller,
                requester: $actor,
                product: $queuedProduct,
                proposed: ['name' => $queuedProduct->name, 'category' => $queuedProduct->category, 'price' => $queuedProduct->price, 'cost_price' => $queuedProduct->cost_price, 'status' => 'Active', 'stock' => $queuedProduct->stock],
                action: 'publish',
                notes: 'Queued via bulk product activation.'
            );
        }
        return $result;
    }
}
