<?php

namespace App\Services\Approvals;

use App\Models\Discount;
use App\Models\Employee;
use App\Models\Order;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\Supply;
use App\Models\User;
use App\Models\Voucher;
use App\Services\StorageUrl;
use App\Support\HRWorkflowHelper;

class OwnerApprovalPayloadBuilder
{
    public function buildPayrollPayload(Payroll $payroll, User $seller): array
    {
        $serialized = HRWorkflowHelper::serializePayrollRun($payroll->loadMissing([
            'items.employee' => fn ($query) => $query->withTrashed(),
            'requester',
        ]), $seller);

        $lineItems = collect($serialized['line_items'] ?? [])->map(function ($item) {
            return [
                'name' => $item['employee_name'] ?? 'Employee',
                'role' => $item['employee_role'] ?? null,
                'base_salary' => (float) ($item['base_salary'] ?? 0),
                'days_worked' => (float) ($item['days_worked'] ?? 0),
                'undertime' => (float) ($item['undertime_deduction'] ?? 0),
                'deductions' => (float) (($item['absence_deduction'] ?? 0) + ($item['undertime_deduction'] ?? 0) + ($item['total_statutory_ee'] ?? 0) + ($item['withholding_tax'] ?? 0)),
                'overtime_pay' => (float) ($item['overtime_pay'] ?? 0),
                'gross_pay' => (float) ($item['gross_pay'] ?? 0),
                'taxable_income' => (float) ($item['taxable_income'] ?? 0),
                'sss_ee' => (float) ($item['sss_ee'] ?? 0),
                'sss_er' => (float) ($item['sss_er'] ?? 0),
                'philhealth_ee' => (float) ($item['philhealth_ee'] ?? 0),
                'philhealth_er' => (float) ($item['philhealth_er'] ?? 0),
                'pagibig_ee' => (float) ($item['pagibig_ee'] ?? 0),
                'pagibig_er' => (float) ($item['pagibig_er'] ?? 0),
                'withholding_tax' => (float) ($item['withholding_tax'] ?? 0),
                'total_statutory_ee' => (float) ($item['total_statutory_ee'] ?? 0),
                'total_statutory_er' => (float) ($item['total_statutory_er'] ?? 0),
                'net_pay' => (float) ($item['net_pay'] ?? 0),
                'payment_method' => 'Direct Payout',
            ];
        })->values()->all();

        return [
            'period' => $payroll->month,
            'staff_count' => (int) $payroll->employee_count,
            'employee_count' => (int) $payroll->employee_count,
            'total_payout' => (float) $payroll->total_amount,
            'net_total' => (float) $payroll->total_amount,
            'gross_total' => (float) ($serialized['summary']['gross_pay'] ?? $serialized['summary']['base_pay'] ?? $payroll->total_amount),
            'total_deductions' => (float) ($serialized['summary']['deductions'] ?? 0),
            'total_tax' => (float) ($serialized['summary']['withholding_tax'] ?? 0),
            'total_statutory_ee' => (float) ($serialized['summary']['total_statutory_ee'] ?? 0),
            'total_statutory_er' => (float) ($serialized['summary']['total_statutory_er'] ?? 0),
            'total_employer_liability' => (float) ($serialized['summary']['total_statutory_er'] ?? 0),
            'notes' => $payroll->notes,
            'breakdown' => $lineItems,
        ];
    }

    public function buildStaffRatePayload(
        Employee $employee,
        float $newRate,
        ?string $justification = null,
        ?string $effectiveDate = null
    ): array {
        return [
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'position' => $employee->role,
            'compensation_label' => 'Monthly Salary',
            'rate_unit' => 'monthly',
            'old_rate' => (float) $employee->salary,
            'new_rate' => (float) $newRate,
            'effective_date' => $effectiveDate ?? now()->addMonth()->startOfMonth()->toDateString(),
            'justification' => $justification,
        ];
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
        $oldPrice = (float) $product->price;
        $newPrice = isset($proposed['price']) ? (float) $proposed['price'] : $oldPrice;
        $oldCost = (float) ($product->cost_price ?? 0);
        $newCost = isset($proposed['cost_price']) ? (float) $proposed['cost_price'] : $oldCost;
        $marginAmount = max(0, $newPrice - $newCost);
        $marginPercent = $newPrice > 0 ? round(($marginAmount / $newPrice) * 100, 1) : 0.0;

        return [
            'product_id' => $product->id,
            'product_name' => $proposed['name'] ?? $product->name,
            'sku' => $product->sku,
            'category' => $proposed['category'] ?? $product->category,
            'action' => $action,
            'old_status' => $product->status,
            'new_status' => $proposed['status'] ?? $product->status,
            'old_price' => $oldPrice,
            'proposed_price' => $newPrice,
            'price' => $newPrice,
            'old_cost_price' => $oldCost,
            'proposed_cost_price' => $newCost,
            'cost_margin' => 'PHP ' . number_format($newCost, 2) . " ({$marginPercent}% margin)",
            'stock' => (int) ($proposed['stock'] ?? $product->stock),
            'cover_photo_url' => $product->cover_photo_path ? StorageUrl::url($product->cover_photo_path) : null,
            'notes' => $notes,
        ];
    }

