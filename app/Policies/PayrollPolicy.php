<?php
namespace App\Policies;
use App\Models\User;
use App\Models\Payroll;
class PayrollPolicy {
    public function view(User $user, Payroll $payroll): bool {
        return $user->getEffectiveSellerId() === $payroll->user_id
            && ($user->isSellerOwner()
                || $user->hasStaffCapability('payroll.view')
                || $user->hasStaffCapability('payroll.manage')
                || $user->canEditSellerModule('accounting')
                || $user->canEditSellerModule('hr'));
    }
    public function manage(User $user, Payroll $payroll): bool {
        return $user->getEffectiveSellerId() === $payroll->user_id
            && ($user->isSellerOwner()
                || $user->hasStaffCapability('payroll.manage')
                || $user->canEditSellerModule('hr'));
    }
    public function approve(User $user, Payroll $payroll): bool {
        return $user->getEffectiveSellerId() === $payroll->user_id
            && ($user->isSellerOwner()
                || $user->canEditSellerModule('accounting'));
    }
    public function reject(User $user, Payroll $payroll): bool { return $this->approve($user, $payroll); }
    public function create(User $user): bool {
        return $user->isSellerOwner()
            || $user->hasStaffCapability('payroll.manage')
            || $user->canEditSellerModule('hr');
    }
}
