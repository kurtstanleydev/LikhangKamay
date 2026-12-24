<?php
namespace Tests\Feature\Seller;
use App\Models\Employee;
use App\Models\StaffAccessAudit;
use App\Models\StaffAttendanceSession;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
class HrStaffProvisioningTest extends TestCase {
    use RefreshDatabase;
    public function test_owner_can_create_employee_record_without_login_account(): void {
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), ['name' => 'Maria Santos', 'role' => 'Assistant', 'salary' => 14500, 'create_login_account' => false]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee added successfully.');
        $employee = Employee::first();
        $this->assertNotNull($employee);
        $this->assertSame($owner->id, $employee->user_id);
        $this->assertSame('Maria Santos', $employee->name);
        $this->assertSame('Assistant', $employee->role);
        $this->assertSame('Active', $employee->status);
        $this->assertDatabaseCount('users', 1);
    }
    public function test_owner_can_create_employee_and_linked_staff_login_with_verification_requirements(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Jose Reyes',
            'role' => 'Accounting Clerk',
            'salary' => 18500,
            'create_login_account' => true,
            'email' => 'jose.reyes@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'accountant',
            'module_overrides' => ['accounting' => true, 'overview' => true, 'orders' => false],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee and staff login created. A verification code was sent.');
        $employee = Employee::first();
        $staff = User::where('role', 'staff')->first();
        $this->assertNotNull($employee);
        $this->assertNotNull($staff);
        $this->assertSame($owner->id, $employee->user_id);
        $this->assertSame($employee->id, $staff->employee_id);
        $this->assertSame($owner->id, $staff->seller_owner_id);
        $this->assertSame($owner->id, $staff->created_by_user_id);
        $this->assertSame('standard', $staff->getStaffUserLevel());
        $this->assertSame(User::STAFF_ACCESS_PERMISSION_READ_ONLY, $staff->getStaffAccessPermissionLevel());
        $this->assertSame('accountant', $staff->staff_role_preset_key);
        $this->assertTrue((bool) data_get($staff->staff_module_permissions, 'accounting'));
        $this->assertTrue((bool) data_get($staff->staff_module_permissions, 'overview'));
        $this->assertFalse((bool) $staff->email_verified_at);
        $this->assertTrue($staff->must_change_password);
        $this->post('/logout');
        Notification::assertSentTo($staff, VerifyEmailNotification::class);
        $this->assertDatabaseHas('staff_access_audits', ['seller_owner_id' => $owner->id, 'actor_user_id' => $owner->id, 'staff_user_id' => $staff->id, 'employee_id' => $employee->id, 'event' => 'login_created']);
        $loginResponse = $this->post('/login', ['email' => 'jose.reyes@gmail.com', 'password' => 'password1234']);
        $this->assertAuthenticatedAs($staff);
        $loginResponse->assertRedirect(route('verification.notice', absolute: false));
    }
    public function test_owner_can_grant_staff_access_management_permission_without_using_legacy_user_level(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Nina Torres',
            'role' => 'HR Officer',
            'salary' => 21000,
            'create_login_account' => true,
            'email' => 'nina.torres@gmail.com',
            'default_password' => 'password1234',
            'manage_staff_accounts' => true,
            'staff_role_preset_key' => 'hr',
            'module_overrides' => ['hr' => true, 'overview' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee and staff login created. A verification code was sent.');
        $staff = User::where('email', 'nina.torres@gmail.com')->first();
        $this->assertNotNull($staff);
        $this->assertTrue($staff->hasStaffManagementPermission());
        $this->assertTrue($staff->canManageStaffAccounts());
        $this->assertTrue((bool) data_get($staff->staff_module_permissions, User::STAFF_MANAGE_STAFF_ACCOUNTS_FLAG));
        Notification::assertSentTo($staff, VerifyEmailNotification::class);
    }
    public function test_owner_can_assign_update_access_permission_level_without_granting_full_staff_account_control(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Paolo Cruz',
            'role' => 'HR Coordinator',
            'salary' => 19800,
            'create_login_account' => true,
            'email' => 'paolo.cruz@gmail.com',
            'default_password' => 'password1234',
            'staff_access_permission_level' => User::STAFF_ACCESS_PERMISSION_UPDATE,
            'staff_role_preset_key' => 'hr',
            'module_overrides' => ['hr' => true, 'overview' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee and staff login created. A verification code was sent.');
        $staff = User::where('email', 'paolo.cruz@gmail.com')->first();
        $this->assertNotNull($staff);
        $this->assertSame(User::STAFF_ACCESS_PERMISSION_UPDATE, $staff->getStaffAccessPermissionLevel());
        $this->assertTrue($staff->hasStaffManagementPermission());
        $this->assertTrue($staff->canManageStaffAccounts());
        $this->assertTrue($staff->canCreateStaffAccounts());
        $this->assertTrue($staff->canDeleteStaffAccounts());
        $this->assertSame(
            User::STAFF_ACCESS_PERMISSION_UPDATE,
            data_get($staff->staff_module_permissions, User::STAFF_ACCESS_PERMISSION_LEVEL_FLAG)
        );
        Notification::assertSentTo($staff, VerifyEmailNotification::class);
    }
    public function test_update_access_can_update_existing_linked_login_without_gaining_create_or_delete_control(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $manager = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => User::withStaffAccessPermissionLevelFlag(['hr' => true, 'overview' => true], User::STAFF_ACCESS_PERMISSION_UPDATE),
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Editable Staff', 'role' => 'Assistant', 'salary' => 14500, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'name' => 'Editable Staff',
            'email' => 'editable.staff@gmail.com',
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'custom',
            'staff_module_permissions' => User::withStaffAccessPermissionLevelFlag(['orders' => true], User::STAFF_ACCESS_PERMISSION_READ_ONLY),
        ]);
        $response = $this->actingAs($manager)->patch(route('hr.update', $employee->id), [
            'name' => 'Editable Staff Updated',
            'role' => 'Assistant',
            'salary' => 15000,
            'create_login_account' => true,
            'email' => 'editable.updated@gmail.com',
            'staff_access_permission_level' => User::STAFF_ACCESS_PERMISSION_UPDATE,
            'staff_role_preset_key' => 'hr',
            'module_overrides' => ['hr' => true, 'overview' => true],
        ]);
        $response->assertRedirect();
        $linkedLogin->refresh();
        $this->assertSame('editable.updated@gmail.com', $linkedLogin->email);
        $this->assertSame(User::STAFF_ACCESS_PERMISSION_UPDATE, $linkedLogin->getStaffAccessPermissionLevel());
        $this->assertDatabaseHas('staff_access_audits', ['seller_owner_id' => $owner->id, 'actor_user_id' => $manager->id, 'staff_user_id' => $linkedLogin->id, 'employee_id' => $employee->id, 'event' => 'login_updated']);
    }
    public function test_staff_login_creation_requires_gmail_address(): void {
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->from(route('hr.index'))->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Ana Cruz',
            'role' => 'HR Assistant',
            'salary' => 16000,
            'create_login_account' => true,
            'email' => 'ana@company.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'hr',
            'module_overrides' => ['hr' => true],
        ]);
        $response->assertRedirect(route('hr.index'));
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('users', 1);
    }
    public function test_hr_staff_cannot_create_login_accounts_or_assign_permissions(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $response = $this->actingAs($staff)->post(route('hr.store'), [
            'name' => 'Blocked User',
            'role' => 'Assistant',
            'salary' => 12000,
            'create_login_account' => true,
            'email' => 'blocked.user@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'stock_clerk',
            'module_overrides' => ['procurement' => true],
        ]);
        $response->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'blocked.user@gmail.com']);
        Notification::assertNothingSent();
    }
    public function test_hr_staff_with_read_only_access_cannot_create_employee_records(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $response = $this->actingAs($staff)->post(route('hr.store'), ['name' => 'Read Only Attempt', 'role' => 'Assistant', 'salary' => 12000, 'create_login_account' => false]);
        $response->assertForbidden();
        $this->assertDatabaseMissing('employees', ['name' => 'Read Only Attempt']);
    }
    public function test_staff_manager_with_hr_access_can_create_login_accounts(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $manager = User::factory()->staff($owner)->create([
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => User::withStaffUserLevelFlag(['hr' => true], 'manager'),
        ]);
        StaffAttendanceSession::create([
            'staff_user_id' => $manager->id,
            'seller_owner_id' => $owner->id,
            'attendance_date' => now(config('app.workshop_timezone'))->toDateString(),
            'clock_in_at' => now(config('app.timezone'))->subHour(),
            'last_heartbeat_at' => now(config('app.timezone')),
            'worked_minutes' => 60,
        ]);
        $response = $this->actingAs($manager)->post(route('hr.store'), [
            'name' => 'Managed User',
            'role' => 'Assistant',
            'salary' => 13800,
            'create_login_account' => true,
            'email' => 'managed.user@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'customer_support',
            'module_overrides' => ['orders' => true, 'reviews' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee and staff login created. A verification code was sent.');
        $staff = User::where('email', 'managed.user@gmail.com')->first();
        $this->assertNotNull($staff);
        $this->assertSame('standard', $staff->getStaffUserLevel());
        $this->assertSame('customer_support', $staff->staff_role_preset_key);
        Notification::assertSentTo($staff, VerifyEmailNotification::class);
    }
    public function test_staff_with_update_access_cannot_create_new_login_accounts(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $staff = User::factory()->staff($owner)->create([
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => User::withStaffAccessPermissionLevelFlag(['hr' => 'read_only'], User::STAFF_ACCESS_PERMISSION_READ_ONLY),
        ]);
        StaffAttendanceSession::create([
            'staff_user_id' => $staff->id,
            'seller_owner_id' => $owner->id,
            'attendance_date' => now(config('app.workshop_timezone'))->toDateString(),
            'clock_in_at' => now(config('app.timezone'))->subHour(),
            'last_heartbeat_at' => now(config('app.timezone')),
            'worked_minutes' => 60,
        ]);
        $response = $this->actingAs($staff)->post(route('hr.store'), [
            'name' => 'Limited User',
            'role' => 'Assistant',
            'salary' => 13800,
            'create_login_account' => true,
            'email' => 'limited.user@gmail.com',
            'default_password' => 'password1234',
            'staff_access_permission_level' => User::STAFF_ACCESS_PERMISSION_READ_ONLY,
            'staff_role_preset_key' => 'customer_support',
            'module_overrides' => ['orders' => true, 'messages' => true, 'reviews' => true],
        ]);
        $response->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'limited.user@gmail.com']);
        Notification::assertNothingSent();
    }
    public function test_owner_can_submit_staff_only_alias_and_it_normalizes_to_standard_level(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Staff Alias User',
            'role' => 'Assistant',
            'salary' => 13800,
            'create_login_account' => true,
            'email' => 'staff.only.alias@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'staff_only',
            'staff_role_preset_key' => 'customer_support',
            'module_overrides' => ['orders' => true, 'reviews' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee and staff login created. A verification code was sent.');
        $staff = User::where('email', 'staff.only.alias@gmail.com')->first();
        $this->assertNotNull($staff);
        $this->assertSame('standard', $staff->getStaffUserLevel());
    }
    public function test_hr_staff_cannot_delete_employees_with_linked_login_accounts(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Linked Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create(['employee_id' => $employee->id, 'email_verified_at' => now(), 'must_change_password' => false]);
        $response = $this->actingAs($staff)->delete(route('hr.destroy', $employee->id));
        $response->assertForbidden();
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('users', ['id' => $linkedLogin->id]);
    }
    public function test_owner_can_delete_employees_with_linked_login_accounts(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Owner Removable Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create(['employee_id' => $employee->id, 'email_verified_at' => now(), 'must_change_password' => false]);
        $response = $this->actingAs($owner)->delete(route('hr.destroy', $employee->id));
        $response->assertRedirect();
        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
        $this->assertSoftDeleted('users', ['id' => $linkedLogin->id]);
    }
    public function test_owner_can_update_employee_record_and_sync_linked_login_name(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Original Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create(['employee_id' => $employee->id, 'name' => 'Original Employee', 'email' => 'original.employee@gmail.com', 'email_verified_at' => now(), 'must_change_password' => false]);
        $response = $this->actingAs($owner)->patch(route('hr.update', $employee->id), [
            'name' => 'Updated Employee',
            'role' => 'HR Coordinator',
            'salary' => 18750,
            'create_login_account' => true,
            'email' => $linkedLogin->email,
            'default_password' => '',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => $linkedLogin->staff_role_preset_key,
            'module_overrides' => ['hr' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee details updated successfully.');
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Updated Employee', 'role' => 'HR Coordinator', 'salary' => 18750]);
        $this->assertDatabaseHas('users', ['id' => $linkedLogin->id, 'name' => 'Updated Employee']);
    }
    public function test_owner_can_update_linked_login_access_details_from_employee_update(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Linked Employee', 'role' => 'HR', 'salary' => 18000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'name' => 'Linked Employee',
            'email' => 'linked.employee@gmail.com',
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $response = $this->actingAs($owner)->patch(route('hr.update', $employee->id), [
            'name' => 'Linked Employee Updated',
            'role' => 'Accounting',
            'salary' => 19500,
            'create_login_account' => true,
            'email' => 'linked.updated@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'manager',
            'staff_role_preset_key' => 'accountant',
            'module_overrides' => ['accounting' => true, 'overview' => true, 'hr' => false],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee and seller login updated successfully. A verification code was sent to the updated address. The employee must change the new password on next sign-in.');
        $linkedLogin->refresh();
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Linked Employee Updated', 'role' => 'Accounting', 'salary' => 19500]);
        $this->assertSame('linked.updated@gmail.com', $linkedLogin->email);
        $this->assertSame('manager', $linkedLogin->getStaffUserLevel());
        $this->assertSame('accountant', $linkedLogin->staff_role_preset_key);
        $this->assertTrue((bool) data_get($linkedLogin->staff_module_permissions, 'accounting'));
        $this->assertTrue((bool) data_get($linkedLogin->staff_module_permissions, 'overview'));
        $this->assertFalse((bool) data_get($linkedLogin->staff_module_permissions, 'hr'));
        $this->assertTrue($linkedLogin->must_change_password);
        $this->assertNull($linkedLogin->email_verified_at);
        Notification::assertSentTo($linkedLogin, VerifyEmailNotification::class);
    }
    public function test_owner_can_provision_login_for_existing_employee_via_update(): void {
        Notification::fake();
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Provision Later', 'role' => 'Assistant', 'salary' => 14250, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($owner)->patch(route('hr.update', $employee->id), [
            'name' => 'Provision Later',
            'role' => 'Procurement',
            'salary' => 14250,
            'create_login_account' => true,
            'email' => 'provision.later@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'manager',
            'staff_role_preset_key' => 'stock_clerk',
            'module_overrides' => ['procurement' => true, 'stock_requests' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee updated and seller login created. A verification code was sent.');
        $staff = User::where('employee_id', $employee->id)->first();
        $this->assertNotNull($staff);
        $this->assertSame('provision.later@gmail.com', $staff->email);
        $this->assertSame('manager', $staff->getStaffUserLevel());
        $this->assertSame('stock_clerk', $staff->staff_role_preset_key);
        $this->assertTrue((bool) data_get($staff->staff_module_permissions, 'procurement'));
        $this->assertTrue((bool) data_get($staff->staff_module_permissions, 'stock_requests'));
        Notification::assertSentTo($staff, VerifyEmailNotification::class);
    }
    public function test_owner_can_suspend_existing_login_access_via_update_without_deleting_the_linked_login(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Revoke Access', 'role' => 'HR', 'salary' => 17000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'email' => 'revoke.access@gmail.com',
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $response = $this->actingAs($owner)->patch(route('hr.update', $employee->id), [
            'name' => 'Revoke Access Updated',
            'role' => 'Assistant',
            'salary' => 17500,
            'create_login_account' => false,
            'email' => 'revoke.access@gmail.com',
            'default_password' => '',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'hr',
            'module_overrides' => ['hr' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee updated and seller workspace access suspended. The linked login was kept for future reactivation.');
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Revoke Access Updated', 'role' => 'Assistant', 'salary' => 17500]);
        $this->assertDatabaseHas('users', ['id' => $linkedLogin->id]);
        $this->assertFalse($linkedLogin->fresh()->isWorkspaceAccessEnabled());
    }
    public function test_owner_can_restore_suspended_login_access_via_update(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Restore Access', 'role' => 'HR', 'salary' => 17000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'email' => 'restore.access@gmail.com',
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => User::withWorkspaceAccessFlag(['hr' => true], false),
        ]);
        $response = $this->actingAs($owner)->patch(route('hr.update', $employee->id), [
            'name' => 'Restore Access Updated',
            'role' => 'Accounting',
            'salary' => 18200,
            'create_login_account' => true,
            'email' => 'restore.access@gmail.com',
            'default_password' => '',
            'staff_user_level' => 'manager',
            'staff_role_preset_key' => 'accountant',
            'module_overrides' => ['accounting' => true, 'overview' => true],
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success', 'Employee updated and seller workspace access restored.');
        $linkedLogin->refresh();
        $this->assertTrue($linkedLogin->isWorkspaceAccessEnabled());
        $this->assertSame('manager', $linkedLogin->getStaffUserLevel());
        $this->assertSame('accountant', $linkedLogin->staff_role_preset_key);
        $this->assertTrue((bool) data_get($linkedLogin->staff_module_permissions, 'accounting'));
        $this->assertTrue((bool) data_get($linkedLogin->staff_module_permissions, 'overview'));
    }
    public function test_hr_staff_with_read_only_access_cannot_update_employee_records(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Editable Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($staff)->patch(route('hr.update', $employee->id), ['name' => 'Edited By HR', 'role' => 'Payroll Assistant', 'salary' => 16250]);
        $response->assertForbidden();
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Editable Employee', 'role' => 'Assistant', 'salary' => 15000]);
    }
    public function test_hr_staff_with_update_access_can_update_employee_record_without_affecting_permissions(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => User::withStaffAccessPermissionLevelFlag(['hr' => true], User::STAFF_ACCESS_PERMISSION_UPDATE),
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Editable Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($staff)->patch(route('hr.update', $employee->id), ['name' => 'Edited By HR', 'role' => 'Payroll Assistant', 'salary' => 16250]);
        $response->assertRedirect();
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Edited By HR', 'role' => 'Payroll Assistant', 'salary' => 15000]);
        $this->assertDatabaseHas('owner_approvals', [
            'seller_id' => $owner->id,
            'requester_id' => $staff->id,
            'domain' => \App\Models\OwnerApproval::DOMAIN_STAFF_RATE,
            'approvable_type' => Employee::class,
            'approvable_id' => $employee->id,
            'status' => \App\Models\OwnerApproval::STATUS_PENDING,
        ]);
    }
    public function test_hr_staff_cannot_suspend_existing_login_access_via_update(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Protected Login', 'role' => 'HR', 'salary' => 17000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create(['employee_id' => $employee->id, 'email' => 'protected.login@gmail.com', 'email_verified_at' => now(), 'must_change_password' => false]);
        $response = $this->actingAs($staff)->patch(route('hr.update', $employee->id), ['name' => 'Protected Login Updated', 'role' => 'HR', 'salary' => 17200, 'create_login_account' => false]);
        $response->assertForbidden();
        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'name' => 'Protected Login', 'salary' => 17000]);
        $this->assertDatabaseHas('users', ['id' => $linkedLogin->id]);
        $this->assertTrue($linkedLogin->fresh()->isWorkspaceAccessEnabled());
    }
    public function test_hr_staff_with_read_only_access_cannot_delete_employees_without_linked_login_accounts(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Read Only Protected Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($staff)->delete(route('hr.destroy', $employee->id));
        $response->assertForbidden();
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
    }
    public function test_hr_staff_with_read_only_access_cannot_update_payroll_settings(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $response = $this->actingAs($staff)->post(route('hr.settings'), ['overtime_rate' => 99, 'payroll_working_days' => 26]);
        $response->assertForbidden();
        $owner->refresh();
        $this->assertNotSame(99.0, (float) $owner->overtime_rate);
        $this->assertNotSame(26, (int) $owner->payroll_working_days);
    }
    public function test_hr_staff_with_read_only_access_cannot_generate_payroll(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_role_preset_key' => 'hr',
            'staff_module_permissions' => ['hr' => true],
        ]);
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Payroll Protected Employee', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($staff)->post(route('hr.generate'), [
            'month' => 'April 2026',
            'items' => [['employee_id' => $employee->id, 'absences_days' => 0, 'undertime_hours' => 0, 'overtime_hours' => 0]],
        ]);
        $response->assertForbidden();
        $this->assertDatabaseCount('payrolls', 0);
    }
    public function test_existing_employee_records_without_login_still_render_safely(): void {
        $owner = $this->createOwnerWithHrAccess();
        Employee::create(['user_id' => $owner->id, 'name' => 'Legacy Employee', 'role' => 'Potter', 'salary' => 17250, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($owner)->get(route('hr.index'));
        $response->assertOk();
        $response->assertInertia(
            fn(Assert $page) => $page
                ->component('Seller/HR/HR')
                ->where('staff.0.name', 'Legacy Employee')
                ->where('staff.0.has_login_account', false)->where('staff.0.login_account', null)->where('staffProvisioning.canEditHrRecords', true)->where('staffProvisioning.canManageStaffAccounts', true)
        );
    }
    public function test_hr_staff_provisioning_exposes_messages_module_access_and_customer_support_default(): void {
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->get(route('hr.index'));
        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Seller/HR/HR')
                ->where('staffProvisioning.canEditHrRecords', true)
                ->where('staffProvisioning.canCreateStaffAccounts', true)
                ->where('staffProvisioning.canDeleteStaffAccounts', true)->where('staffProvisioning.availableModules', fn ($modules) => collect($modules)->contains(
                    fn ($module) => data_get($module, 'key') === 'messages'
                        && data_get($module, 'label') === 'Messages'
                ))
                ->has('staffProvisioning.rolePresets', fn (Assert $presets) => $presets
                    ->where('4.key', 'customer_support')->where('4.modules.0', 'overview')->where('4.modules.1', 'orders')->where('4.modules.2', 'messages')->where('4.modules.3', 'reviews')->etc()
                )
        );
    }
    public function test_hr_directory_includes_linked_login_avatar_data_for_synced_employee_display(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Avatar Sync Employee', 'role' => 'HR', 'salary' => 18000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create(['employee_id' => $employee->id, 'avatar' => 'avatars/staff-avatar.png', 'email_verified_at' => now(), 'must_change_password' => false]);
        $response = $this->actingAs($owner)->get(route('hr.index'));
        $response->assertOk();
        $response->assertInertia(
            fn(Assert $page) => $page
                ->component('Seller/HR/HR')->where('staff.0.has_login_account', true)->where('staff.0.login_account.id', $linkedLogin->id)->where('staff.0.login_account.avatar', 'avatars/staff-avatar.png')
        );
    }
    public function test_hr_directory_preserves_standard_staff_user_level_for_linked_login_accounts(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Standard Staff Member', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_module_permissions' => User::withStaffUserLevelFlag(['orders' => true], 'standard'),
        ]);
        $response = $this->actingAs($owner)->get(route('hr.index'));
        $response->assertOk();
        $response->assertInertia(
            fn(Assert $page) => $page->component('Seller/HR/HR')->where('staff.0.login_account.user_level', 'standard')
        );
    }
    public function test_hr_directory_includes_saved_staff_access_permission_level_for_linked_login_accounts(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'Permission Level Staff', 'role' => 'Assistant', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_module_permissions' => User::withStaffAccessPermissionLevelFlag(['orders' => true], User::STAFF_ACCESS_PERMISSION_UPDATE),
        ]);
        StaffAccessAudit::create([
            'seller_owner_id' => $owner->id,
            'actor_user_id' => $owner->id,
            'staff_user_id' => User::where('employee_id', $employee->id)->value('id'),
            'employee_id' => $employee->id,
            'event' => 'login_created',
            'summary' => 'Owner created seller portal access.',
            'details' => ['changes' => ['Created seller portal login']],
        ]);
        $response = $this->actingAs($owner)->get(route('hr.index'));
        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Seller/HR/HR')
                ->has('staffAccessAudits', 1)
                ->where('staffAccessAudits.0.event', 'login_created')
                ->where('staff.0.login_account.staff_access_permission_level', User::STAFF_ACCESS_PERMISSION_UPDATE)->where('staff.0.login_account.module_permissions.orders', true)
        );
    }
    public function test_hr_page_renders_safely_when_staff_login_schema_is_unavailable(): void {
        Schema::partialMock()
            ->shouldReceive('hasColumn')
            ->andReturnUsing(function (string $table, string $column) {
                if (
                    $table === 'users' && in_array($column, ['seller_owner_id', 'staff_role_preset_key', 'staff_module_permissions', 'must_change_password', 'created_by_user_id', 'employee_id'], true)
                ) {
                    return false;
                }
                return true;
            });
        $owner = $this->createOwnerWithHrAccess();
        Employee::create(['user_id' => $owner->id, 'name' => 'Legacy Employee', 'role' => 'Potter', 'salary' => 17250, 'status' => 'Active', 'join_date' => now()]);
        $response = $this->actingAs($owner)->get(route('hr.index'));
        $response->assertOk();
        $response->assertInertia(
            fn(Assert $page) => $page
                ->component('Seller/HR/HR')
                ->where('staff.0.name', 'Legacy Employee')
                ->where('staff.0.has_login_account', false)
                ->where('staff.0.login_account', null)
                ->where('staffProvisioning.canEditHrRecords', true)->where('staffProvisioning.canManageStaffAccounts', false)->where('staffProvisioning.requiresStaffSchemaUpdate', true)
        );
    }
    public function test_owner_can_suspend_and_reactivate_employee(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create(['user_id' => $owner->id, 'name' => 'John Doe', 'role' => 'Artisan Assistant', 'salary' => 20000, 'status' => 'Active', 'join_date' => now()]);
        $linkedLogin = User::factory()->staff($owner)->create([
            'employee_id' => $employee->id,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_module_permissions' => ['hr' => true, User::STAFF_WORKSPACE_ACCESS_FLAG => true],
        ]);
        $response = $this->actingAs($owner)->post(route('hr.employees.toggle-suspension', $employee->id));
        $response->assertRedirect();
        $this->assertEquals('Suspended', $employee->fresh()->status);
        $this->assertFalse($linkedLogin->fresh()->isWorkspaceAccessEnabled());
        $response2 = $this->actingAs($owner)->post(route('hr.employees.toggle-suspension', $employee->id));
        $response2->assertRedirect();
        $this->assertEquals('Active', $employee->fresh()->status);
        $this->assertTrue($linkedLogin->fresh()->isWorkspaceAccessEnabled());
    }
    public function test_staff_cannot_suspend_themselves_or_owner(): void {
        $owner = $this->createOwnerWithHrAccess();
        $staffEmployee = Employee::create(['user_id' => $owner->id, 'name' => 'Manager Staff', 'role' => 'Shop Manager', 'salary' => 25000, 'status' => 'Active', 'join_date' => now()]);
        $staffUser = $this->createClockedInStaff($owner, [
            'employee_id' => $staffEmployee->id,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'staff_module_permissions' => User::withStaffUserLevelFlag(['hr' => true, User::STAFF_MANAGE_STAFF_ACCOUNTS_FLAG => true], 'manager'),
        ]);
        $response = $this->actingAs($staffUser)->post(route('hr.employees.toggle-suspension', $staffEmployee->id));
        $response->assertForbidden();
        $regularEmployee = Employee::create(['user_id' => $owner->id, 'name' => 'Regular Worker', 'role' => 'Potter', 'salary' => 15000, 'status' => 'Active', 'join_date' => now()]);
        $readOnlyStaff = $this->createClockedInStaff($owner, [
            'email_verified_at' => now(),
            'staff_module_permissions' => User::withStaffAccessPermissionLevelFlag(['hr' => 'read_only', User::STAFF_MANAGE_STAFF_ACCOUNTS_FLAG => false], User::STAFF_ACCESS_PERMISSION_READ_ONLY),
        ]);
        $response2 = $this->actingAs($readOnlyStaff)->post(route('hr.employees.toggle-suspension', $regularEmployee->id));
        $response2->assertForbidden();
    }
    public function test_owner_cannot_provision_staff_with_password_shorter_than_12_characters(): void {
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Short Pass Staff',
            'role' => 'Assistant',
            'salary' => 15000,
            'create_login_account' => true,
            'email' => 'shortpass.staff@gmail.com',
            'default_password' => 'pass1234',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'accountant',
        ]);
        $response->assertSessionHasErrors(['default_password']);
        $this->assertDatabaseMissing('users', ['email' => 'shortpass.staff@gmail.com']);
    }
    public function test_owner_can_provision_driver_employee_with_vehicle_and_compensation(): void {
        $owner = $this->createOwnerWithHrAccess();
        $response = $this->actingAs($owner)->post(route('hr.store'), [
            'name' => 'Danilo Dispatch',
            'role' => 'Logistics / Driver',
            'salary' => 16000,
            'vehicle_type' => 'Motorcycle',
            'vehicle_plate_number' => 'DAN-1234',
            'driver_license_number' => 'N01-88-999999',
            'delivery_compensation_type' => 'hybrid',
            'delivery_fee_rate' => 50.00,
            'create_login_account' => true,
            'email' => 'danilo.driver@gmail.com',
            'default_password' => 'password1234',
            'staff_user_level' => 'standard',
            'staff_role_preset_key' => 'driver',
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('employees', [
            'name' => 'Danilo Dispatch',
            'role' => 'Logistics / Driver',
            'vehicle_type' => 'Motorcycle',
            'vehicle_plate_number' => 'DAN-1234',
            'driver_license_number' => 'N01-88-999999',
            'delivery_compensation_type' => 'hybrid',
            'delivery_fee_rate' => 50.00,
        ]);
        $driverUser = User::where('email', 'danilo.driver@gmail.com')->first();
        $this->assertNotNull($driverUser);
        $this->assertSame('driver', $driverUser->staff_role_preset_key);
        $this->assertFalse($driverUser->canAccessSellerModule('orders'));
        $this->assertTrue($driverUser->canAccessSellerModule('overview'));
    }
    public function test_owner_can_update_driver_employee_vehicle_and_compensation(): void {
        $owner = $this->createOwnerWithHrAccess();
        $employee = Employee::create([
            'user_id' => $owner->id,
            'name' => 'Danilo Dispatch',
            'role' => 'Logistics / Driver',
            'status' => 'Active',
            'salary' => 16000,
            'join_date' => '2026-01-01',
            'vehicle_type' => 'Motorcycle',
            'vehicle_plate_number' => 'DAN-1234',
            'delivery_compensation_type' => 'salary',
            'delivery_fee_rate' => null,
        ]);
        $response = $this->actingAs($owner)->patch(route('hr.update', $employee->id), [
            'name' => 'Danilo Dispatch',
            'role' => 'Logistics / Driver',
            'salary' => 18000,
            'vehicle_type' => 'Van',
            'vehicle_plate_number' => 'VAN-5678',
            'driver_license_number' => 'N01-77-888888',
            'delivery_compensation_type' => 'per_delivery',
            'delivery_fee_rate' => 75.00,
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success');
        $employee->refresh();
        $this->assertSame('Van', $employee->vehicle_type);
        $this->assertSame('VAN-5678', $employee->vehicle_plate_number);
        $this->assertSame('N01-77-888888', $employee->driver_license_number);
        $this->assertSame('per_delivery', $employee->delivery_compensation_type);
        $this->assertEquals(75.00, $employee->delivery_fee_rate);
    }
    private function createOwnerWithHrAccess(): User {
        $owner = User::factory()->artisanApproved()->create(['premium_tier' => 'premium']);
        $owner->modules_enabled = ['hr' => true, 'accounting' => false, 'procurement' => false];
        $owner->save();
        return $owner;
    }
    private function createClockedInStaff(User $owner, array $attributes = []): User {
        $staff = User::factory()->staff($owner)->create($attributes);
        StaffAttendanceSession::create([
            'staff_user_id' => $staff->id,
            'seller_owner_id' => $owner->id,
            'attendance_date' => now(config('app.workshop_timezone'))->toDateString(),
            'clock_in_at' => now(config('app.timezone'))->subHour(),
            'last_heartbeat_at' => now(config('app.timezone')),
            'worked_minutes' => 60,
        ]);
        return $staff;
    }
}
