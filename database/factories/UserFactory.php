<?php
namespace Database\Factories;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory {
    protected static ?string $password;
    public function definition(): array {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();
        return [
            'name' => trim($firstName.' '.$lastName),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone_number' => '09' . fake()->numerify('#########'),
            'password' => static::$password ??= Hash::make(
                app()->environment('production')
                    ? Str::password(32)
                    : 'password'
            ),
            'remember_token' => Str::random(10),
        ];
    }
    public function unverified(): static { return $this->state(fn (array $attributes) => ['email_verified_at' => null]); }
    public function superAdmin(): static { return $this->state(fn (array $attributes) => ['role' => 'super_admin']); }
    public function artisanApproved(): static {
        return $this->state(fn (array $attributes) => [
            'role' => 'artisan',
            'shop_name' => substr(fake()->company(), 0, 18).' Pottery',
            'setup_completed_at' => now(),
            'artisan_status' => 'approved',
            'approved_at' => now(),
            'subscription_expires_at' => now()->addDays(30),
        ]);
    }
    public function artisanPending(): static {
        return $this->state(fn (array $attributes) => ['role' => 'artisan', 'shop_name' => substr(fake()->company(), 0, 18).' Pottery', 'setup_completed_at' => now(), 'artisan_status' => 'pending']);
    }
    public function artisanWithoutSetup(): static {
        return $this->state(fn (array $attributes) => ['role' => 'artisan', 'shop_name' => substr(fake()->company(), 0, 18).' Pottery', 'setup_completed_at' => null, 'artisan_status' => 'pending']);
    }
    public function staff(?User $sellerOwner = null): static {
        return $this->state(fn (array $attributes) => [
            'role' => 'staff',
            'seller_owner_id' => $sellerOwner?->id,
            'staff_role_preset_key' => 'custom',
            'staff_module_permissions' => ['overview' => true],
            'must_change_password' => false,
            'created_by_user_id' => $sellerOwner?->id,
        ]);
    }
    public function configure(): static {
        return $this->afterMaking(function (User $user) {
            if ($user->role === 'artisan' && ($user->artisan_status === 'approved' || $user->artisan_status === null)) {
                if (!array_key_exists('subscription_expires_at', $user->getAttributes())) { $user->subscription_expires_at = now()->addDays(30); }
            }
        })->afterCreating(function (User $user) {
            if ($user->role === 'artisan') { $user->complianceAgreements()->create(['document_type' => 'seller_terms', 'accepted_at' => now(), 'ip_address' => '127.0.0.1', 'user_agent' => 'Symfony/PHPUnit']); }
        });
    }
}
