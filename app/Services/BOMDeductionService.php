<?php
namespace App\Services;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerActivityLog;
use App\Models\StockRequest;
use App\Models\Supply;
class BOMDeductionService {
    public function deductForOrder(Order $order, ?int $actorUserId = null): void {
        $resolvedActorId = $actorUserId ?: ($order->pos_processed_by_user_id ?: $order->artisan_id);
        $alreadyDeducted = SellerActivityLog::where('seller_owner_id', $order->artisan_id)->where('module', 'procurement')->where('event_type', 'bom_materials_deducted')->where('subject_id', $order->id)->exists();
        if ($alreadyDeducted) { return; }
        $order->loadMissing(['items.product.recipes.supply.product']);
        $deductions = [];
        foreach ($order->items as $item) {
            $product = $item->product ?: Product::with('recipes.supply.product')->find($item->product_id);
            if (!$product || $product->production_method !== 'manufactured') { continue; }
            foreach ($product->recipes as $recipe) {
                if (!$recipe->supply_id) { continue; }
                $totalRequired = (float) $recipe->quantity_required * (int) $item->quantity;
                if ($totalRequired <= 0) { continue; }
                $supplyId = (int) $recipe->supply_id;
                if (!isset($deductions[$supplyId])) {
                    $deductions[$supplyId] = [
                        'supply_id' => $supplyId,
                        'required' => 0.0,
                        'product_names' => [],
                    ];
                }
                $deductions[$supplyId]['required'] += $totalRequired;
                $deductions[$supplyId]['product_names'][] = $product->name;
            }
        }
        if (empty($deductions)) { return; }
        $supplyIds = array_keys($deductions);
        sort($supplyIds);
        $lockedSupplies = Supply::query()->with('product')->whereIn('id', $supplyIds)->lockForUpdate()->get()->keyBy('id');
        foreach ($deductions as $supplyId => $data) {
            $supply = $lockedSupplies->get($supplyId);
            if (!$supply) {
                throw new \Exception("Required supply (ID: {$supplyId}) not found for BOM deduction.");
            }
            if ($supply->quantity < $data['required']) {
                throw new \Exception("Insufficient supply: {$supply->name}. Needed {$data['required']} {$supply->unit}, but only {$supply->quantity} available.");
            }
        }
        $activeRequestSupplyIds = array_flip(
            StockRequest::whereIn('supply_id', $supplyIds)->whereIn('status', [StockRequest::STATUS_PENDING, StockRequest::STATUS_ACCOUNTING_APPROVED, StockRequest::STATUS_ORDERED])->pluck('supply_id')->all()
        );
        foreach ($deductions as $supplyId => $data) {
            $supply = $lockedSupplies->get($supplyId);
            $required = $data['required'];
            $supply->quantity = max(0, $supply->quantity - (int) ceil($required));
            $supply->save();
            if ($supply->product) { $supply->product->update(['stock' => $supply->quantity]); }
            if ($supply->quantity <= $supply->min_stock) {
                if (!isset($activeRequestSupplyIds[$supply->id])) {
                    $suggestedQty = max(1, ($supply->max_stock ?? ($supply->min_stock * 2)) - $supply->quantity);
                    StockRequest::create([
                        'user_id' => $supply->user_id,
                        'requested_by_user_id' => $resolvedActorId,
                        'supply_id' => $supply->id,
                        'quantity' => $suggestedQty,
                        'total_cost' => round($suggestedQty * (float) ($supply->unit_cost ?? 0), 2),
                        'status' => StockRequest::STATUS_PENDING,
                    ]);
                    $activeRequestSupplyIds[$supply->id] = true;
                }
            }
            $productNamesLabel = implode(', ', array_unique($data['product_names']));
            SellerActivityLog::recordEvent([
                'seller_owner_id' => $order->artisan_id,
                'actor_user_id' => $resolvedActorId,
                'actor_type' => 'system',
                'category' => 'inventory',
                'module' => 'procurement',
                'event_type' => 'supply_deducted',
                'severity' => 'info',
                'status' => 'deducted',
                'title' => 'Supply Deducted',
                'summary' => "Deducted {$required} {$supply->unit} of {$supply->name} for order #{$order->order_number}",
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'subject_label' => $order->order_number,
                'details' => ['order_id' => $order->id, 'supply_id' => $supply->id, 'quantity' => $required, 'product_name' => $productNamesLabel],
            ]);
        }
        SellerActivityLog::recordEvent([
            'seller_owner_id' => $order->artisan_id,
            'actor_user_id' => $resolvedActorId,
            'actor_type' => 'system',
            'category' => 'inventory',
            'module' => 'procurement',
            'event_type' => 'bom_materials_deducted',
            'severity' => 'info',
            'status' => 'deducted',
            'title' => 'BOM Materials Deducted',
            'summary' => "Raw materials successfully deducted for order #{$order->order_number}",
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'subject_label' => $order->order_number,
            'details' => ['order_id' => $order->id, 'total_materials_deducted' => count($deductions)],
        ]);
    }
    public function restoreForOrder(Order $order): void {
        $hasDeductionLog = SellerActivityLog::where('seller_owner_id', $order->artisan_id)->where('module', 'procurement')->where('event_type', 'bom_materials_deducted')->where('subject_id', $order->id)->exists();
        $isEligibleStatus = in_array($order->status, ['Processing', 'Shipped', 'Ready for Pickup', 'Cancelled', 'Rejected']);
        if (!$hasDeductionLog && !$isEligibleStatus) { return; }
        $alreadyRestored = SellerActivityLog::where('seller_owner_id', $order->artisan_id)->where('module', 'procurement')->where('event_type', 'bom_materials_restored')->where('subject_id', $order->id)->exists();
        if ($alreadyRestored) { return; }
        $order->loadMissing(['items.product.recipes.supply.product']);
        $toRestore = [];
        foreach ($order->items as $item) {
            $product = $item->product ?: Product::with('recipes.supply.product')->find($item->product_id);
            if (!$product || $product->production_method !== 'manufactured') { continue; }
            foreach ($product->recipes as $recipe) {
                if (!$recipe->supply_id) { continue; }
                $restoreQty = (float) $recipe->quantity_required * (int) $item->quantity;
                if ($restoreQty <= 0) { continue; }
                $supplyId = (int) $recipe->supply_id;
                if (!isset($toRestore[$supplyId])) { $toRestore[$supplyId] = 0.0; }
                $toRestore[$supplyId] += $restoreQty;
            }
        }
        if (empty($toRestore)) { return; }
        $supplyIds = array_keys($toRestore);
        sort($supplyIds);
        $lockedSupplies = Supply::query()->with('product')->whereIn('id', $supplyIds)->lockForUpdate()->get()->keyBy('id');
        $restoredCount = 0;
        foreach ($toRestore as $supplyId => $restoreQty) {
            $supply = $lockedSupplies->get($supplyId);
            if (!$supply) { continue; }
            $supply->quantity += (int) ceil($restoreQty);
            $supply->save();
            if ($supply->product) { $supply->product->update(['stock' => $supply->quantity]); }
            $restoredCount++;
        }
        SellerActivityLog::recordEvent([
            'seller_owner_id' => $order->artisan_id,
            'actor_user_id' => $order->artisan_id,
            'actor_type' => 'system',
            'category' => 'inventory',
            'module' => 'procurement',
            'event_type' => 'bom_materials_restored',
            'severity' => 'warning',
            'status' => 'restored',
            'title' => 'BOM Materials Restored',
            'summary' => "Raw materials restored following order #{$order->order_number} cancellation/rejection",
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'subject_label' => $order->order_number,
            'details' => ['order_id' => $order->id, 'restored_materials_count' => $restoredCount],
        ]);
    }
}
