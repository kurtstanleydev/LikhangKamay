<?php

namespace App\Services\Approvals;

use App\Actions\Seller\Orders\ApproveOrderRefund;
use App\Actions\Seller\Orders\ApproveOrderReplacement;
use App\Models\Discount;
use App\Models\Employee;
use App\Models\Order;
use App\Models\OwnerApproval;
use App\Models\Payroll;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Models\Voucher;
use App\Services\AccountingLedgerService;
use App\Services\DiscountService;

class OwnerApprovalDomainExecutor
{
    public function __construct(
        private ?AccountingLedgerService $ledgerService = null
    ) {
        $this->ledgerService ??= app(AccountingLedgerService::class);
    }

    public function executeApproved(OwnerApproval $approval, ?User $reviewer = null): void
    {
        $payload = $approval->changes_payload ?? [];
        $reviewerActor = $reviewer ?? $approval->reviewer ?? $approval->seller;

        match ($approval->domain) {
            OwnerApproval::DOMAIN_STAFF_RATE => $this->approveStaffRate($approval, $payload),
            OwnerApproval::DOMAIN_HR_PAYROLL => $this->approvePayroll($approval),
            OwnerApproval::DOMAIN_PROCUREMENT => $this->approveProcurement($approval),
            OwnerApproval::DOMAIN_DISCOUNT => $this->approveDiscountOrVoucher($approval, $payload),
            OwnerApproval::DOMAIN_PRODUCT_DRAFT => $this->approveProductDraft($approval, $payload),
            OwnerApproval::DOMAIN_REFUND => $this->approveRefundOrReplacement($approval, $payload, $reviewerActor),
            default => null,
        };
    }

    public function executeRejected(OwnerApproval $approval, ?string $reason = null): mixed
    {
        $payload = $approval->changes_payload ?? [];

        switch ($approval->domain) {
            case OwnerApproval::DOMAIN_HR_PAYROLL:
                $payroll = $approval->approvable ?? ($approval->approvable_id ? Payroll::find($approval->approvable_id) : null);
                if ($payroll instanceof Payroll && $payroll->status === 'Pending') {
                    $payroll->update(['status' => 'Rejected', 'rejection_reason' => $reason]);
                }
                return null;

            case OwnerApproval::DOMAIN_PROCUREMENT:
                $stockRequest = $approval->approvable ?? ($approval->approvable_id ? StockRequest::find($approval->approvable_id) : null);
                if ($stockRequest instanceof StockRequest && $stockRequest->status === StockRequest::STATUS_PENDING) {
                    $stockRequest->update(['status' => StockRequest::STATUS_REJECTED, 'rejection_reason' => $reason]);
                }
                return null;

            case OwnerApproval::DOMAIN_DISCOUNT:
                if (in_array($payload['mode'] ?? 'create', ['create'], true)) {
                    $discountIds = $this->collectDiscountIds($approval, $payload);
                    if (!empty($discountIds)) {
                        Discount::where('user_id', $approval->seller_id)
                            ->whereIn('id', $discountIds)
                            ->get()
                            ->each->update(['is_active' => false]);
                    }
                }
                return null;

            case OwnerApproval::DOMAIN_REFUND:
                $order = $approval->approvable ?? ($approval->approvable_id ? Order::find($approval->approvable_id) : null);
                if ($order instanceof Order && $order->status === 'Refund/Return') {
                    $order->update(['status' => 'Completed']);
                    return $order;
                }
                return null;

            default:
                return null;
        }
    }

    private function approveStaffRate(OwnerApproval $approval, array $payload): void
    {
        $employeeId = $approval->approvable_id ?? ($payload['employee_id'] ?? null);
        $newRate = $payload['new_rate'] ?? null;
        if (!$employeeId || $newRate === null) {
            return;
        }

        $employee = $approval->approvable instanceof Employee
            ? $approval->approvable
            : Employee::where('id', $employeeId)->where('user_id', $approval->seller_id)->first();

        $employee?->update(['salary' => $newRate]);
    }

