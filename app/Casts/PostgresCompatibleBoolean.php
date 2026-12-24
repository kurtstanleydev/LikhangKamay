<?php
namespace App\Casts;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
class PostgresCompatibleBoolean implements CastsAttributes {
    public function __construct(private bool $preserveNull = false) {}
    public function get(Model $model, string $key, mixed $value, array $attributes): ?bool {
        if (is_null($value)) { return $this->preserveNull ? null : false; }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed {
        if ($value === null && $this->preserveNull) { return null; }
        if ($value instanceof \Illuminate\Contracts\Database\Query\Expression) {
            $rawVal = method_exists($value, 'getValue')
                ? $value->getValue($model->getConnection()->getQueryGrammar())
                : (string) $value;
            $boolVal = filter_var($rawVal, FILTER_VALIDATE_BOOLEAN);
        } else { $boolVal = filter_var($value, FILTER_VALIDATE_BOOLEAN); }
        if ($model->getConnection()->getDriverName() === 'pgsql') { return $boolVal ? 'true' : 'false'; }
        return $boolVal;
    }
    public static function dbVal(bool $value): mixed { return \Illuminate\Support\Facades\DB::raw($value ? 'true' : 'false'); }
}
