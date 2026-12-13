<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;

use App\Http\Controllers\Concerns\InteractsWithSellerContext;
use App\Http\Controllers\Concerns\HandlesThreeDModelBundles;
use App\Http\Controllers\Concerns\ValidatesThreeDModelUploads;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ThreeDManagerController extends Controller
{
    use InteractsWithSellerContext;
    use HandlesThreeDModelBundles;
    use ValidatesThreeDModelUploads;

    private const MAX_STORAGE_BYTES = 524288000;

    public function index()
    {
        $sellerId = $this->sellerOwnerId();

        $models = Product::where('user_id', $sellerId)
            ->whereNotNull('model_3d_path')
            ->where('model_3d_path', '!=', '')
            ->select(['id', 'name', 'model_3d_path', 'cover_photo_path', 'status', 'height', 'width', 'updated_at'])
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(function ($product) {
                $sizeBytes = $this->getFileSizeBytes($product->model_3d_path);

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'url' => \App\Services\StorageUrl::url($product->model_3d_path),
                    'thumbnail' => \App\Services\StorageUrl::url($product->cover_photo_path),
                    'status' => $product->status,
                    'height' => $product->height,
                    'width' => $product->width,
                    'date' => $product->updated_at->format('M d, Y'),
                    'size' => $this->formatBytes($sizeBytes),
                    'size_bytes' => $sizeBytes,
                ];
            });

        $totalSize = (int) $models->sum('size_bytes');

        $usagePercent = min(100, ($totalSize / self::MAX_STORAGE_BYTES) * 100);

        $availableProducts = Product::where('user_id', $sellerId)
            ->select(['id', 'name', 'model_3d_path'])
            ->orderBy('name')
            ->get();

        return Inertia::render('Seller/Catalog/ThreeDManager', [
            'models' => $models,
            'products' => $availableProducts,
            'storage' => [
                'used' => $this->formatBytes($totalSize),
                'max' => '500MB',
                'percent' => round($usagePercent),
            ],
        ]);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'model' => $this->threeDModelUploadRules(required: true),
            ...$this->threeDModelAssetRules('model_assets', 'model_asset_paths'),
            'product_id' => 'required|exists:products,id',
        ]);

        $product = Product::where('id', $request->product_id)
            ->where('user_id', $this->sellerOwnerId())
            ->firstOrFail();

        if (is_string($request->input('model')) && filled($request->input('model'))) {
            $incomingBytes = $this->getFileSizeBytes($request->input('model'));
        } else {
            $this->validateThreeDModelBundle($request, 'model', 'model_assets', 'model_asset_paths');
            $incomingBytes = $this->getThreeDModelUploadSizeBytes($request, 'model', 'model_assets');
        }

        $existingBytes = $this->getFileSizeBytes($product->model_3d_path);
        $currentUsage = Product::where('user_id', $this->sellerOwnerId())
            ->whereNotNull('model_3d_path')
            ->get()
            ->sum(fn (Product $existingProduct) => $this->getFileSizeBytes($existingProduct->model_3d_path));

        if (($currentUsage - $existingBytes + $incomingBytes) > self::MAX_STORAGE_BYTES) {
            return back()->withErrors([
                'model' => 'Uploading this 3D model would exceed your 500MB 3D storage limit.',
            ]);
        }

        if ($product->model_3d_path) {
            $this->deleteStoredThreeDModel($product->model_3d_path);
        }

        if (is_string($request->input('model')) && filled($request->input('model'))) {
            $path = $request->input('model');
        } else {
            $path = $this->storeThreeDModelBundle($request, 'model', 'model_assets', 'model_asset_paths');
        }
        $product->update(['model_3d_path' => $path]);

        return back()->with('success', '3D model uploaded successfully!');
    }

    public function destroy(Product $product)
    {
        $this->authorizeSellerOwnership($product->user_id);
        $wasActive = $product->status === 'Active';

        if ($product->model_3d_path) {
            $this->deleteStoredThreeDModel($product->model_3d_path);
            $product->update([
                'model_3d_path' => null,
                'status' => $wasActive ? 'Draft' : $product->status,
            ]);
        }

        return back()->with('success', $wasActive
            ? '3D model removed. The product was moved to Draft until a new 3D model is uploaded.'
            : '3D model removed.');
    }

    private function getFileSize(?string $path): string
    {
        $bytes = $this->getFileSizeBytes($path);

        return $this->formatBytes($bytes);
    }

    private function getFileSizeBytes(?string $path): int
    {
        return $this->getStoredThreeDModelSizeBytes($path);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . 'MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . 'KB';
        }

        return $bytes . 'B';
    }

    public function presign(Request $request)
    {
        $request->validate([
            'filename' => 'required|string',
            'contentType' => 'required|string',
        ]);

        $filename = $request->input('filename');
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $contentType = $extension === 'glb'
            ? 'model/gltf-binary'
            : ($extension === 'gltf' ? 'model/gltf+json' : ($request->input('contentType') ?: 'application/octet-stream'));

        if (!in_array($extension, ['glb', 'gltf', 'bin'], true)) {
            return response()->json(['error' => 'Invalid file type'], 400);
        }

        $key = 'products/models/' . \Illuminate\Support\Str::uuid() . '.' . $extension;
        $presign = app(\App\Services\Storage\PresignedUploadService::class)->createPresignedPut(
            diskName: 'public',
            key: $key,
            contentType: $contentType,
            localUploadRouteName: '3d.local-upload'
        );

        return response()->json([
            'url' => $presign['url'],
            'key' => $presign['key'],
            'contentType' => $presign['contentType'],
        ]);
    }

    public function localUpload(Request $request)
    {
        $key = (string) $request->query('key');
        $uploadService = app(\App\Services\Storage\PresignedUploadService::class);
        if (!$uploadService->isSafeKeyForPrefixes($key, ['products/models', 'shops'])) {
            return response()->json(['error' => 'Missing or invalid key parameter'], 400);
        }

        $content = $request->getContent();
        if (empty($content)) {
            return response()->json(['error' => 'No content received'], 400);
        }

        $uploadService->storeLocalStream('public', $key, $content);

        return response()->json(['success' => true]);
    }
}
