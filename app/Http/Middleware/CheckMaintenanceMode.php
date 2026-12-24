<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use App\Facades\Settings;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
class CheckMaintenanceMode {
    public function handle(Request $request, Closure $next): Response {
        $maintenanceEnabled = Settings::get('maintenance_mode', false);
        if ($maintenanceEnabled) {
            $user = $request->user();
            if ($user && $user->role === 'super_admin') { return $next($request); }
            if ($request->routeIs('admin.settings.*') || $request->routeIs('login') || $request->routeIs('logout')) { return $next($request); }
            if ($request->expectsJson() || $request->header('X-Inertia')) { return Inertia::render('Consumer/Maintenance')->toResponse($request)->setStatusCode(503); }
            return response()->view('maintenance', [], 503);
        }
        return $next($request);
    }
}
