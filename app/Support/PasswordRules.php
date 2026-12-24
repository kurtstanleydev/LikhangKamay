<?php
namespace App\Support;
use App\Models\User;
use Illuminate\Validation\Rules\Password;
class PasswordRules {
    public static function buyer(): Password { return Password::min(8); }
    public static function business(): Password {
        $rule = Password::min(12);
        return app()->isProduction()
            ? $rule->letters()->mixedCase()->numbers()->symbols()->uncompromised()
            : $rule;
    }
    public static function forRole(?string $role = null): Password {
        return in_array($role, ['artisan', 'staff', 'admin', 'super_admin'], true)
            ? self::business()
            : self::buyer();
    }
    public static function forUser(?User $user = null): Password {
        if (!$user) { return self::buyer(); }
        return !$user->isBuyer()
            ? self::business()
            : self::buyer();
    }
}