    private function approvePayroll(OwnerApproval $approval): void
    {
        $payroll = $approval->approvable ?? ($approval->approvable_id ? Payroll::find($approval->approvable_id) : null);

        if ($payroll instanceof Payroll) {
            if ($payroll->status !== 'Pending') {
                throw new \RuntimeException('Payroll request is not pending approval.');
            }

            /** @var User|null $lockedSeller */
            $lockedSeller = User::where('id', $approval->seller_id)->lockForUpdate()->first();
            if (!$lockedSeller) {
                throw new \RuntimeException('Seller owner not found during payroll approval.');
            }

            $currentBalance = $this->ledgerService->buildFinancialSnapshot($lockedSeller)['balance'];
            if (round($currentBalance, 2) < round((float) $payroll->total_amount, 2)) {
                throw new \RuntimeException('Insufficient funds. Cannot release payroll of PHP ' . number_format((float) $payroll->total_amount, 2));
            }

            Payroll::where('id', $payroll->id)->update(['status' => 'Paid']);
            $payroll->resolveActiveRevisions();
        } elseif ($payroll instanceof PayrollRun) {
            $payroll->update(['status' => 'approved']);
        }
    }

    private function approveProcurement(OwnerApproval $approval): void
    {
        $stockRequest = $approval->approvable ?? ($approval->approvable_id ? StockRequest::find($approval->approvable_id) : null);
        if (!$stockRequest instanceof StockRequest) {
            return;
        }

        if ($stockRequest->status !== StockRequest::STATUS_PENDING) {
            throw new \RuntimeException('Stock request is not pending approval.');
        }

        /** @var User|null $lockedSeller */
        $lockedSeller = User::where('id', $approval->seller_id)->lockForUpdate()->first();
        if ($lockedSeller) {
            $currentBalance = $this->ledgerService->buildFinancialSnapshot($lockedSeller)['balance'];
            if (round($currentBalance, 2) < round((float) $stockRequest->total_cost, 2)) {
                throw new \RuntimeException('Insufficient funds. Cannot release PHP ' . number_format((float) $stockRequest->total_cost, 2));
            }
        }

        StockRequest::where('id', $stockRequest->id)->update(['status' => StockRequest::STATUS_ACCOUNTING_APPROVED]);
        $stockRequest->resolveActiveRevisions();
    }

    private function approveDiscountOrVoucher(OwnerApproval $approval, array $payload): void
    {
        $affectedProductIds = [];

        if ($approval->approvable_id && $approval->approvable instanceof Voucher) {
            $this->activateVoucher($approval, $approval->approvable);
        } elseif (!empty($payload['voucher_id'])) {
            $voucher = Voucher::where('id', $payload['voucher_id'])->where('shop_id', $approval->seller_id)->first();
            if ($voucher) {
                $this->activateVoucher($approval, $voucher);
            }
        } elseif (($payload['mode'] ?? null) === 'update' && ($approval->approvable instanceof Discount || !empty($payload['discount_id']))) {
            $discount = $approval->approvable instanceof Discount
                ? $approval->approvable
                : Discount::where('id', $payload['discount_id'])->where('user_id', $approval->seller_id)->first();
            if ($discount && !empty($payload['pending_update']) && is_array($payload['pending_update'])) {
                app(DiscountService::class)->updateDiscount($discount, $payload['pending_update']);
                $affectedProductIds = $discount->products()->pluck('products.id')->all();
            }
        } elseif (($payload['mode'] ?? null) === 'deactivate' && ($approval->approvable instanceof Discount || !empty($payload['discount_id']))) {
            $discount = $approval->approvable instanceof Discount
                ? $approval->approvable
                : Discount::where('id', $payload['discount_id'])->where('user_id', $approval->seller_id)->first();
            if ($discount) {
                $affectedProductIds = $discount->products()->pluck('products.id')->all();
                app(DiscountService::class)->deactivateDiscount($discount);
            }
        } else {
            $discountIds = $this->collectDiscountIds($approval, $payload);
            if (!empty($discountIds)) {
                $discounts = Discount::where('user_id', $approval->seller_id)->whereIn('id', $discountIds)->get();
                foreach ($discounts as $discount) {
                    $discount->update(['is_active' => true]);
                    $affectedProductIds = array_merge($affectedProductIds, $discount->products()->pluck('products.id')->all());
                }
            }
        }

        app(DiscountService::class)->clearSellerProductCaches($approval->seller_id, array_values(array_unique($affectedProductIds)));
    }

