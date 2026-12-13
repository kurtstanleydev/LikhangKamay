<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Request-scoped + single-cache-key memoizer for Schema::hasTable / Schema::hasColumn checks.
 * Prevents repeated information_schema / pragma_table_xinfo round-trips across requests while
 * seamlessly bypassing the persistent cache whenever Schema is mocked in tests.
 */
class SchemaCapabilities
{
    private const CACHE_KEY = 'app_schema_capabilities_v1';
    private const COLUMNS_CACHE_KEY = 'app_schema_columns_v1';
    private const CACHE_TTL = 86400;

    /** @var array<string, bool>|null */
    private ?array $map = null;

    /** @var array<string, array<int, string>>|null */
    private ?array $columnsMap = null;

    private bool $dirty = false;

    public static function instance(): self
    {
        return app(self::class);
    }

    public static function hasTable(string $table, ?string $connection = null): bool
    {
        return self::instance()->checkTable($table, $connection);
    }

    public static function hasColumn(string $table, string $column, ?string $connection = null): bool
    {
        return self::instance()->checkColumn($table, $column, $connection);
    }

    public static function hasColumns(string $table, array $columns, ?string $connection = null): bool
    {
        foreach ($columns as $column) {
            if (!self::hasColumn($table, $column, $connection)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    public static function getColumnListing(string $table, ?string $connection = null): array
    {
        return self::instance()->columnListing($table, $connection);
    }

    /**
     * @return array<int, string>
     */
    public function columnListing(string $table, ?string $connection = null): array
    {
        $connKey = $connection ?? (string) config('database.default', 'default');
        $key = "{$connKey}:{$table}";

        if ($this->columnsMap === null) {
            if ($this->isMocked()) {
                $this->columnsMap = [];
            } else {
                $cached = rescue(fn () => Cache::get(self::COLUMNS_CACHE_KEY), null, report: false);
                $this->columnsMap = is_array($cached) ? $cached : [];
            }
        }

        if (array_key_exists($key, $this->columnsMap) && !empty($this->columnsMap[$key])) {
            return $this->columnsMap[$key];
        }

        $columns = rescue(
            fn () => $this->runSavepointSafe(
                fn () => $connection
                    ? Schema::connection($connection)->getColumnListing($table)
                    : Schema::getColumnListing($table)
            ),
            [],
            report: false
        );

        if (is_array($columns) && !empty($columns)) {
            $this->columnsMap[$key] = array_values($columns);
            if (!$this->isMocked()) {
                rescue(fn () => Cache::put(self::COLUMNS_CACHE_KEY, $this->columnsMap, self::CACHE_TTL), null, report: false);
            }
            return $this->columnsMap[$key];
        }

        return [];
    }

    public function checkTable(string $table, ?string $connection = null): bool
    {
        $connKey = $connection ?? (string) config('database.default', 'default');
        $key = "t:{$connKey}:{$table}";

        $this->hydrate();
        if (array_key_exists($key, $this->map)) {
            return $this->map[$key];
        }

        $exists = (bool) rescue(
            fn () => $this->runSavepointSafe(
                fn () => $connection
                    ? Schema::connection($connection)->hasTable($table)
                    : Schema::hasTable($table)
            ),
            false,
            report: false
        );

        $this->map[$key] = $exists;
        $this->persistIfSafe($exists);

        return $exists;
    }

    public function checkColumn(string $table, string $column, ?string $connection = null): bool
    {
        $connKey = $connection ?? (string) config('database.default', 'default');
        $key = "c:{$connKey}:{$table}.{$column}";

        $this->hydrate();
        if (array_key_exists($key, $this->map)) {
            return $this->map[$key];
        }

        $exists = (bool) rescue(
            fn () => $this->runSavepointSafe(
                fn () => $connection
                    ? Schema::connection($connection)->hasColumn($table, $column)
                    : Schema::hasColumn($table, $column)
            ),
            false,
            report: false
        );

        $this->map[$key] = $exists;
        $this->persistIfSafe($exists);

        return $exists;
    }

    public function flush(): void
    {
        $this->map = null;
        $this->columnsMap = null;
        $this->dirty = false;
        rescue(fn () => Cache::forget(self::CACHE_KEY), null, report: false);
        rescue(fn () => Cache::forget(self::COLUMNS_CACHE_KEY), null, report: false);
    }

    private function runSavepointSafe(callable $callback): mixed
    {
        return DB::transactionLevel() > 0
            ? DB::transaction($callback)
            : $callback();
    }

    private function isMocked(): bool
    {
        try {
            $root = Schema::getFacadeRoot();
            return $root instanceof \Mockery\MockInterface;
        } catch (\Throwable) {
            return false;
        }
    }

    private function hydrate(): void
    {
        if ($this->map !== null) {
            return;
        }

        if ($this->isMocked()) {
            $this->map = [];
            return;
        }

        $cached = rescue(fn () => Cache::get(self::CACHE_KEY), null, report: false);
        $this->map = is_array($cached) ? $cached : [];
    }

    private function persistIfSafe(bool $exists): void
    {
        // Only persist positive schema detections to shared cache so missing-table tests or pre-migration states stay dynamic
        if (!$exists || $this->isMocked()) {
            return;
        }

        $this->dirty = true;
        $persisted = array_filter($this->map ?? [], static fn (bool $v) => $v === true);
        rescue(fn () => Cache::put(self::CACHE_KEY, $persisted, self::CACHE_TTL), null, report: false);
    }
}
