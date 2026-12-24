<?php
namespace App\Traits;
use App\Services\StorageUrl;
trait HasTransformableImages {
    public function getTransformedUrl(?string $path, array $options = []): ?string { return StorageUrl::url($path); }
}
