<?php
namespace App\Traits;
use Illuminate\Database\Eloquent\Builder;
trait Searchable {
    public function scopeSearch(Builder $query, string $search, array $columns = ['name', 'description']) {
        if (empty($search)) { return $query; }
        $search = trim($search);
        $connection = $query->getConnection();
        $driver = $connection->getDriverName();
        if ($driver === 'pgsql') {
            $terms = array_values(array_filter(
                array_map(fn($t) => preg_replace('/[^a-zA-Z0-9]/', '', $t), explode(' ', $search)),
                fn($t) => $t !== ''
            ));
            $prefixQuery = !empty($terms) ? implode(' & ', array_map(fn($t) => $t . ':*', $terms)) : null;
            return $query->where(function ($q) use ($columns, $search, $prefixQuery) {
                if (!empty($prefixQuery)) {
                    $model = $q->getModel();
                    $useSearchVector = ($model instanceof \App\Models\Product && empty(array_diff($columns, ['name', 'description', 'category'])));
                    if ($useSearchVector) {
                        $q->whereRaw("search_vector @@ to_tsquery('english', ?)", [$prefixQuery]);
                    } else {
                        $columnsString = implode(" || ' ' || ", array_map(fn($col) => "COALESCE($col, '')", $columns));
                        $q->whereRaw("to_tsvector('english', $columnsString) @@ to_tsquery('english', ?)", [$prefixQuery]);
                    }
                }
                foreach ($columns as $column) {
                    $q->orWhere($column, 'ILIKE', "%{$search}%");
                }
            });
        }
        if ($driver === 'mysql') {
            return $query->where(function ($q) use ($search, $columns) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }
        return $query->where(function ($q) use ($search, $columns) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', "%{$search}%");
            }
        });
    }
}
