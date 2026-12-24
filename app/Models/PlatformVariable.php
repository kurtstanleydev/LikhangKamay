<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PlatformVariable extends Model {
    protected $fillable = ['key', 'value', 'type', 'description'];
    protected static function booted(): void {
        $clearCache = static function (): void {
            if (app()->bound('system.settings')) { app('system.settings')->clearMemoryCache(); }
        };
        static::saved($clearCache);
        static::deleted($clearCache);
    }
}
