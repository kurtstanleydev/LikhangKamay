<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
class PasswordResetLinkController extends Controller {
    public function create(): Response { return Inertia::render('Auth/ForgotPassword', ['status' => session('status')]); }
    public function store(Request $request): RedirectResponse {
        $request->validate(['email' => 'required|email']);
        try {
            $status = Password::sendResetLink(
                $request->only('email')
            );
        } catch (Throwable $exception) {
            Log::error('Password reset email failed to send.', ['email' => $request->input('email'), 'message' => $exception->getMessage()]);
            throw ValidationException::withMessages([
                'email' => ['Unable to send the reset email right now. Please try again in a moment.'],
            ]);
        }
        if ($status == Password::RESET_LINK_SENT) { return back()->with('status', __($status)); }
        throw ValidationException::withMessages([
            'email' => [trans($status)],
        ]);
    }
}
