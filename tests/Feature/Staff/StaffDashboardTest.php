<?php
namespace Tests\Feature\Staff;
use App\Models\Product;
use App\Models\Review;
use App\Models\StaffAttendanceSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
class StaffDashboardTest extends TestCase {
    use RefreshDatabase;
    public function test_hr_staff_lands_on_hr_hub(): void {
        $owner = $this->createPremiumOwner(['hr' => true]);
        $staff = $this->createStaff($owner, 'hr');
        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Dashboard')
                ->where('hub.variant', 'hr')
                ->where('hub.title', 'HR Hub')
                ->where('hub.visibleModules', function ($modules) {
                    $modules = $modules instanceof Collection ? $modules->all() : $modules;
                    return in_array('hr', $modules, true)
                        && in_array('team_messages', $modules, true)
                        && !in_array('accounting', $modules, true);
                })
            );
    }
    public function test_accounting_staff_lands_on_accounting_hub(): void {
        $owner = $this->createPremiumOwner(['accounting' => true]);
        $staff = $this->createStaff($owner, 'accountant');
        $this->actingAs($staff)
            ->get(route('staff.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Staff/Dashboard')->where('hub.variant', 'accounting')->where('hub.cards.0.routeName', 'accounting.index')
            );
    }
    public function test_procurement_staff_lands_on_procurement_hub(): void {
        $owner = $this->createPremiumOwner(['procurement' => true]);
        $staff = $this->createStaff($owner, 'stock_clerk');
        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Dashboard')
                ->where('hub.variant', 'procurement')
                ->where('hub.cards', function ($cards) {
                    $cards = $cards instanceof Collection ? $cards->all() : $cards;
                    $routeNames = collect($cards)->pluck('routeName')->all();
                    return in_array('procurement.index', $routeNames, true)
                        && in_array('stock-requests.index', $routeNames, true)
                        && in_array('team-messages.index', $routeNames, true);
                })
            );
    }
    public function test_customer_support_staff_lands_on_crm_hub(): void {
        $owner = User::factory()->artisanApproved()->create();
        $buyer = User::factory()->create();
        $product = Product::create(['user_id' => $owner->id, 'sku' => 'CRM-HUB-001', 'name' => 'CRM Hub Product', 'category' => 'Home Decor', 'status' => 'Active', 'price' => 1200, 'stock' => 5, 'lead_time' => 3, 'sold' => 0]);
        Review::create(['user_id' => $buyer->id, 'product_id' => $product->id, 'rating' => 5, 'comment' => 'Needs seller follow-up.', 'seller_reply' => null]);
        $staff = $this->createStaff($owner, 'customer_support');
        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Staff/Dashboard')->where('hub.variant', 'crm')->where('hub.focus', 'Customer Support')->where('hub.stats.2.value', 1)
            );
    }
    public function test_custom_staff_hub_only_surfaces_granted_modules_plus_team_inbox(): void {
        $owner = $this->createPremiumOwner();
        $staff = $this->createStaff($owner, 'custom', ['products' => true, 'analytics' => true]);
        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Dashboard')
                ->where('hub.variant', 'crm')
                ->where('hub.cards', function ($cards) {
                    $cards = $cards instanceof Collection ? $cards->all() : $cards;
                    $routeNames = collect($cards)->pluck('routeName')->all();
                    return in_array('products.index', $routeNames, true)
                        && in_array('analytics.index', $routeNames, true)
                        && in_array('team-messages.index', $routeNames, true)
                        && !in_array('orders.index', $routeNames, true);
                })
            );
    }
    public function test_off_duty_driver_lands_on_logistics_hub_with_clock_in_gate(): void {
        $owner = $this->createPremiumOwner();
        $driver = $this->createStaff($owner, 'driver', [], false);
        $this->actingAs($driver)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Staff/Dashboard')->where('hub.variant', 'driver')->where('hub.title', 'Logistics Hub')->where('hub.focus', 'Logistics & Dispatch')->where('hub.cards.0.routeName', 'staff.deliveries')
            );
        $this->actingAs($driver)->get(route('staff.deliveries'))->assertRedirect(route('staff.dashboard'));
    }
    public function test_clocked_in_driver_is_redirected_to_deliveries_console(): void {
        $owner = $this->createPremiumOwner();
        $driver = $this->createStaff($owner, 'driver', [], true);
        $this->actingAs($driver)->get(route('staff.dashboard'))->assertRedirect(route('staff.deliveries'));
        $this->actingAs($driver)->get(route('staff.deliveries'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Staff/DriverDeliveries')->where('driverProfile.is_clocked_in', true)
            );
    }
    private function createPremiumOwner(array $modulesEnabled = []): User {
        $owner = User::factory()->artisanApproved()->create(['premium_tier' => 'premium']);
        $owner->modules_enabled = [
            'hr' => (bool) ($modulesEnabled['hr'] ?? false),
            'accounting' => (bool) ($modulesEnabled['accounting'] ?? false),
            'procurement' => true,
        ];
        $owner->save();
        return $owner;
    }
    private function createStaff(User $owner, string $presetKey, array $permissions = [], bool $clockedIn = true): User {
        $staff = User::factory()->staff($owner)->create([
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => $presetKey,
            'staff_module_permissions' => User::withWorkspaceAccessFlag($permissions, true),
        ]);
        if ($clockedIn) {
            StaffAttendanceSession::create([
                'staff_user_id' => $staff->id,
                'seller_owner_id' => $owner->id,
                'attendance_date' => now(config('app.workshop_timezone'))->toDateString(),
                'clock_in_at' => now(config('app.timezone'))->subHour(),
                'last_heartbeat_at' => now(config('app.timezone')),
                'worked_minutes' => 60,
            ]);
        }
        return $staff;
    }
}
