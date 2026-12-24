<?php
namespace App\Policies;
use App\Models\User;
use App\Models\Product;
class ProductPolicy {
    public function viewAny(User $user): bool {
        return $user->isSellerOwner()
            || $user->hasStaffCapability('inventory.manage')
            || $user->canEditSellerModule('products')
            || $user->getStaffModuleAccessLevel('products') !== null;
    }
    public function view(User $user, Product $product): bool {
        if ($product->is_b2b_supply && $product->status === 'Active' && $user->isArtisan()) {
            $seller = $user->getEffectiveSeller() ?? $user;
            if ($seller->canAccessSupplyHub()) { return true; }
        }
        return $user->getEffectiveSellerId() === $product->user_id
            && ($user->isSellerOwner()
                || $user->hasStaffCapability('inventory.manage')
                || $user->canEditSellerModule('products')
                || $user->getStaffModuleAccessLevel('products') !== null);
    }
    public function update(User $user, Product $product): bool {
        return $user->getEffectiveSellerId() === $product->user_id
            && ($user->isSellerOwner()
                || $user->hasStaffCapability('inventory.manage')
                || $user->canEditSellerModule('products'));
    }
    public function create(User $user): bool {
        return $user->isSellerOwner()
            || $user->hasStaffCapability('inventory.manage')
            || $user->canEditSellerModule('products');
    }
}
