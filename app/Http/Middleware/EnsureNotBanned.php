<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class EnsureNotBanned
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            
            // Resolve employing artisan's banned state if the user is staff (cached to avoid lazy-loading full User row)
            $ownerBanned = false;
            if ($user->isStaff() && $user->seller_owner_id) {
                if ($user->relationLoaded('sellerOwner')) {
                    $ownerBanned = $user->sellerOwner?->banned_at !== null;
                } else {
                    $ownerId = (int) $user->seller_owner_id;
                    $ownerBanned = (bool) Cache::remember(
                        "user_{$ownerId}_is_banned",
                        60,
                        fn () => User::withTrashed()
                            ->where('id', $ownerId)
                            ->whereNotNull('banned_at')
                            ->exists()
                    );
                }
            }
            
            if ($user->banned_at !== null || $ownerBanned) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'email' => 'This account has been suspended or deactivated.'
                ]);
            }
        }

        return $next($request);
    }
}
