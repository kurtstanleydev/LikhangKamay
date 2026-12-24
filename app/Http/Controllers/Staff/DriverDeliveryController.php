<?php
namespace App\Http\Controllers\Staff;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\OrderDelivery;
use App\Services\Logistics\InHouseDispatchService;
use App\Services\StaffAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Services\StorageUrl;
use Inertia\Inertia;
use Inertia\Response;
class DriverDeliveryController extends Controller {
    public function index(Request $request, StaffAttendanceService $attendanceService): Response|RedirectResponse {
        $user = $request->user();
        $seller = $user->getEffectiveSeller();
        if (!$seller) { abort(403, 'Workspace access denied.'); }
        if ($user->isStaff() && !$attendanceService->getOpenSession($user)) { return redirect()->route('staff.dashboard'); }
        $employee = $user->isStaff() ? $user->employee : null;
        $employeeId = $employee?->id ?? ($user->employee_id ?? null);
        $isOwner = $user->isSellerOwner();
        $baseQuery = OrderDelivery::query()->where('provider', OrderDelivery::PROVIDER_IN_HOUSE)->with(['order.items', 'order.user', 'driverEmployee']);
        if (!$isOwner) {
            $baseQuery->where(function ($q) use ($user, $employeeId) {
                $q->where('driver_user_id', $user->id);
                if ($employeeId) { $q->orWhere('driver_employee_id', $employeeId); }
            });
        } else { $baseQuery->whereHas('order', fn($q) => $q->where('artisan_id', $seller->id)); }
        $activeDeliveries = (clone $baseQuery)->whereIn('status', [
                OrderDelivery::STATUS_ASSIGNING_DRIVER,
                OrderDelivery::STATUS_ON_GOING,
                OrderDelivery::STATUS_PICKED_UP,
            ])->latest('dispatched_at')->get()->map(fn(OrderDelivery $d) => $this->transformDelivery($d));
        $completedToday = (clone $baseQuery)
            ->where('status', OrderDelivery::STATUS_COMPLETED)->whereDate('delivered_at', Carbon::today())->latest('delivered_at')->take(20)->get()->map(fn(OrderDelivery $d) => $this->transformDelivery($d));
        $openSession = $user->isStaff() ? $attendanceService->getOpenSession($user) : null;
        $compensationType = $employee?->delivery_compensation_type ?: 'salary';
        $feeRate = (float) ($employee?->delivery_fee_rate ?? 0);
        $todayCompletedCount = $completedToday->count();
        $todayDropEarnings = in_array($compensationType, ['per_delivery', 'hybrid'], true)
            ? round($todayCompletedCount * $feeRate, 2)
            : 0;
        $isVehicleVerified = !empty($employee?->vehicle_plate_number)
            && !empty($employee?->driver_license_number)
            && !empty($employee?->driver_license_photo_path);
        return Inertia::render('Staff/DriverDeliveries', [
            'activeDeliveries' => $activeDeliveries,
            'completedToday' => $completedToday,
            'driverProfile' => [
                'name' => $employee?->name ?: $user->name,
                'vehicle_type' => $employee?->vehicle_type ?: 'Motorcycle',
                'vehicle_plate_number' => $employee?->vehicle_plate_number,
                'driver_license_number' => $employee?->driver_license_number,
                'driver_license_photo_url' => $employee?->driver_license_photo_path ? StorageUrl::url($employee->driver_license_photo_path) : null,
                'is_vehicle_verified' => $isVehicleVerified,
                'compensation_type' => $compensationType,
                'delivery_fee_rate' => $feeRate,
                'today_completed_count' => $todayCompletedCount,
                'today_drop_earnings' => $todayDropEarnings,
                'is_clocked_in' => $isOwner || ($openSession !== null),
                'is_owner_view' => $isOwner,
            ],
            'shopName' => $seller->shop_name ?: $seller->name,
        ]);
    }
    public function complete(Request $request, OrderDelivery $delivery, InHouseDispatchService $dispatchService): RedirectResponse {
        $request->validate([
            'pod_photo' => ['required', 'image', 'max:4096'],
            'pod_notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $dispatchService->completeDelivery(
                $delivery,
                $request->user(),
                $request->file('pod_photo'),
                $request->input('pod_notes')
            );
            return back()->with('success', 'Delivery completed! Proof photo saved.');
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', $e->getMessage());
        }
    }
    public function verifyVehicle(Request $request): RedirectResponse {
        $user = $request->user();
        $employee = $user->isStaff() ? $user->employee : null;
        if (!$employee && $user->employee_id) { $employee = Employee::find($user->employee_id); }
        if (!$employee && $user->isSellerOwner()) { $employee = Employee::where('user_id', $user->id)->first(); }
        if (!$employee) { return back()->with('error', 'Employee record not found for this user account.'); }
        $validated = $request->validate([
            'vehicle_type' => ['required', 'string', 'in:Motorcycle,Bicycle,Sedan,MPV,Van'],
            'vehicle_plate_number' => ['required', 'string', 'max:20'],
            'driver_license_number' => ['required', 'string', 'max:50'],
            'driver_license_photo' => [$employee->driver_license_photo_path ? 'nullable' : 'required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
        ]);
        $photoPath = $employee->driver_license_photo_path;
        if ($request->hasFile('driver_license_photo')) { $photoPath = $request->file('driver_license_photo')->store('driver_licenses', 'public'); }
        $employee->update([
            'vehicle_type' => $validated['vehicle_type'],
            'vehicle_plate_number' => strtoupper(trim($validated['vehicle_plate_number'])),
            'driver_license_number' => strtoupper(trim($validated['driver_license_number'])),
            'driver_license_photo_path' => $photoPath,
        ]);
        return back()->with('success', 'Vehicle and driver license details successfully verified!');
    }
    private function transformDelivery(OrderDelivery $delivery): array {
        $order = $delivery->order;
        return [
            'id' => $delivery->id,
            'order_id' => $order?->id,
            'order_number' => $order?->order_number,
            'status' => $delivery->status,
            'dispatched_at' => $delivery->dispatched_at?->format('M d, Y h:i A'),
            'delivered_at' => $delivery->delivered_at?->format('M d, Y h:i A'),
            'dispatch_notes' => $delivery->dispatch_notes,
            'pod_photo_url' => $delivery->pod_photo_url,
            'pod_notes' => $delivery->pod_notes,
            'customer' => ['name' => $order?->shipping_recipient_name ?: ($order?->user?->name ?: 'Customer'), 'phone' => $order?->shipping_contact_phone],
            'destination' => [
                'address' => $order?->shipping_address ?: 'Store Pickup',
                'street' => $order?->shipping_street_address,
                'barangay' => $order?->shipping_barangay,
                'city' => $order?->shipping_city,
                'region' => $order?->shipping_region,
                'postal_code' => $order?->shipping_postal_code,
                'latitude' => $order?->shipping_latitude,
                'longitude' => $order?->shipping_longitude,
            ],
            'telemetry' => [
                'latitude' => $delivery->current_latitude,
                'longitude' => $delivery->current_longitude,
                'location_updated_at' => $delivery->location_updated_at?->toIso8601String(),
                'heading' => $delivery->heading,
                'speed_kph' => $delivery->speed_kph,
            ],
            'vehicle_type' => $delivery->vehicle_type ?: ($delivery->driverEmployee?->vehicle_type ?: 'Motorcycle'),
            'vehicle_plate_number' => $delivery->vehicle_plate_number ?: ($delivery->driverEmployee?->vehicle_plate_number ?: null),
            'items' => $order?->items?->map(function ($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->product_name ?: ($item->product?->name ?? 'Handcrafted Product'),
                    'quantity' => $item->quantity,
                    'variant' => $item->variant_name,
                    'image' => $item->product_image ?: ($item->product?->images[0] ?? null),
                ];
            })->values()->all() ?? [],
        ];
    }
    public function updateTelemetry(Request $request, int $id): \Illuminate\Http\JsonResponse {
        $validated = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180', 'heading' => 'nullable|integer|between:0,360', 'speed_kph' => 'nullable|numeric|between:0,200']);
        $user = $request->user();
        $delivery = OrderDelivery::with('order')->where('id', $id)->where('provider', OrderDelivery::PROVIDER_IN_HOUSE)->firstOrFail();
        $effectiveSellerId = $user->getEffectiveSellerId();
        $orderArtisanId = $delivery->order?->artisan_id;
        $isOwner = $user->isSellerOwner()
            && $effectiveSellerId !== null
            && $orderArtisanId !== null
            && (int) $orderArtisanId === (int) $effectiveSellerId;
        $isAssignedDriver = ($delivery->driver_user_id && (int) $delivery->driver_user_id === (int) $user->id) ||
            ($user->employee && (int) $delivery->driver_employee_id === (int) $user->employee->id);
        if (!$isOwner && !$isAssignedDriver) { return response()->json(['error' => 'Unauthorized to broadcast telemetry for this delivery.'], 403); }
        if (!in_array($delivery->status, [OrderDelivery::STATUS_ON_GOING, OrderDelivery::STATUS_PICKED_UP], true)) { return response()->json(['error' => 'Telemetry can only be updated for active deliveries.'], 422); }
        $now = now();
        $delivery->update([
            'current_latitude' => $validated['latitude'],
            'current_longitude' => $validated['longitude'],
            'heading' => $validated['heading'] ?? null,
            'speed_kph' => $validated['speed_kph'] ?? null,
            'location_updated_at' => $now,
        ]);
        \Illuminate\Support\Facades\Cache::put("driver_telemetry_{$delivery->id}", [
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'heading' => $validated['heading'] ?? null,
            'speed_kph' => $validated['speed_kph'] ?? null,
            'updated_at' => $now->toIso8601String(),
        ], 300);
        return response()->json([
            'success' => true,
            'telemetry' => [
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'location_updated_at' => $now->toIso8601String(),
            ]
        ]);
    }
    public function getTelemetry(Request $request, int $id): \Illuminate\Http\JsonResponse {
        $user = $request->user();
        $delivery = OrderDelivery::with(['order', 'driverEmployee.loginAccount', 'driverUser'])->findOrFail($id);
        $order = $delivery->order;
        if (!$order) { return response()->json(['error' => 'Order not found.'], 404); }
        $isBuyer = (int) $order->user_id === (int) $user->id;
        $effectiveSellerId = $user->getEffectiveSellerId();
        $isSeller = $effectiveSellerId !== null && (int) $order->artisan_id === (int) $effectiveSellerId;
        $isAssignedDriver = ($delivery->driver_user_id && (int) $delivery->driver_user_id === (int) $user->id) ||
            ($user->employee && (int) $delivery->driver_employee_id === (int) $user->employee->id);
        $isSuperAdmin = in_array($user->role, ['super_admin', 'admin'], true);
        if (!$isBuyer && !$isSeller && !$isAssignedDriver && !$isSuperAdmin) { return response()->json(['error' => 'Unauthorized access to delivery telemetry.'], 403); }
        $driverEmployee = $delivery->driverEmployee;
        $driverUser = $delivery->driverUser;
        $employeeAccount = $driverEmployee?->loginAccount;
        $driverName = $delivery->driver_name
            ?: ($driverEmployee?->name
                ?: ($employeeAccount?->name
                    ?: ($driverUser?->name ?: 'Studio Courier')));
        $driverPhone = $delivery->driver_phone
            ?: ($employeeAccount?->phone_number
                ?: ($employeeAccount?->contact_number
                    ?: ($driverEmployee?->phone_number
                        ?: ($driverUser?->phone_number ?: null))));
        $vehicleType = $delivery->vehicle_type
            ?: ($driverEmployee?->vehicle_type ?: 'Motorcycle');
        $vehiclePlateNumber = $delivery->vehicle_plate_number
            ?: ($driverEmployee?->vehicle_plate_number ?: null);
        $cached = \Illuminate\Support\Facades\Cache::get("driver_telemetry_{$delivery->id}");
        return response()->json([
            'delivery_id' => $delivery->id,
            'order_number' => $order->order_number,
            'status' => $delivery->status,
            'provider' => $delivery->provider,
            'driver_name' => $driverName,
            'driver_phone' => $driverPhone,
            'vehicle_type' => $vehicleType,
            'vehicle_plate_number' => $vehiclePlateNumber,
            'telemetry' => $cached ?: [
                'latitude' => $delivery->current_latitude !== null ? (float) $delivery->current_latitude : null,
                'longitude' => $delivery->current_longitude !== null ? (float) $delivery->current_longitude : null,
                'heading' => $delivery->heading !== null ? (float) $delivery->heading : null,
                'speed_kph' => $delivery->speed_kph !== null ? (float) $delivery->speed_kph : null,
                'updated_at' => $delivery->location_updated_at?->toIso8601String(),
            ]
        ]);
    }
}
