<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class XssSanitization {
    private const EXCLUDED_KEYS = ['password', 'password_confirmation', 'current_password', 'new_password', 'new_password_confirmation'];
    public function handle(Request $request, Closure $next): Response {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) { return $next($request); }
        $input = $request->all();
        if (empty($input)) { return $next($request); }
        array_walk_recursive($input, function (&$value, $key) {
            if (is_string($value) && !in_array((string) $key, self::EXCLUDED_KEYS, true)) { $value = strip_tags($value); }
        });
        $request->merge($input);
        return $next($request);
    }
}
