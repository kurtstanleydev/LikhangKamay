<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;

use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Notifications\AccountingApprovalRequestedNotification;
use App\Models\StockRequest;
use App\Models\Supply;
use App\Models\OwnerApproval;
use App\Services\OwnerApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class StockRequestController extends Controller
{
    use InteractsWithSellerContext;

    /**
     * Display the Stock Request Dashboard
     */
    public function index()
    {
        Gate::authorize('viewAny', StockRequest::class);
        $userId = $this->sellerOwnerId();

        $hasRevisionsTable = \App\Support\SchemaCapabilities::hasTable('revision_requests');
        $requests = StockRequest::with($hasRevisionsTable ? ['supply', 'requester:id,name', 'activeRevision.reviewer'] : ['supply', 'requester:id,name'])
            ->where('user_id', $userId)
            ->latest()
            ->get()
            ->map(function (StockRequest $req) {
                $arr = $req->toArray();
                $arr['active_revision'] = $req->formatActiveRevisionForFrontend();

                return $arr;
            });

        return Inertia::render('Seller/StockRequest/Index', [
            'requests' => $requests
        ]);
    }

    /**
     * Store a new stock request (triggered from Inventory)
     * This might be redundant if ProcurementController@requestRestock handles it,
     * but we can move it here for cleaner separation.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'supply_id' => 'required|exists:supplies,id',
            'quantity' => 'required|integer|min:1',
            'needed_by_date' => 'nullable|date|after_or_equal:today',
            'urgency_level' => 'nullable|string|in:routine,soon,immediate',
            'notes' => 'nullable|string|max:500',
        ]);

        $supply = Supply::findOrFail($validated['supply_id']);
        
        // Phase 1: Authentication block
        $this->authorizeSellerOwnership($supply->user_id);
        Gate::authorize('create', StockRequest::class);

        // Phase 2: The Stopper (Max Stock Validation)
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
            'status' => StockRequest::STATUS_PENDING,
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

        return redirect()->route('stock-requests.index')->with('success', 'Stock request created. Waiting for Accounting approval.');
    }

    /**
     * Mark request as Ordered (Purchase Made)
     */
    public function markAsOrdered(Request $request, StockRequest $stockRequest)
    {
        Gate::authorize('manage', $stockRequest);
        
        if ($stockRequest->status !== StockRequest::STATUS_ACCOUNTING_APPROVED) {
            return back()->with('error', 'Funds must be released first.');
        }

        $stockRequest->update(['status' => StockRequest::STATUS_ORDERED]);
        return back()->with('success', 'Request marked as ordered from supplier.');
    }

    /**
     * Receive items into Buffer or directly to Active Inventory
     */
    public function receive(Request $request, StockRequest $stockRequest)
    {
        Gate::authorize('manage', $stockRequest);

        $allowedStatuses = [
            StockRequest::STATUS_ACCOUNTING_APPROVED,
            StockRequest::STATUS_ORDERED,
            StockRequest::STATUS_PARTIALLY_RECEIVED,
            StockRequest::STATUS_RECEIVED,
        ];

        if (!in_array($stockRequest->status, $allowedStatuses, true)) {
            return back()->with('error', 'Only approved or dispatched stock requests can be received.');
        }

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
            'sync_inventory' => 'nullable|boolean',
        ]);
        
        $currentReceived = (int) ($stockRequest->received_quantity ?? 0);
        $remaining = $stockRequest->quantity - $currentReceived;
        if ($validated['quantity'] > $remaining) {
            return back()->with('error', "Cannot receive more than requested remaining ({$remaining}).");
        }

        $syncDirectly = $request->boolean('sync_inventory', false);

        DB::transaction(function () use ($stockRequest, $validated, $syncDirectly) {
            /** @var StockRequest $locked */
            $locked = StockRequest::where('id', $stockRequest->id)->lockForUpdate()->firstOrFail();

            $locked->received_quantity = (int) ($locked->received_quantity ?? 0) + $validated['quantity'];

            if ($syncDirectly) {
                // Immediately increment supply balance
                if ($locked->supply_id) {
                    $supply = Supply::where('id', $locked->supply_id)->lockForUpdate()->first();
                    if ($supply) {
                        $supply->increment('quantity', $validated['quantity']);

                        if ($linkedProduct = $supply->product) {
                            $supply->refresh();
                            $linkedProduct->update(['stock' => (int) $supply->quantity]);
                        }
                    }
                }

                $locked->transferred_quantity = (int) ($locked->transferred_quantity ?? 0) + $validated['quantity'];

                if ($locked->transferred_quantity >= $locked->quantity) {
                    $locked->status = StockRequest::STATUS_COMPLETED;
                } elseif ($locked->received_quantity < $locked->quantity) {
                    $locked->status = StockRequest::STATUS_PARTIALLY_RECEIVED;
                } else {
                    $locked->status = StockRequest::STATUS_RECEIVED;
                }
            } else {
                // Buffer stage
                if ($locked->received_quantity < $locked->quantity) {
                    $locked->status = StockRequest::STATUS_PARTIALLY_RECEIVED;
                } else {
                    $locked->status = StockRequest::STATUS_RECEIVED;
                }
            }

            $locked->save();
        });

        $message = $syncDirectly 
            ? "Received {$validated['quantity']} items and directly synchronized with active inventory."
            : "Received {$validated['quantity']} items into buffer. Ready for transfer.";

        return back()->with('success', $message);
    }

    /**
     * Transfer items from Buffer to Active Inventory
     */
    public function transfer(Request $request, StockRequest $stockRequest)
    {
        Gate::authorize('manage', $stockRequest);

        $validated = $request->validate(['quantity' => 'required|integer|min:1']);
        
        try {
            DB::transaction(function () use ($stockRequest, $validated) {
                /** @var StockRequest $lockedStockRequest */
                $lockedStockRequest = StockRequest::where('id', $stockRequest->id)->lockForUpdate()->firstOrFail();

                // Check buffer availability
                $available = (int) $lockedStockRequest->received_quantity - (int) $lockedStockRequest->transferred_quantity;
                if ($validated['quantity'] > $available) {
                    throw new \DomainException("Cannot transfer more than available in buffer ({$available}).");
                }

                // 1. Update Inventory with lock
                if ($lockedStockRequest->supply_id) {
                    $supply = Supply::where('id', $lockedStockRequest->supply_id)->lockForUpdate()->first();
                    if ($supply) {
                        $supply->increment('quantity', $validated['quantity']);

                        // Sync to linked Product (Track as Supply)
                        if ($linkedProduct = $supply->product) {
                            $supply->refresh();
                            $linkedProduct->update(['stock' => $supply->quantity]);
                        }
                    }
                }

                // 2. Update Transfer Count
                $lockedStockRequest->transferred_quantity += $validated['quantity'];

                // 3. Check for completion (if we transferred up to the requested amount)
                if ($lockedStockRequest->transferred_quantity >= $lockedStockRequest->quantity) {
                    $lockedStockRequest->status = StockRequest::STATUS_COMPLETED;
                }
                
                $lockedStockRequest->save();
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        
        return back()->with('success', "Transferred {$validated['quantity']} items to active inventory.");
    }
}
