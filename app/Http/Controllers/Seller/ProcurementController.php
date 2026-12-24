<?php
namespace App\Http\Controllers\Seller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Notifications\AccountingApprovalRequestedNotification;
use App\Models\Supply;
use App\Models\StockRequest;
use App\Models\OwnerApproval;
use App\Models\Order;
use App\Models\Payroll;
use App\Models\Employee;
use App\Services\OwnerApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use App\Services\AccountingLedgerService;
use Carbon\Carbon;
class ProcurementController extends Controller {
    use InteractsWithSellerContext;
    public function __construct(private readonly AccountingLedgerService $accountingLedgerService) {}
    public function index() {
        Gate::authorize('viewAny', StockRequest::class);
        $actor = $this->sellerActor();
        $sellerId = $this->sellerOwnerId();
        try {
            $supplies = Supply::forUser($sellerId)->with('product')->orderBy('category')->orderBy('name')->get();
            $categories = $supplies->pluck('category')->unique()->values();
            $requests = rescue(fn() => StockRequest::with('supply')->where('user_id', $sellerId)->whereNotIn('status', [StockRequest::STATUS_COMPLETED, StockRequest::STATUS_REJECTED])->latest()->get(), collect());
            $finances = rescue(fn() => $this->accountingLedgerService->getProcurementFinancialSummary($sellerId, $actor), ['current_funds' => 0, 'available_funds' => 0, 'allocated_funds' => 0, 'pending_funds' => 0]);
            return Inertia::render('Seller/Procurement/Index', [
                'supplies' => $supplies,
                'requests' => $requests,
                'finances' => $finances,
                'totalItems' => $supplies->count(),
                'lowStockItems' => $supplies->filter(fn(Supply $s) => $s->isLowStock())->count(),
                'totalValue' => $supplies->sum(fn($s) => $s->quantity * ($s->unit_cost ?? 0)),
                'categories' => $categories,
                'availableCategories' => Supply::CATEGORIES,
                'availableUnits' => Supply::UNITS,
                'initTab' => request('tab', 'inventory'),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('ProcurementController index error: ' . $e->getMessage(), ['exception' => $e]);
            return Inertia::render('Seller/Procurement/Index', [
                'supplies' => collect(),
                'requests' => collect(),
                'finances' => ['current_funds' => 0, 'available_funds' => 0, 'allocated_funds' => 0, 'pending_funds' => 0],
                'totalItems' => 0,
                'lowStockItems' => 0,
                'totalValue' => 0,
                'categories' => collect(),
                'availableCategories' => Supply::CATEGORIES,
                'availableUnits' => Supply::UNITS,
                'initTab' => request('tab', 'inventory'),
                'load_error' => 'Unable to load inventory data at this moment.',
            ]);
        }
    }
    public function store(Request $request) {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|in:' . implode(',', Supply::CATEGORIES),
            'quantity' => 'required|integer|min:0',
            'unit' => 'required|string|max:20',
            'min_stock' => 'required|integer|min:0',
            'max_stock' => 'nullable|integer|gt:min_stock',
            'unit_cost' => 'nullable|numeric|min:0',
            'supplier' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);
        Supply::create(Supply::filterSchemaCompatibleAttributes([
            'user_id' => $this->sellerOwnerId(),
            'max_stock' => $validated['max_stock'] ?? 500,
            ...$validated,
        ]));
        return back()->with('success', 'Supply item added successfully!');
    }
    public function update(Request $request, Supply $supply) {
        $this->authorizeSellerOwnership($supply->user_id);
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'category' => 'sometimes|string|in:' . implode(',', Supply::CATEGORIES),
            'quantity' => 'sometimes|integer|min:0',
            'unit' => 'sometimes|string|max:20',
            'min_stock' => 'sometimes|integer|min:0',
            'max_stock' => 'nullable|integer|gt:min_stock',
            'unit_cost' => 'nullable|numeric|min:0',
            'supplier' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);
        DB::transaction(function () use ($supply, $validated) {
            $lockedSupply = Supply::where('id', $supply->id)->lockForUpdate()->first();
            $lockedSupply->update(Supply::filterSchemaCompatibleAttributes($validated));
            if ($linkedProduct = $lockedSupply->product) {
                $lockedProduct = \App\Models\Product::where('id', $linkedProduct->id)->lockForUpdate()->first();
                if ($lockedProduct) { $lockedProduct->update(['stock' => $lockedSupply->quantity]); }
            }
        });
        return back()->with('success', 'Supply item updated!');
    }
    public function restock(Request $request, Supply $supply) {
        $this->authorizeSellerOwnership($supply->user_id);
        $validated = $request->validate(['quantity' => 'required|integer|min:1']);
        DB::transaction(function () use ($supply, $validated) {
            $lockedSupply = Supply::where('id', $supply->id)->lockForUpdate()->first();
            $lockedSupply->increment('quantity', $validated['quantity']);
            if ($linkedProduct = $lockedSupply->product) {
                $lockedProduct = \App\Models\Product::where('id', $linkedProduct->id)->lockForUpdate()->first();
                if ($lockedProduct) { $lockedProduct->update(['stock' => $lockedSupply->quantity]); }
            }
        });
        return back()->with('success', "Added {$validated['quantity']} {$supply->unit} to {$supply->name}!");
    }
    public function destroy(Supply $supply) {
        $this->authorizeSellerOwnership($supply->user_id);
        $supply->delete();
        return back()->with('success', 'Supply item removed.');
    }
    public function requestRestock(Request $request, Supply $supply) {
        $this->authorizeSellerOwnership($supply->user_id);
        Gate::authorize('create', StockRequest::class);
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
            'needed_by_date' => 'nullable|date|after_or_equal:today',
            'urgency_level' => 'nullable|string|in:routine,soon,immediate',
            'notes' => 'nullable|string|max:500',
        ]);
        $capacity = $supply->getAvailableCapacity();
        if ($validated['quantity'] > $capacity) {
            return back()->with('error', "Limit Exceeded: Max stock is {$supply->max_stock}. You can only request {$capacity} more items.");
        }
        $totalCost = $validated['quantity'] * ($supply->unit_cost ?? 0);
        $stockRequest = StockRequest::create(StockRequest::filterSchemaCompatibleAttributes([
            'user_id' => $this->sellerOwnerId(),
            'requested_by_user_id' => $this->sellerActor()->id,
            'supply_id' => $supply->id,
            'quantity' => $validated['quantity'],
            'total_cost' => $totalCost,
            'status' => 'pending',
            'needed_by_date' => $validated['needed_by_date'] ?? null,
            'urgency_level' => $validated['urgency_level'] ?? StockRequest::URGENCY_ROUTINE,
            'notes' => $validated['notes'] ?? null,
        ]));
        $requesterName = $this->sellerActor()->name ?: 'A staff member';
        $urgencyLabel = match ($stockRequest->urgency_level) {
            StockRequest::URGENCY_IMMEDIATE => '[URGENT] ',
            StockRequest::URGENCY_SOON => '[High Priority] ',
            default => '',
        };
        $neededDateText = $stockRequest->needed_by_date ? (is_string($stockRequest->needed_by_date) ? date('M d, Y', strtotime($stockRequest->needed_by_date)) : $stockRequest->needed_by_date->format('M d, Y')) : null;
        $neededSuffix = $neededDateText ? " (Needed by {$neededDateText})" : '';
        $message = "{$urgencyLabel}{$requesterName} submitted a stock request for {$supply->name}{$neededSuffix} for accounting approval.";
        $this->accountingRecipientsForSeller()->each(function ($recipient) use ($stockRequest, $message) {
            $recipient->notify(new AccountingApprovalRequestedNotification(
                'New Stock Request',
                $message,
                route('accounting.index'),
                'stock_request',
                $stockRequest->id,
            ));
        });
        $actor = $this->sellerActor();
        $seller = $this->sellerOwner();
        if ($actor->isStaff() || $actor->id !== $seller->id) {
            $approvalService = app(OwnerApprovalService::class);
            $payload = $approvalService->buildProcurementPayload($supply, (int) $validated['quantity']);
            $approvalService->submitRequest(
                $seller,
                $actor,
                OwnerApproval::DOMAIN_PROCUREMENT,
                "Procurement Restock: {$supply->name}",
                "Restock request for {$validated['quantity']}x {$supply->name} (₱" . number_format((float) $totalCost, 2) . ") submitted for owner review.",
                $stockRequest,
                $payload
            );
        }
        return redirect()->route('stock-requests.index')->with('success', 'Restock request submitted to Accounting!');
    }
    public function receiveOrder(Request $request, StockRequest $stockRequest) {
        Gate::authorize('manage', $stockRequest);
        if ($stockRequest->status !== StockRequest::STATUS_ACCOUNTING_APPROVED) { return back()->with('error', 'Funds must be released by Accounting before receiving order.'); }
        DB::transaction(function () use ($stockRequest) {
            $lockedRequest = StockRequest::where('id', $stockRequest->id)->lockForUpdate()->first();
            $supply = $lockedRequest->supply;
            if ($supply) {
                $lockedSupply = Supply::where('id', $supply->id)->lockForUpdate()->first();
                $lockedSupply->increment('quantity', $lockedRequest->quantity);
                if ($linkedProduct = $lockedSupply->product) {
                    $lockedProduct = \App\Models\Product::where('id', $linkedProduct->id)->lockForUpdate()->first();
                    if ($lockedProduct) { $lockedProduct->update(['stock' => $lockedSupply->quantity]); }
                }
            }
            $lockedRequest->update(['status' => StockRequest::STATUS_COMPLETED]);
        });
        return back()->with('success', 'Items received and inventory updated!');
    }
}
