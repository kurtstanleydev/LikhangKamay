<?php
declare(strict_types=1);
namespace App\Http\Controllers\Seller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Models\Order;
use App\Models\User;
use App\Http\Requests\Seller\UpdateOrderStatusRequest;
use App\Http\Requests\Seller\ApproveReturnRequest;
use App\Http\Requests\Seller\UpdatePaymentStatusRequest;
use App\Actions\Seller\Orders\ListSellerOrders;
use App\Actions\Seller\Orders\ExportOrdersCsv;
use App\Actions\Seller\Orders\UpdateOrderStatus;
use App\Actions\Seller\Orders\ApproveOrderRefund;
use App\Actions\Seller\Orders\ApproveOrderReplacement;
use App\Actions\Seller\Orders\MarkOrderAsPaid;
use App\Services\OrderRoutePreviewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
class SellerOrderController extends Controller {
    use InteractsWithSellerContext;
    public function index(Request $request, ListSellerOrders $listSellerOrders) {
        $sellerId = $this->sellerOwnerId();
        $seller = $this->sellerOwner();
        $result = $listSellerOrders->execute(
            $sellerId,
            $seller,
            $request->only(['search', 'start_date', 'end_date', 'status', 'quick_filter', 'payment_method', 'fulfillment_type', 'flagged'])
        );
        return Inertia::render('Seller/Orders/OrderManager', [
            'orders' => $result['orders'],
            'tabCounts' => $result['tabCounts'],
            'filters' => $request->only(['search', 'start_date', 'end_date', 'status', 'quick_filter', 'payment_method', 'fulfillment_type', 'flagged'])
        ]);
    }
    public function export(ExportOrdersCsv $exportOrdersCsv) {
        $sellerId = $this->sellerOwnerId();
        return $exportOrdersCsv->execute($sellerId);
    }
    public function routePreview(Request $request, string $id, OrderRoutePreviewService $routePreviewService) {
        $order = Order::where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id)->orWhere('order_number', (string) $id);
                } else { $q->where('order_number', (string) $id); }
            })->where('artisan_id', $this->sellerOwnerId())->firstOrFail();
        $seller = $this->sellerOwner();
        $driverLat = $request->filled('driver_lat') ? (float) $request->input('driver_lat') : null;
        $driverLng = $request->filled('driver_lng') ? (float) $request->input('driver_lng') : null;
        $isDelivering = $request->has('is_delivering') ? $request->boolean('is_delivering') : null;
        $preview = $routePreviewService->resolve($order, $seller, $driverLat, $driverLng, $isDelivering);
        return response()->json($preview);
    }
    public function update(UpdateOrderStatusRequest $request, string $id, UpdateOrderStatus $updateOrderStatus) {
        $order = Order::where('order_number', $id)->where('artisan_id', $this->sellerOwnerId())->firstOrFail();
        $proofPath = null;
        if ($request->hasFile('proof_of_delivery')) { $proofPath = $request->file('proof_of_delivery')->store('proofs', 'public'); }
        try {
            $updateOrderStatus->execute(
                $order,
                $request->only(['status', 'tracking_number', 'shipping_notes', 'pickup_pin']),
                $request->user(),
                $proofPath
            );
            return redirect()->back()->with('success', 'Order status updated successfully.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
    public function approveReturn(ApproveReturnRequest $request, string $id, ApproveOrderRefund $approveOrderRefund, ApproveOrderReplacement $approveOrderReplacement) {
        $order = Order::where('order_number', $id)->where('artisan_id', $this->sellerOwnerId())->where('status', 'Refund/Return')->firstOrFail();
        $user = $request->user();
        $isStaff = $user->isStaff() && !$user->isSellerOwner();
        $requiresOwnerApproval = $isStaff && ($request->action_type === 'refund' || !$user->isStaffManager());
        if ($requiresOwnerApproval) {
            $approvalService = app(\App\Services\OwnerApprovalService::class);
            $sellerOwner = $this->sellerOwner();
            $alreadyPending = \App\Models\OwnerApproval::query()
                ->where('seller_id', $sellerOwner->id)
                ->where('domain', \App\Models\OwnerApproval::DOMAIN_REFUND)
                ->where('approvable_type', Order::class)->where('approvable_id', $order->id)->where('status', \App\Models\OwnerApproval::STATUS_PENDING)->exists();
            if ($alreadyPending) {
                return back()->with('error', "A return approval request is already pending owner review for Order #{$order->order_number}.");
            }
            $actionLabel = $request->action_type === 'refund' ? 'Refund' : 'Replacement';
            $approvalService->submitRequest(
                seller: $sellerOwner,
                requester: $user,
                domain: \App\Models\OwnerApproval::DOMAIN_REFUND,
                title: "Return {$actionLabel}: Order #{$order->order_number}",
                summary: "Staff requested {$actionLabel} for {$order->customer_name} (PHP " . number_format((float) $order->total_amount, 2) . ")",
                approvable: $order,
                payload: $approvalService->buildRefundPayload($order, $request->action_type, $request->replacement_resolution_description)
            );
            return back()->with('success', "Order return {$actionLabel} submitted for executive shop owner approval.");
        }
        if ($request->action_type === 'refund') {
            try {
                $approveOrderRefund->execute($order, $request->user());
                return back()->with('success', 'Return approved and marked as refunded.');
            } catch (\Throwable $e) {
                $message = $e->getMessage() === 'This return request is no longer pending.'
                    ? $e->getMessage()
                    : 'Refund could not be completed right now.';
                return back()->with('error', $message);
            }
        } else {
            try {
                $resolutionDescription = trim((string) $request->replacement_resolution_description);
                $message = $approveOrderReplacement->execute(
                    $order,
                    $resolutionDescription,
                    $request->user(),
                    $this->sellerOwner()
                );
                return back()->with('success', $message);
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
    }
    public function updatePaymentStatus(UpdatePaymentStatusRequest $request, string $id, MarkOrderAsPaid $markOrderAsPaid) {
        try {
            $order = Order::where('order_number', $id)->where('artisan_id', $this->sellerOwnerId())->firstOrFail();
            $markOrderAsPaid->execute($order, $request->user());
            return redirect()->back()->with('success', 'Payment status updated.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
    public function sellerDownloadReceipt(string $id) {
        $order = Order::with([
            'items' => function ($query) {
                $query->select('id', 'order_id', 'product_id', 'product_name', 'variant', 'quantity', 'price', 'product_img', 'is_b2b_supply', 'supply_unit');
            },
            'user:id,name,shop_name,city,tin,tax_business_name',
            'artisan:id,name,shop_name,city,tin,is_vat_registered,tax_business_name',
            'delivery',
        ])
            ->where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id)->orWhere('order_number', (string) $id);
                } else { $q->where('order_number', (string) $id); }
            })->where('artisan_id', $this->sellerOwnerId())->firstOrFail();
        return view('pdf.receipt', ['order' => $order]);
    }
    public function bulkLabels(Request $request) {
        $idsString = $request->query('ids', '');
        if (empty($idsString)) { return back()->with('error', 'No orders selected for printing.'); }
        $ids = explode(',', $idsString);
        $sellerId = $this->sellerOwnerId();
        $orders = Order::where('artisan_id', $sellerId)->whereIn('order_number', $ids)->with(['items.product', 'user', 'delivery'])->get();
        return Inertia::render('Seller/Orders/BulkLabels', [
            'orders' => $orders->map(function ($order) {
                return [
                    'id' => $order->order_number,
                    'customer' => $order->customer_name,
                    'address' => $order->shipping_address,
                    'phone' => $order->shipping_contact_phone,
                    'items' => $order->items->map(fn($i) => ['name' => $i->product?->name ?? $i->product_name ?? 'Item', 'qty' => $i->quantity]),
                    'shipping_method' => $order->shipping_method,
                    'notes' => $order->shipping_notes,
                ];
            })
        ]);
    }
}