    public function buildProcurementPayload(
        Supply $supply,
        int $quantity,
        ?string $notes = null
    ): array {
        $unitCost = (float) $supply->unit_cost;

        return [
            'supply_id' => $supply->id,
            'materials' => $supply->name,
            'sku' => $supply->sku,
            'supplier' => $supply->supplier ?? 'Direct Supplier',
            'quantity' => $quantity,
            'current_stock' => (int) $supply->quantity,
            'min_stock' => (int) $supply->min_stock,
            'unit_cost' => $unitCost,
            'estimated_cost' => $quantity * $unitCost,
            'notes' => $notes,
        ];
    }

    /**
     * @param  array<int, int>  $productIds
     */
    public function buildDiscountPayload(Discount $discount, array $productIds): array
    {
        $products = Product::whereIn('id', $productIds)->get(['id', 'name', 'sku', 'price']);
        $type = $discount->type ?? 'percentage';
        $val = (float) ($discount->value ?? 0);
        $display = $type === 'percentage' ? "{$val}% OFF" : '₱' . number_format($val, 2) . ' OFF';

        $lineItems = $products->map(function ($p) use ($type, $val) {
            $orig = (float) $p->price;
            $disc = $type === 'percentage'
                ? max(0.00, $orig * (1 - ($val / 100)))
                : max(0.00, $orig - $val);

            return [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'original_price' => $orig,
                'discounted_price' => round($disc, 2),
                'savings' => round($orig - $disc, 2),
            ];
        })->values()->all();

        $startAt = $discount->start_at ? (is_string($discount->start_at) ? $discount->start_at : $discount->start_at->toDateString()) : null;
        $endAt = $discount->end_at ? (is_string($discount->end_at) ? $discount->end_at : $discount->end_at->toDateString()) : null;

        return [
            'discount_id' => $discount->id,
            'campaign_name' => $discount->name ?: 'Special Promotion',
            'type' => $type,
            'value' => $val,
            'discount_rate' => $display,
            'discount_display' => $display,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'schedule' => ($startAt && $endAt) ? "{$startAt} to {$endAt}" : 'Immediate / Ongoing',
            'promo_stock' => $discount->promo_stock,
            'products_count' => $products->count(),
            'products' => $lineItems,
            'items' => $lineItems,
        ];
    }

    public function buildVoucherPayload(Voucher $voucher): array
    {
        $type = $voucher->discount_type ?? Voucher::TYPE_PERCENTAGE;
        $val = (float) ($voucher->discount_value ?? 0);
        $display = $type === Voucher::TYPE_PERCENTAGE
            ? "{$val}% OFF"
            : 'PHP ' . number_format($val, 2) . ' OFF';

        $productIds = array_values(array_filter(array_map('intval', (array) ($voucher->applicable_products ?? []))));
        $products = !empty($productIds)
            ? Product::whereIn('id', $productIds)->get(['id', 'name', 'sku', 'price'])
            : collect();

        $lineItems = $products->map(function ($p) use ($type, $val, $voucher) {
            $orig = (float) $p->price;
            $saved = $type === Voucher::TYPE_PERCENTAGE
                ? round($orig * ($val / 100), 2)
                : $val;
            if ($type === Voucher::TYPE_PERCENTAGE && $voucher->max_discount !== null && (float) $voucher->max_discount > 0) {
                $saved = min($saved, (float) $voucher->max_discount);
            }
            $disc = max(0.00, round($orig - $saved, 2));

            return [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'original_price' => $orig,
                'discounted_price' => $disc,
                'savings' => round($orig - $disc, 2),
            ];
        })->values()->all();

        $schedule = ($voucher->starts_at || $voucher->expires_at)
            ? (($voucher->starts_at ? $voucher->starts_at->toDateString() : 'Immediate') . ' to ' . ($voucher->expires_at ? $voucher->expires_at->toDateString() : 'No Expiry'))
            : 'Immediate / Ongoing';

        return [
            'voucher_id' => $voucher->id,
            'voucher_code' => $voucher->code,
            'campaign_name' => "{$voucher->name} ({$voucher->code})",
            'type' => $type,
            'value' => $val,
            'discount_rate' => $display,
            'discount_display' => $display,
            'scope_type' => $voucher->scope_type ?? Voucher::SCOPE_ALL,
            'applicable_category' => $voucher->applicable_category,
            'target_audience' => $voucher->target_audience ?? Voucher::AUDIENCE_ALL,
            'min_spend' => (float) ($voucher->min_spend ?? 0),
            'max_discount' => $voucher->max_discount !== null ? (float) $voucher->max_discount : null,
            'start_at' => $voucher->starts_at?->toDateString(),
            'end_at' => $voucher->expires_at?->toDateString(),
            'schedule' => $schedule,
            'products_count' => $products->count(),
            'products' => $lineItems,
            'items' => $lineItems,
        ];
    }

    public function buildRefundPayload(
        Order $order,
        string $actionType = 'refund',
        ?string $resolutionDescription = null
    ): array {
        $proofUrl = $order->return_proof_image ? StorageUrl::url($order->return_proof_image) : null;

        return [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'customer_name' => $order->customer_name,
            'refund_amount' => (float) $order->total_amount,
            'amount' => (float) $order->total_amount,
            'buyer_claim' => $order->return_reason,
            'proposed_resolution' => $actionType === 'refund' ? 'Full Refund' : 'Replacement Item',
            'action_type' => $actionType,
            'replacement_description' => $resolutionDescription,
            'evidence_photos' => $proofUrl ? [$proofUrl] : [],
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
        ];
    }
}