    private function activateVoucher(OwnerApproval $approval, Voucher $voucher): void
    {
        $seller = $approval->seller ?? User::withTrashed()->find($approval->seller_id);
        if ($seller && !$voucher->is_active && !$seller->canCreateMoreVouchers()) {
            $limit = $seller->getActiveVoucherLimit();
            throw new \RuntimeException("Cannot activate voucher: workshop has reached its active voucher limit ({$limit}).");
        }
        $voucher->update(['is_active' => true]);
    }

    private function approveProductDraft(OwnerApproval $approval, array $payload): void
    {
        $productId = $approval->approvable instanceof Product
            ? $approval->approvable->id
            : ($approval->approvable_id ?? ($payload['product_id'] ?? null));
        if (!$productId) {
            return;
        }

        $product = Product::where('id', $productId)->where('user_id', $approval->seller_id)->lockForUpdate()->first();
        if (!$product) {
            return;
        }

        $updates = [];
        if (isset($payload['proposed_price'])) {
            $updates['price'] = (float) $payload['proposed_price'];
        }
        if (isset($payload['proposed_cost_price'])) {
            $updates['cost_price'] = (float) $payload['proposed_cost_price'];
        }

        $targetStatus = $payload['new_status'] ?? null;
        $action = $payload['action'] ?? ($payload['action_type'] ?? null);
        $isPriceUpdate = in_array($action, ['price_update', 'price_change'], true);
        $preserveActive = ($product->status === 'Active' && ($isPriceUpdate || !isset($payload['new_status'])));

        if ($targetStatus === 'Active') {
            $sellerOwner = $approval->seller ?? User::withTrashed()->find($approval->seller_id);
            $readiness = $product->evaluateActivationReadiness();
            if (!$readiness['canBeActive']) {
                throw new \RuntimeException('Product cannot be published until required cover, gallery (3-5), and 3D assets are complete.');
            }
            if ($product->status !== 'Active' && $sellerOwner && !$sellerOwner->canAddMoreProducts()) {
                throw new \RuntimeException('Workshop active product limit reached.');
            }
            $updates['status'] = 'Active';
        } elseif ($targetStatus) {
            $updates['status'] = $targetStatus;
        }

        if (empty($updates)) {
            return;
        }

        if ($preserveActive) {
            $prevBypass = Product::$bypassReview;
            Product::$bypassReview = true;
            try {
                $product->update($updates);
            } finally {
                Product::$bypassReview = $prevBypass;
            }
        } else {
            $product->update($updates);
        }
    }

    private function approveRefundOrReplacement(OwnerApproval $approval, array $payload, ?User $reviewerActor): void
    {
        $order = $approval->approvable ?? ($approval->approvable_id ? Order::find($approval->approvable_id) : null);
        if (!$order instanceof Order) {
            return;
        }

        if ($order->status !== 'Refund/Return') {
            throw new \RuntimeException('Order return request is no longer pending review.');
        }

        $actionType = $payload['action_type'] ?? 'refund';
        if ($actionType === 'refund') {
            app(ApproveOrderRefund::class)->execute($order, $reviewerActor);
            return;
        }

        $desc = $payload['replacement_description'] ?? 'Replacement approved by shop owner.';
        $seller = $approval->seller ?? User::withTrashed()->find($order->artisan_id);
        app(ApproveOrderReplacement::class)->execute($order, $desc, $reviewerActor, $seller);
    }

    /**
     * @return array<int, int>
     */
    private function collectDiscountIds(OwnerApproval $approval, array $payload): array
    {
        return collect((array) ($payload['discount_ids'] ?? []))
            ->when($approval->approvable instanceof Discount, fn ($c) => $c->push($approval->approvable->id))
            ->when(!empty($payload['discount_id']), fn ($c) => $c->push((int) $payload['discount_id']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
