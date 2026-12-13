<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Services\StorageUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ImageProxyController extends Controller
{
    /**
     * Serve or redirect trusted relative storage image paths safely.
     * Usage: /img/proxy?src=avatars/1.jpg
     */
    public function proxy(Request $request)
    {
        $src = $request->query('src');
        if (!$src || !is_string($src)) {
            abort(400, 'Missing or invalid src parameter');
        }

        // Prevent open redirects, SSRF, and directory traversal
        if (preg_match('/^(?:https?:|\/\/|[a-z0-9+.-]+:|\.\.)/i', $src) || str_contains($src, '..')) {
            abort(400, 'Invalid or untrusted image source path');
        }

        // Remove /storage/ prefix if present to get relative path
        $path = ltrim(str_replace('/storage/', '', $src), '/');
        if ($path === '') {
            abort(400, 'Invalid image path');
        }

        // Fast redirect for cloud object storage (S3/R2/Supabase via /media proxy)
        if (config('filesystems.default') === 's3' || config('filesystems.disks.public.driver') === 's3') {
            $fallbackUrl = StorageUrl::url($path);
            return redirect($fallbackUrl ?: ('/storage/' . $path));
        }

        $disk = Storage::disk('public');
        if (!$disk->exists($path)) {
            abort(404, 'Image not found');
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
