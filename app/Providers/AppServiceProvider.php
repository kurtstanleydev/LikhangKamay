<?php
namespace App\Providers;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider {
    public function register(): void {
        $this->app->scoped('system.settings', function ($app) {
            return new \App\Services\SystemSettingsService();
        });
        $this->app->scoped(\App\Services\SellerEntitlementService::class);
        $this->app->scoped(\App\Services\PolicyService::class);
        $this->app->scoped(\App\Support\SchemaCapabilities::class);
    }
    public function boot(): void {
        \Illuminate\Support\Facades\Gate::before(function ($user, $ability) {
            if ($user && method_exists($user, 'isAdmin') && $user->isAdmin()) { return true; }
        });
        \Illuminate\Support\Facades\Gate::define('admin-action', [\App\Policies\AdminPolicy::class, 'adminAction']);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Payroll::class, \App\Policies\PayrollPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\StockRequest::class, \App\Policies\StockRequestPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Product::class, \App\Policies\ProductPolicy::class);
        try {
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            $isLightweightEndpoint = !$this->app->runningInConsole() && ($requestUri === '/ping' || str_starts_with($requestUri, '/media/'));
            $isCacheCommand = $this->app->runningInConsole() && in_array($_SERVER['argv'][1] ?? '', ['config:cache', 'config:clear', 'package:discover', 'optimize:clear', 'route:list', 'route:cache', 'route:clear', 'platform:audit']);
            if (!$isCacheCommand && !$isLightweightEndpoint) {
                $settings = app('system.settings');
                $platformName = $settings->get('platform_name');
                if ($platformName) { config(['app.name' => $platformName]); }
                $mailDriver = $settings->get('mail_driver');
                if ($mailDriver) { config(['mail.default' => $mailDriver]); }
                $resendApiKey = $settings->get('resend_api_key');
                if ($resendApiKey) { config(['services.resend.key' => $resendApiKey]); }
                $fromAddress = $settings->get('mail_from_address') ?: config('mail.from.address', 'noreply@likhangkamay.app');
                $fromName = $settings->get('mail_from_name') ?: config('mail.from.name', 'LikhangKamay');
                config(['mail.from.address' => $fromAddress, 'mail.from.name' => $fromName]);
                $mailHost = $settings->get('mail_host');
                if ($mailHost) {
                    config([
                        'mail.mailers.smtp.host' => $mailHost,
                        'mail.mailers.smtp.port' => $settings->get('mail_port', '2525'),
                        'mail.mailers.smtp.encryption' => $settings->get('mail_encryption', 'tls'),
                        'mail.mailers.smtp.username' => $settings->get('mail_username'),
                        'mail.mailers.smtp.password' => $settings->get('mail_password'),
                    ]);
                }
            }
        } catch (\Throwable $e) {
        }
        if ($this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
            $tmpStorage = '/tmp/storage/framework';
            foreach (['views', 'cache/data', 'sessions'] as $sub) {
                $dir = $tmpStorage . '/' . $sub;
                if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
            }
            $tmpPrivate = '/tmp/storage/app/private';
            if (!is_dir($tmpPrivate)) { @mkdir($tmpPrivate, 0755, true); }
            $localRoot = config('filesystems.disks.local.root');
            if (!$localRoot || $localRoot === storage_path('app/private')) { $localRoot = $tmpPrivate; }
            config([
                'view.compiled' => $tmpStorage . '/views',
                'cache.stores.file.path' => $tmpStorage . '/cache/data',
                'cache.stores.file.lock_path' => $tmpStorage . '/cache/data',
                'session.files' => $tmpStorage . '/sessions',
                'filesystems.disks.local.root' => $localRoot,
            ]);
            if (config('filesystems.disks.public.driver') === 's3' || config('filesystems.default') === 's3') { config(['filesystems.default' => 's3']); }
        }
        Vite::prefetch(concurrency: 3);
        \App\Models\Review::observe(\App\Observers\ReviewObserver::class);
        \App\Models\ReviewDispute::observe(\App\Observers\ReviewDisputeObserver::class);
        \App\Models\Product::observe(\App\Observers\ProductObserver::class);
        \App\Models\Order::observe(\App\Observers\OrderAuditObserver::class);
        \Illuminate\Support\Facades\Event::listen(\App\Events\ShopSettingsUpdated::class, \App\Listeners\LogShopSettingsUpdated::class);
        \Illuminate\Support\Facades\Event::listen(\App\Events\ProductWholesaleSettingsUpdated::class, \App\Listeners\LogProductWholesaleSettingsUpdated::class);
        \Illuminate\Validation\Rules\Password::defaults(function () {
            return \App\Support\PasswordRules::buyer();
        });
        \Illuminate\Support\Facades\RateLimiter::for('marketplace.search', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('bulk.ops', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('admin.heavy', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('login', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by($request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('checkout.initiate', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('reviews.submit', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(6)->by($request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('chat.message', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('auth.resend_code', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(3)->by($request->ip());
        });
    }
}
