<?php
namespace App\Policies;
use App\Models\User;
use App\Models\StockRequest;
class StockRequestPolicy {
    public function viewAny(User $user): bool {
        return $user->isSellerOwner()
            || $user->hasStaffCapability('inventory.manage')
            || $user->canEditSellerModule('procurement')
            || $user->canEditSellerModule('accounting')
            || $user->getStaffModuleAccessLevel('procurement') !== null
            || $user->getStaffModuleAccessLevel('accounting') !== null;
    }
    public function view(User $user, StockRequest $stockRequest): bool {
        return $user->getEffectiveSellerId() === $stockRequest->user_id
            && ($user->isSellerOwner()
                || $user->hasStaffCapability('inventory.manage')
                || $user->canEditSellerModule('procurement')
                || $user->canEditSellerModule('accounting')
                || $user->getStaffModuleAccessLevel('procurement') !== null
                || $user->getStaffModuleAccessLevel('accounting') !== null);
    }
    public function manage(User $user, StockRequest $stockRequest): bool {
        return $user->getEffectiveSellerId() === $stockRequest->user_id
            && ($user->isSellerOwner()
                || $user->hasStaffCapability('inventory.manage')
                || $user->canEditSellerModule('procurement'));
    }
    public function approve(User $user, StockRequest $stockRequest): bool {
        return $user->getEffectiveSellerId() === $stockRequest->user_id
            && ($user->isSellerOwner()
                || $user->canEditSellerModule('accounting'));
    }
    public function reject(User $user, StockRequest $stockRequest): bool { return $this->approve($user, $stockRequest); }
    public function create(User $user): bool {
        return $user->isSellerOwner()
            || $user->hasStaffCapability('inventory.manage')
            || $user->canEditSellerModule('procurement');
    }
}
