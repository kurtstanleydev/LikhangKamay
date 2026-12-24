<?php
namespace Database\Seeders;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SellerPickupSchedule;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
class E2ETestPersonaSeeder extends Seeder {
    public const TEST_PASSWORD = 'LikhangKamayTest2026!';
    public function run(): void {
        $passwordHash = Hash::make(self::TEST_PASSWORD);
        $admin = User::withTrashed()->updateOrCreate(
            ['email' => 'test.admin@likhangkamay.local'],
            ['name' => 'Test Super Administrator', 'first_name' => 'Test', 'last_name' => 'Admin', 'password' => $passwordHash, 'role' => 'super_admin', 'email_verified_at' => now(), 'is_test' => true, 'deleted_at' => null]
        );
        $artisan = User::withTrashed()->updateOrCreate(
            ['email' => 'test.artisan@likhangkamay.local'],
            [
                'name' => 'Test Master Artisan',
                'first_name' => 'Test',
                'last_name' => 'Artisan',
                'password' => $passwordHash,
                'role' => 'artisan',
                'shop_name' => 'Cavite Test Craft Workshop',
                'phone_number' => '09170000001',
                'street_address' => '101 Bayan Luma Street',
                'city' => 'Imus',
                'barangay' => 'Bucandala I',
                'region' => 'Region IV-A (CALABARZON)',
                'zip_code' => '4103',
                'artisan_status' => 'approved',
                'email_verified_at' => now(),
                'setup_completed_at' => now(),
                'premium_tier' => 'super_premium',
                'subscription_expires_at' => now()->addYears(10),
                'enforce_strict_shift_window' => false,
                'is_test' => true,
                'deleted_at' => null,
            ]
        );
        UserAddress::updateOrCreate(
            ['user_id' => $artisan->id, 'address_type' => 'office'],
            [
                'label' => 'Workshop Studio',
                'recipient_name' => 'Cavite Test Craft Workshop',
                'phone_number' => '09170000001',
                'street_address' => '101 Bayan Luma Street',
                'city' => 'Imus',
                'barangay' => 'Bucandala I',
                'region' => 'Cavite',
                'postal_code' => '4103',
                'full_address' => '101 Bayan Luma Street, Bucandala I, Imus, Cavite 4103',
                'latitude' => 14.4296,
                'longitude' => 120.9367,
                'is_default' => true,
            ]
        );
        SellerPickupSchedule::updateOrCreate(
            ['user_id' => $artisan->id],
            ['is_enabled' => true, 'schedule_mode' => 'uniform', 'operating_days' => SellerPickupSchedule::DEFAULT_OPERATING_DAYS, 'time_slots' => SellerPickupSchedule::DEFAULT_TIME_SLOTS, 'max_advance_days' => 14]
        );
        \App\Models\SellerComplianceAgreement::updateOrCreate(
            ['user_id' => $artisan->id, 'document_type' => 'seller_terms'],
            ['accepted_at' => now(), 'ip_address' => '127.0.0.1', 'user_agent' => 'E2E-Seeder']
        );
        $category = Category::first();
        $bambooProduct = Product::withTrashed()->updateOrCreate(
            ['sku' => 'TEST-BAMBOO-01'],
            [
                'user_id' => $artisan->id,
                'name' => 'E2E Synthetic ₱1 Bamboo Cup',
                'slug' => 'test-bamboo-01-synthetic-cup',
                'category' => $category?->name ?? 'Pottery & Ceramics',
                'price' => 1.00,
                'cost_price' => 0.50,
                'stock' => 999,
                'status' => 'Active',
                'is_b2b_supply' => false,
                'lead_time' => 1,
                'description' => 'Synthetic test product for automated E2E lifecycle and verification.',
                'cover_photo_path' => '/images/demo/products/espresso-cup-cover.jpg',
                'gallery_paths' => ['/images/demo/products/mug-1.png', '/images/demo/products/mug-2.png', '/images/demo/products/mug-3.png'],
                'deleted_at' => null,
            ]
        );
        Product::withTrashed()->updateOrCreate(
            ['sku' => 'B2B-CLAY-62'],
            [
                'user_id' => $artisan->id,
                'name' => 'Silang Red Mountain Terracotta Clay (25kg Sack)',
                'category' => 'Raw Clay & Slips',
                'price' => 340.00,
                'wholesale_price' => 290.00,
                'wholesale_min_qty' => 4,
                'cost_price' => 200.00,
                'stock' => 150,
                'moq' => 4,
                'supply_unit' => 'bag',
                'weight' => 25,
                'status' => 'Active',
                'is_b2b_supply' => true,
                'lead_time' => 1,
                'description' => 'Locally harvested and double-screened red earthenware clay. Ideal for wheel throwing and hand-building pottery.',
                'deleted_at' => null,
            ]
        );
        $buyer = User::withTrashed()->updateOrCreate(
            ['email' => 'test.buyer@likhangkamay.local'],
            [
                'name' => 'Test Verified Buyer',
                'first_name' => 'Test',
                'last_name' => 'Buyer',
                'password' => $passwordHash,
                'role' => 'buyer',
                'phone_number' => '09170000002',
                'email_verified_at' => now(),
                'is_test' => true,
                'deleted_at' => null,
            ]
        );
        UserAddress::updateOrCreate(
            ['user_id' => $buyer->id, 'address_type' => 'home'],
            [
                'label' => 'Home',
                'recipient_name' => 'Test Verified Buyer',
                'phone_number' => '09170000002',
                'street_address' => 'Block 4 Lot 12 Buhay na Tubig',
                'city' => 'Imus',
                'barangay' => 'Buhay na Tubig',
                'region' => 'Cavite',
                'postal_code' => '4103',
                'full_address' => 'Block 4 Lot 12 Buhay na Tubig, Imus, Cavite 4103',
                'latitude' => 14.4180,
                'longitude' => 120.9520,
                'is_default' => true,
            ]
        );
        $completedTestOrder = Order::withTrashed()->updateOrCreate(
            ['order_number' => 'ORD-TEST-E2E-COMPLETED-01'],
            [
                'user_id' => $buyer->id,
                'artisan_id' => $artisan->id,
                'customer_name' => $buyer->name,
                'merchandise_subtotal' => 1.00,
                'shipping_fee_amount' => 0.00,
                'convenience_fee_amount' => 0.00,
                'platform_commission_amount' => 0.05,
                'seller_net_amount' => 0.95,
                'total_amount' => 1.00,
                'status' => 'Completed',
                'shipping_address' => 'Block 4 Lot 12 Buhay na Tubig, Imus, Cavite 4103',
                'payment_method' => 'COD',
                'payment_status' => 'paid',
                'shipping_method' => 'Delivery',
                'accepted_at' => now()->subDays(2),
                'shipped_at' => now()->subDay(),
                'delivered_at' => now()->subDay(),
                'received_at' => now()->subDay(),
                'is_test' => true,
                'deleted_at' => null,
            ]
        );
        OrderItem::updateOrCreate(['order_id' => $completedTestOrder->id, 'product_id' => $bambooProduct->id], ['product_name' => $bambooProduct->name, 'price' => 1.00, 'cost' => 0.50, 'quantity' => 1, 'is_b2b_supply' => false]);
        $hrEmployee = Employee::withTrashed()->updateOrCreate(
            ['user_id' => $artisan->id, 'name' => 'Test HR Operations Staff'],
            [
                'employee_id' => 'EMP-TEST-HR01',
                'role' => 'Operations Staff',
                'salary' => 25000.00,
                'status' => 'Active',
                'schedule_type' => 'custom',
                'allow_remote_clock_in' => true,
                'enforce_strict_shift_window' => false,
                'join_date' => now()->subMonths(6)->toDateString(),
                'deleted_at' => null,
            ]
        );
        $staffPermissions = ['workspace_access' => true, 'hr' => 'can_edit', 'orders' => 'can_edit', 'products' => 'can_edit', 'team_messages' => 'can_edit', 'reviews' => 'can_edit'];
        User::withTrashed()->updateOrCreate(
            ['email' => 'test.staff@likhangkamay.local'],
            [
                'name' => 'Test HR Operations Staff',
                'first_name' => 'Test',
                'last_name' => 'Staff',
                'password' => $passwordHash,
                'role' => 'staff',
                'seller_owner_id' => $artisan->id,
                'employee_id' => $hrEmployee->id,
                'staff_role_preset_key' => 'custom',
                'staff_module_permissions' => $staffPermissions,
                'email_verified_at' => now(),
                'must_change_password' => false,
                'is_test' => true,
                'deleted_at' => null,
            ]
        );
        $driverEmployee = Employee::withTrashed()->updateOrCreate(
            ['user_id' => $artisan->id, 'name' => 'Test Logistics Rider'],
            [
                'employee_id' => 'EMP-TEST-DRV01',
                'role' => 'Driver',
                'salary' => 18000.00,
                'schedule_type' => 'custom',
                'vehicle_type' => 'Motorcycle',
                'vehicle_plate_number' => 'CAV-9876',
                'driver_license_number' => 'N01-12-345678',
                'driver_license_photo_path' => 'driver_licenses/test_driver_license.jpg',
                'delivery_compensation_type' => 'per_delivery',
                'delivery_fee_rate' => 50.00,
                'allow_remote_clock_in' => true,
                'enforce_strict_shift_window' => false,
                'status' => 'Active',
                'join_date' => now()->subMonths(3)->toDateString(),
                'deleted_at' => null,
            ]
        );
        User::withTrashed()->updateOrCreate(
            ['email' => 'test.driver@likhangkamay.local'],
            [
                'name' => 'Test Logistics Rider',
                'first_name' => 'Test',
                'last_name' => 'Driver',
                'password' => $passwordHash,
                'role' => 'staff',
                'seller_owner_id' => $artisan->id,
                'employee_id' => $driverEmployee->id,
                'staff_role_preset_key' => 'driver',
                'staff_module_permissions' => ['workspace_access' => true, 'deliveries' => 'edit'],
                'email_verified_at' => now(),
                'must_change_password' => false,
                'is_test' => true,
                'deleted_at' => null,
            ]
        );
        $buyerArtisan = User::withTrashed()->updateOrCreate(
            ['email' => 'artisan.silang@likhangkamay.com'],
            [
                'name' => 'Elena Bautista',
                'first_name' => 'Elena',
                'last_name' => 'Bautista',
                'password' => Hash::make('LikhangKamay2026!'),
                'role' => 'artisan',
                'shop_name' => 'Silang Terracotta Works',
                'phone_number' => '09171234567',
                'street_address' => 'Bypass Road, Brgy. San Vicente 2',
                'city' => 'Silang',
                'barangay' => 'San Vicente 2',
                'region' => 'Region IV-A (CALABARZON)',
                'zip_code' => '4118',
                'artisan_status' => 'approved',
                'email_verified_at' => now(),
                'setup_completed_at' => now(),
                'premium_tier' => 'super_premium',
                'subscription_expires_at' => now()->addYears(10),
                'enforce_strict_shift_window' => false,
                'is_test' => true,
                'deleted_at' => null,
            ]
        );
        UserAddress::updateOrCreate(
            ['user_id' => $buyerArtisan->id, 'address_type' => 'office'],
            [
                'label' => 'Workshop Studio',
                'recipient_name' => 'Silang Terracotta Works',
                'phone_number' => '09171234567',
                'street_address' => 'Bypass Road, Brgy. San Vicente 2',
                'city' => 'Silang',
                'barangay' => 'San Vicente 2',
                'region' => 'Cavite',
                'postal_code' => '4118',
                'full_address' => 'Bypass Road, Brgy. San Vicente 2, Silang, Cavite 4118',
                'latitude' => 14.2287,
                'longitude' => 120.9742,
                'is_default' => true,
            ]
        );
        $this->command?->info('E2E Test Personas successfully seeded (all flagged is_test=true):');
        $this->command?->info('- Admin:   test.admin@likhangkamay.local');
        $this->command?->info('- Artisan: test.artisan@likhangkamay.local');
        $this->command?->info('- Buyer:   test.buyer@likhangkamay.local');
        $this->command?->info('- Staff:   test.staff@likhangkamay.local');
        $this->command?->info('- Driver:  test.driver@likhangkamay.local');
        $this->command?->info('- Buyer Artisan: artisan.silang@likhangkamay.com');
    }
}
