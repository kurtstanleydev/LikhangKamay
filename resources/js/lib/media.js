const SUPABASE_PUBLIC_MEDIA_RE = /^https?:\/\/[a-z0-9-]+\.supabase\.co\/storage\/v1\/object\/public\/likhangkamay-media\/(.+)$/i;
const LOCAL_DEV_STORAGE_RE = /^https?:\/\/(?:localhost|127\.0\.0\.1|\[::1\]|[a-z0-9-]+\.(?:test|local))(?::\d+)?(\/(?:storage|media|models|images|demo)\/.+)$/i;
function isLocalDevHost(hostname) {
    const host = (hostname || '').toLowerCase();
    return host === 'localhost' || host === '127.0.0.1' || host === '[::1]' || host.endsWith('.test') || host.endsWith('.local');
}
function shouldUseSameOriginMediaProxy() {
    if (typeof window === 'undefined' || !window.location?.hostname) { return false; }
    return !isLocalDevHost(window.location.hostname);
}
/**
 * Rewrite direct Supabase public bucket URLs to the same-origin Vercel edge proxy (/media/*)
 * on deployed environments so ISP blocks against *.supabase.co never break images or 3D models.
 * Also normalizes cross-host local dev storage URLs (e.g. likhangkamay.test -> same-origin /storage/*)
 * so WebGL/GLTFLoader XHR fetches never fail CORS when served from 127.0.0.1:8000 or localhost.
 *
 * @param {string} url
 * @param {boolean} [forceProxy]
 * @returns {string}
 */
export function rewriteProxiedStorageUrl(url, forceProxy = shouldUseSameOriginMediaProxy()) {
    if (!url || typeof url !== 'string') { return url; }
    if (typeof window !== 'undefined' && isLocalDevHost(window.location?.hostname)) {
        const localMatch = url.match(LOCAL_DEV_STORAGE_RE);
        if (localMatch?.[1]) { return localMatch[1]; }
    }
    if (!forceProxy) { return url; }
    const match = url.match(SUPABASE_PUBLIC_MEDIA_RE);
    if (!match || !match[1]) { return url; }
    return `/media/${match[1].replace(/^\/+/, '')}`;
}
/**
 * Resolve any media asset path (image, 3D GLB/GLTF, document) into a browser-accessible URL.
 *
 * @param {string|null|undefined} path
 * @param {string|null} fallback
 * @returns {string|null}
 */
export function resolveMediaUrl(path, fallback = null) {
    if (!path || typeof path !== 'string' || path.trim() === '') { return fallback; }
    const trimmed = path.trim();
    if (
        trimmed.startsWith('http://') ||
        trimmed.startsWith('https://') ||
        trimmed.startsWith('data:') ||
        trimmed.startsWith('blob:')
    ) { return rewriteProxiedStorageUrl(trimmed); }
    if (trimmed.startsWith('/')) { return trimmed; }
    if (
        trimmed.startsWith('images/') ||
        trimmed.startsWith('models/') ||
        trimmed.startsWith('build/') ||
        trimmed.startsWith('demo/') ||
        trimmed.startsWith('media/')
    ) {
        return `/${trimmed}`;
    }
    if (trimmed.startsWith('storage/')) {
        return `/${trimmed}`;
    }
    return `/storage/${trimmed}`;
}
/**
 * Resolve any image path into a fully qualified, browser-accessible URL.
 * Safely handles:
 * - Full URLs ('http://', 'https://') with automatic same-origin proxy rewriting for Supabase media
 * - Inline data URLs ('data:') and local blob URLs ('blob:')
 * - Root-relative web paths ('/images/...', '/storage/...', '/media/...', '/models/...')
 * - Relative public asset paths ('images/...', 'models/...')
 * - Relative storage upload paths ('products/...', 'avatars/...')
 * - Missing, null, or empty string values with a reliable fallback
 *
 * @param {string|null|undefined} path
 * @param {string} fallback
 * @returns {string}
 */
export function resolveImageUrl(path, fallback = '/images/placeholder.svg') { return resolveMediaUrl(path, fallback); }