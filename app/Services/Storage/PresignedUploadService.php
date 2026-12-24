<?php
declare(strict_types=1);
namespace App\Services\Storage;
use Illuminate\Support\Facades\Storage;
class PresignedUploadService {
    public function createPresignedPut(string $diskName, string $key, string $contentType, string $localUploadRouteName, string $expires = '+20 minutes'): array {
        $driver = config("filesystems.disks.{$diskName}.driver");
        if ($driver === 's3') {
            $disk = Storage::disk($diskName);
            $client = $disk->getClient();
            $bucket = config("filesystems.disks.{$diskName}.bucket");
            $command = $client->getCommand('PutObject', ['Bucket' => $bucket, 'Key' => $key, 'ContentType' => $contentType]);
            $presignedRequest = $client->createPresignedRequest($command, $expires);
            $url = (string) $presignedRequest->getUri();
        } else { $url = route($localUploadRouteName) . '?key=' . urlencode($key); }
        return ['url' => $url, 'key' => $key, 'disk' => $diskName, 'contentType' => $contentType, 'is_direct_cloud' => $driver === 's3'];
    }
    public function isSafeKeyForPrefixes(string $key, array $allowedPrefixes): bool {
        if ($key === '' || str_contains($key, '..') || str_starts_with($key, '/')) { return false; }
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($key, rtrim($prefix, '/') . '/')) { return true; }
        }
        return false;
    }
    public function storeLocalStream(string $diskName, string $key, string $content): void { Storage::disk($diskName)->put($key, $content); }
}
