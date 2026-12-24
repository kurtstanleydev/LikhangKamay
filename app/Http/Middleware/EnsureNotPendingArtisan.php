<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
class EnsureNotPendingArtisan {
    public function handle(Request $request, Closure $next): Response {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->isArtisan() && !$user->isApproved()) {
                if ($request->isMethod('get')) {
                    if ($user->setup_completed_at === null || $user->isRejected()) { return redirect()->route('artisan.setup'); }
                    return redirect()->route('artisan.pending');
                }
                abort(403, 'Your account is not approved to perform this action.');
            }
        }
        return $next($request);
    }
}
