<?php
namespace App\Services;
use App\Models\PlatformVariable;
use Illuminate\Support\Facades\Cache;
class SystemSettingsService {
    protected ?array $memoizedSettings = null;
    protected function getAllSettings(): array {
        if ($this->memoizedSettings !== null) { return $this->memoizedSettings; }
        try {
            return $this->memoizedSettings = Cache::remember('all_platform_settings', 3600, function () {
                return PlatformVariable::all()->mapWithKeys(function ($variable) {
                    return [$variable->key => ['value' => $variable->value, 'type' => $variable->type]];
                })->toArray();
            });
        } catch (\Throwable $e) {
            return [];
        }
    }
    public function get(string $key, mixed $default = null): mixed {
        $all = $this->getAllSettings();
        if (!array_key_exists($key, $all)) { return $default; }
        return $this->castValue($all[$key]['value'], $all[$key]['type']) ?? $default;
    }
    public function set(string $key, mixed $value, string $type = 'string', ?string $description = null): PlatformVariable {
        $dbValue = (is_array($value) || is_object($value)) ? json_encode($value) : (string) $value;
        $variable = PlatformVariable::updateOrCreate(
            ['key' => $key],
            ['value' => $dbValue, 'type' => $type, 'description' => $description ?? PlatformVariable::where('key', $key)->value('description')]
        );
        $this->memoizedSettings = null;
        Cache::forget('all_platform_settings');
        Cache::forget('inertia_platform_branding_payload');
        Cache::forget('subscription_tier_catalog_payload');
        Cache::forget("platform_setting_{$key}");
        if (in_array($key, ['platform_name', 'platform_logo'])) { Cache::forget($key); }
        return $variable;
    }
    public function clearMemoryCache(): void { $this->memoizedSettings = null; }
    protected function castValue(?string $value, string $type): mixed {
        if ($value === null) { return null; }
        return match ($type) {
            'integer', 'int' => (int) $value,
            'boolean', 'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'json', 'array' => json_decode($value, true),
            'float', 'double', 'decimal' => (float) $value,
            default => $value,
        };
    }
}
