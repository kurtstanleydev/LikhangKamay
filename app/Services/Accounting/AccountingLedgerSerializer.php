<?php

namespace App\Services\Accounting;

use App\Models\Order;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\StockRequest;
use App\Models\User;
use App\Support\SchemaCapabilities;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AccountingLedgerSerializer
{
    public function enrichAndSerialize($items, User $seller, float $currentBalance): array
    {
        $items = collect($items);
        $stockRequestIds = $items->where('type', 'stock_request')->pluck('id');
        $payrollIds = $items->where('type', 'payroll')->pluck('id');
        $orderIds = $items->where('type', 'sale')->pluck('id');
        $payoutIds = $items->where('type', 'payout')->pluck('id');

        $hasRevisionsTable = SchemaCapabilities::hasTable('revision_requests');

        $stockRequestRelations = $hasRevisionsTable
            ? ['supply', 'requester:id,name,role', 'user:id,name,role', 'activeRevision.reviewer:id,name']
            : ['supply', 'requester:id,name,role', 'user:id,name,role'];

        $payrollRelations = $hasRevisionsTable
            ? ['items.employee', 'requester:id,name,role', 'user:id,name,role', 'activeRevision.reviewer:id,name']
            : ['items.employee', 'requester:id,name,role', 'user:id,name,role'];

        $stockRequests = $stockRequestIds->isEmpty()
            ? collect()
            : StockRequest::with($stockRequestRelations)->whereIn('id', $stockRequestIds)->get()->keyBy('id');

        $payrolls = $payrollIds->isEmpty()
            ? collect()
            : Payroll::with($payrollRelations)->whereIn('id', $payrollIds)->get()->keyBy('id');

        $orders = $orderIds->isEmpty()
            ? collect()
            : Order::whereIn('id', $orderIds)->get()->keyBy('id');

        $payouts = $payoutIds->isEmpty()
            ? collect()
            : DB::table('payouts')->whereIn('id', $payoutIds)->get()->keyBy('id');

        return $items->map(function ($item) use ($stockRequests, $payrolls, $orders, $payouts, $seller, $currentBalance) {
            return match ($item->type) {
                'stock_request' => ($m = $stockRequests->get($item->id)) ? $this->serializeStockRequest($m, $currentBalance) : null,
                'payroll' => ($m = $payrolls->get($item->id)) ? $this->serializePayroll($m, $seller, $currentBalance) : null,
                'sale' => ($m = $orders->get($item->id)) ? $this->serializeOrder($m) : null,
                'payout' => ($m = $payouts->get($item->id)) ? $this->serializePayout($m) : null,
                default => null,
            };
        })->filter()->values()->all();
    }

    public function serializeStockRequest(StockRequest $request, float $currentBalance): array
    {
        $request->loadMissing(['supply', 'requester', 'user']);
        $supply = $request->supply;
        $requester = $this->resolveRequester($request);
        $amount = (float) $request->total_cost;

        return [
            'id' => $request->id,
            'type' => 'procurement',
            'status' => $request->status,
            'created_at' => $request->created_at?->toIso8601String(),
            'updated_at' => $request->updated_at?->toIso8601String(),
            'rejection_reason' => $request->rejection_reason,
            'active_revision' => $request->formatActiveRevisionForFrontend(),
            'amount' => $amount,
            'quantity' => (int) $request->quantity,
            'needed_by_date' => $request->needed_by_date
                ? (is_string($request->needed_by_date) ? substr($request->needed_by_date, 0, 10) : $request->needed_by_date->format('Y-m-d'))
                : null,
            'urgency_level' => $request->urgency_level ?? StockRequest::URGENCY_ROUTINE,
            'notes' => $request->notes,
            'requester' => $this->serializeRequester($requester),
            'activity' => $this->buildActivitySummary(
                $request->status,
                $request->created_at?->toIso8601String(),
                null,
                $request->updated_at?->toIso8601String()
            ),
            'supply' => [
                'id' => $supply?->id,
                'name' => $supply?->name,
                'category' => $supply?->category,
                'supplier' => $supply?->supplier,
                'unit' => $supply?->unit,
                'current_stock' => (int) ($supply?->quantity ?? 0),
                'min_stock' => (int) ($supply?->min_stock ?? 0),
                'max_stock' => (int) ($supply?->max_stock ?? 0),
                'available_capacity' => $supply ? (int) $supply->getAvailableCapacity() : 0,
                'unit_cost' => (float) ($supply?->unit_cost ?? 0),
            ],
            'fund_snapshot' => [
                'available_balance' => $currentBalance,
                'remaining_balance' => $currentBalance - $amount,
            ],
        ];
    }

    public function serializePayroll(Payroll $payroll, User $seller, float $currentBalance): array
    {
        $payroll->loadMissing(['items.employee', 'requester', 'user']);
        $workingDays = max((int) ($seller->payroll_working_days ?? 22), 1);
        $requester = $this->resolveRequester($payroll);
        $amount = (float) $payroll->total_amount;

        return [
            'id' => $payroll->id,
            'type' => 'payroll',
            'month' => $payroll->month,
            'status' => $payroll->status,
            'created_at' => $payroll->created_at?->toIso8601String(),
            'updated_at' => $payroll->updated_at?->toIso8601String(),
            'submitted_at' => $payroll->submitted_at?->toIso8601String(),
            'rejection_reason' => $payroll->rejection_reason,
            'active_revision' => $payroll->formatActiveRevisionForFrontend(),
            'employee_count' => (int) $payroll->employee_count,
            'amount' => $amount,
            'requester' => $this->serializeRequester($requester),
            'activity' => $this->buildActivitySummary(
                $payroll->status,
                $payroll->created_at?->toIso8601String(),
                $payroll->submitted_at?->toIso8601String(),
                $payroll->updated_at?->toIso8601String()
            ),
            'fund_snapshot' => [
                'available_balance' => $currentBalance,
                'remaining_balance' => $currentBalance - $amount,
            ],
            'statutory_summary' => [
                'gross_pay' => (float) $payroll->items->sum(fn ($i) => (float) ($i->gross_pay ?? $i->base_salary)),
                'total_deductions' => (float) $payroll->items->sum('deductions'),
                'sss_ee' => (float) $payroll->items->sum('sss_ee'),
                'sss_er' => (float) $payroll->items->sum('sss_er'),
                'philhealth_ee' => (float) $payroll->items->sum('philhealth_ee'),
                'philhealth_er' => (float) $payroll->items->sum('philhealth_er'),
                'pagibig_ee' => (float) $payroll->items->sum('pagibig_ee'),
                'pagibig_er' => (float) $payroll->items->sum('pagibig_er'),
                'withholding_tax' => (float) $payroll->items->sum('withholding_tax'),
                'total_statutory_ee' => (float) ($payroll->items->sum('sss_ee') + $payroll->items->sum('philhealth_ee') + $payroll->items->sum('pagibig_ee')),
                'total_employer_contributions' => (float) ($payroll->items->sum('sss_er') + $payroll->items->sum('philhealth_er') + $payroll->items->sum('pagibig_er')),
            ],
            'line_items' => $payroll->items->map(function (PayrollItem $item) use ($workingDays) {
                $dailyRate = $workingDays > 0 ? ((float) $item->base_salary / $workingDays) : 0;
                $hourlyRate = $dailyRate / 8;
                $statutoryEe = (float) (($item->sss_ee ?? 0) + ($item->philhealth_ee ?? 0) + ($item->pagibig_ee ?? 0) + ($item->withholding_tax ?? 0));
                $absenceDeduction = round((float) $item->absences_days * $dailyRate, 2);
                $undertimeDeduction = round((float) $item->undertime_hours * $hourlyRate, 2);
                $totalDeductions = (float) ($item->deductions ?? ($absenceDeduction + $undertimeDeduction + $statutoryEe));

                return [
                    'id' => $item->id,
                    'employee_name' => $item->employee?->name ?? "Employee #{$item->employee_id}",
                    'base_salary' => (float) $item->base_salary,
                    'days_worked' => (float) $item->days_worked,
                    'absences_days' => (float) $item->absences_days,
                    'absence_deduction' => $absenceDeduction,
                    'undertime_hours' => (float) $item->undertime_hours,
                    'undertime_deduction' => $undertimeDeduction,
                    'overtime_hours' => (float) $item->overtime_hours,
                    'overtime_pay' => (float) $item->overtime_pay,
                    'gross_pay' => (float) ($item->gross_pay ?? $item->base_salary),
                    'taxable_income' => $item->taxable_income !== null ? (float) $item->taxable_income : null,
                    'sss_ee' => (float) ($item->sss_ee ?? 0),
                    'sss_er' => (float) ($item->sss_er ?? 0),
                    'philhealth_ee' => (float) ($item->philhealth_ee ?? 0),
                    'philhealth_er' => (float) ($item->philhealth_er ?? 0),
                    'pagibig_ee' => (float) ($item->pagibig_ee ?? 0),
                    'pagibig_er' => (float) ($item->pagibig_er ?? 0),
                    'withholding_tax' => (float) ($item->withholding_tax ?? 0),
                    'total_statutory_ee' => (float) (($item->sss_ee ?? 0) + ($item->philhealth_ee ?? 0) + ($item->pagibig_ee ?? 0)),
                    'total_employer_contributions' => (float) (($item->sss_er ?? 0) + ($item->philhealth_er ?? 0) + ($item->pagibig_er ?? 0)),
                    'deductions' => $totalDeductions,
                    'net_pay' => (float) $item->net_pay,
                ];
            })->values()->all(),
        ];
    }

    public function serializeOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'type' => 'sale',
            'order_number' => $order->order_number,
            'order_type' => $order->order_type,
            'payment_method' => $order->payment_method,
            'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
            'amount' => (float) $order->seller_net_amount,
            'requester' => [
                'name' => $order->customer_name,
                'role' => 'buyer',
            ],
            'financials' => [
                'gross_sales' => (float) $order->merchandise_subtotal,
                'shipping_fee' => (float) $order->shipping_fee_amount,
                'platform_fee' => (float) $order->platform_commission_amount,
                'convenience_fee' => (float) $order->convenience_fee_amount,
                'net_payout' => (float) $order->seller_net_amount,
                'total_charged' => (float) $order->total_amount,
                'payment_method' => $order->payment_method,
                'order_type' => $order->order_type,
            ],
            'activity' => [
                'requested_at' => $order->created_at?->toIso8601String(),
                'submitted_at' => $order->created_at?->toIso8601String(),
                'last_reviewed_at' => $order->updated_at?->toIso8601String(),
            ],
        ];
    }

    public function serializePayout(object $payout): array
    {
        $createdAtStr = $payout->created_at ? Carbon::parse($payout->created_at)->toIso8601String() : null;
        $updatedAtStr = $payout->updated_at ? Carbon::parse($payout->updated_at)->toIso8601String() : null;

        return [
            'id' => $payout->id,
            'type' => 'payout',
            'status' => $payout->status,
            'created_at' => $createdAtStr,
            'updated_at' => $updatedAtStr,
            'amount' => (float) $payout->amount,
            'requester' => [
                'name' => 'System Admin',
                'role' => 'super_admin',
            ],
            'detail_name' => $payout->payout_method,
            'detail_category' => $payout->reference_number,
            'financials' => [
                'gross_sales' => 0.00,
                'shipping_fee' => 0.00,
                'platform_fee' => 0.00,
                'convenience_fee' => 0.00,
                'net_payout' => -((float) $payout->amount),
                'total_charged' => -((float) $payout->amount),
                'payout_method' => $payout->payout_method,
                'account_name' => $payout->payout_account_name,
                'account_number' => $payout->payout_account_number,
                'reference_number' => $payout->reference_number,
            ],
            'activity' => [
                'requested_at' => $createdAtStr,
                'submitted_at' => $createdAtStr,
                'last_reviewed_at' => $updatedAtStr,
            ],
        ];
    }

    private function resolveRequester(object $record): ?User
    {
        return $record->requester ?? $record->user ?? null;
    }

    private function serializeRequester(?User $requester): ?array
    {
        if (!$requester) {
            return null;
        }

        return [
            'id' => $requester->id,
            'name' => $requester->name,
            'role' => $requester->role,
        ];
    }

    private function buildActivitySummary(?string $status, ?string $createdAt, ?string $submittedAt, ?string $updatedAt): array
    {
        $normalizedStatus = strtolower((string) $status);
        $isResolved = in_array($normalizedStatus, ['paid', 'completed', 'accounting_approved', 'ordered', 'received', 'partially_received', 'rejected'], true);

        return [
            'requested_at' => $createdAt,
            'submitted_at' => $submittedAt,
            'last_reviewed_at' => $isResolved ? $updatedAt : null,
        ];
    }
}
