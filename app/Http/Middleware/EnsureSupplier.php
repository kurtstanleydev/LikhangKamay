<?php
declare(strict_types=1);
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
class EnsureSupplier {
    public function handle(Request $request, Closure $next): Response {
        $user = Auth::user();
        if (!$user || !$user->isSupplier()) { abort(403, 'Unauthorized. Dedicated supplier access only.'); }
        if (is_null($user->setup_completed_at)) {
            if ($request->routeIs('supplier.setup') || $request->routeIs('supplier.setup.store')) { return $next($request); }
            return redirect()->route('supplier.setup');
        }
        if ($user->artisan_status === 'rejected') {
            if ($request->routeIs('supplier.setup') || $request->routeIs('supplier.setup.store') || $request->routeIs('supplier.pending')) { return $next($request); }
            return redirect()->route('supplier.pending');
        }
        if (!$user->isApproved()) {
            if ($request->routeIs('supplier.pending')) { return $next($request); }
            return redirect()->route('supplier.pending');
        }
        if ($request->routeIs('supplier.setup') || $request->routeIs('supplier.pending')) { return redirect()->route('supplier.dashboard'); }
        return $next($request);
    }
}
