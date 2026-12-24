import { router } from '@inertiajs/react';
/**
 * Progressive View Transitions helper for Inertia navigation.
 * Uses document.startViewTransition() when supported and reduced-motion is not requested,
 * falling back seamlessly to standard Inertia router.visit().
 */
export function supportsViewTransitions() {
    if (typeof document === 'undefined' || typeof document.startViewTransition !== 'function') { return false; }
    if (typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) { return false; }
    return true;
}
export function visitWithViewTransition(url, options = {}) {
    if (!url) return;
    if (!supportsViewTransitions()) {
        router.visit(url, options);
        return;
    }
    try {
        document.startViewTransition(() => { router.visit(url, options); });
    } catch { router.visit(url, options); }
}