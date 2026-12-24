<?php
namespace App\Services\Catalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
class ProductMediaService {
    public function resizeAndSave(UploadedFile $file, string $path): string {
        try {
            return $file->store($path, 'public');
        } catch (\Exception $e) {
            Log::error("Image storage failed: " . $e->getMessage());
            return $file->store($path, 'public');
        }
    }
    public function deleteCoverPhoto(?string $path): void {
        if ($path) { Storage::disk('public')->delete($path); }
    }
    public function deleteGalleryPhotos(array $paths): void {
        foreach ($paths as $path) { Storage::disk('public')->delete($path); }
    }
    public function handleGallery(?array $newFiles, array $retainedPaths = [], array $originalPaths = []): array {
        $deletedPaths = array_diff($originalPaths, $retainedPaths);
        $this->deleteGalleryPhotos($deletedPaths);
        $galleryPaths = $retainedPaths;
        if ($newFiles) {
            foreach ($newFiles as $file) {
                if ($file instanceof UploadedFile) { $galleryPaths[] = $this->resizeAndSave($file, 'products/gallery'); }
            }
        }
        return $galleryPaths;
    }
}
