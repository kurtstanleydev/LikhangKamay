<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class UpdateLastSeen {
    public function handle(Request $request, Closure $next) {
        try {
            if (Auth::check()) {
                $user = Auth::user();
                if ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinutes(15))) { $user->forceFill(['last_seen_at' => now()])->saveQuietly(); }
            }
        } catch (\Throwable $e) {
        }
        return $next($request);
    }
}
