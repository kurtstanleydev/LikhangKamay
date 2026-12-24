<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
class NewPasswordController extends Controller {
    public function create(Request $request): Response {
        $user = $request->email ? \App\Models\User::where('email', strtolower(trim((string) $request->email)))->first() : null;
        $isBusiness = $user ? !$user->isBuyer() : false;
        return Inertia::render('Auth/ResetPassword', ['email' => $request->email, 'token' => $request->route('token'), 'minLength' => $isBusiness ? 12 : 8]);
    }
    public function store(Request $request): RedirectResponse {
        $user = \App\Models\User::where('email', strtolower(trim((string) $request->email)))->first();
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', \App\Support\PasswordRules::forUser($user)],
        ]);
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill(['password' => Hash::make($request->password), 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            }
        );
        if ($status == Password::PASSWORD_RESET) { return redirect()->route('login')->with('status', __($status)); }
        throw ValidationException::withMessages([
            'email' => [trans($status)],
        ]);
    }
}
