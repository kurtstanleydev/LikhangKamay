<?php
namespace Tests\Feature\Auth;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class AuthenticationTest extends TestCase {
    use RefreshDatabase;
    public function test_login_screen_can_be_rendered(): void {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }
    public function test_users_can_authenticate_using_the_login_screen(): void {
        $user = User::factory()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticated();
        $response->assertRedirect('/');
    }
    public function test_buyers_return_to_the_previous_page_after_logging_in(): void {
        $user = User::factory()->create();
        $this->from(route('terms'))->get(route('login'))->assertOk();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('terms', absolute: false));
    }
    public function test_unverified_buyers_are_redirected_to_email_verification_after_login(): void {
        $user = User::factory()->unverified()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('verification.notice', absolute: false));
    }
    public function test_super_admins_are_redirected_to_the_admin_dashboard_after_login(): void {
        $user = User::factory()->superAdmin()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('admin.dashboard', absolute: false));
    }
    public function test_artisan_owners_without_completed_setup_are_redirected_to_setup_after_login(): void {
        $user = User::factory()->artisanWithoutSetup()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('artisan.setup', absolute: false));
    }
    public function test_unverified_artisan_owners_are_redirected_to_email_verification_after_login(): void {
        $user = User::factory()->artisanWithoutSetup()->unverified()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('verification.notice', absolute: false));
    }
    public function test_pending_artisan_owners_are_redirected_to_pending_after_login(): void {
        $user = User::factory()->artisanPending()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('artisan.pending', absolute: false));
    }
    public function test_approved_artisan_owners_are_redirected_to_dashboard_after_login(): void {
        $user = User::factory()->artisanApproved()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }
    public function test_pending_artisan_owners_cannot_access_seller_workspace_or_owner_only_seller_routes(): void {
        $user = User::factory()->artisanPending()->create();
        $this->actingAs($user)->get(route('orders.index'))->assertRedirect(route('artisan.pending'));
        $this->actingAs($user)->get(route('seller.subscription'))->assertRedirect(route('artisan.pending'));
    }
    public function test_artisan_owners_without_completed_setup_cannot_access_seller_workspace_or_owner_only_seller_routes(): void {
        $user = User::factory()->artisanWithoutSetup()->create();
        $this->actingAs($user)->get(route('products.index'))->assertRedirect(route('artisan.setup'));
        $this->actingAs($user)->get(route('seller.subscription'))->assertRedirect(route('artisan.setup'));
    }
    public function test_users_can_not_authenticate_with_invalid_password(): void {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        $this->assertGuest();
    }
    public function test_users_can_logout(): void {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->post('/logout');
        $this->assertGuest();
        $response->assertRedirect('/');
    }
    public function test_users_can_authenticate_with_remember_me(): void {
        $user = User::factory()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
        $guard = \Illuminate\Support\Facades\Auth::guard();
        $response->assertCookie($guard->getRecallerName());
        $this->assertAuthenticatedAs($user);
    }
    public function test_users_can_authenticate_with_case_insensitive_email(): void {
        $user = User::factory()->create(['email' => 'artisan.test@likhangkamay.com']);
        $response = $this->post('/login', ['email' => 'Artisan.Test@LikhangKamay.COM', 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/');
    }
}
