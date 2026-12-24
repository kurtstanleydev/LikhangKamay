/**
 * Form ergonomics & accessibility helpers.
 */
/**
 * Automatically smooth-scrolls to and focuses the first invalid form input.
 * 
 * @param {Record<string, string>|null} [errors=null] - Validation error dictionary from Inertia
 * @param {HTMLElement|Document} [container=document] - Optional container to scope search
 */
export function scrollToFirstError(errors = null, container = typeof document !== 'undefined' ? document : null) {
    if (!container || typeof window === 'undefined') return;
    setTimeout(() => {
        let firstInvalidElement = null;
        if (errors && typeof errors === 'object' && Object.keys(errors).length > 0) {
            for (const key of Object.keys(errors)) {
                try {
                    const el = container.querySelector(
                        `[name="${key}"], #${CSS.escape(key)}, [data-error-field="${key}"], [aria-describedby*="${key}"]`
                    );
                    if (el && typeof el.focus === 'function') {
                        firstInvalidElement = el;
                        break;
                    }
                } catch { /* noop */ }
            }
        }
        if (!firstInvalidElement) { firstInvalidElement = container.querySelector('[aria-invalid="true"], :invalid, .is-invalid, [data-invalid="true"]'); }
        if (!firstInvalidElement) {
            const errorMsg = container.querySelector('.text-red-500, .text-rose-600, .text-red-600, .text-danger, [role="alert"]');
            if (errorMsg) {
                const parent = errorMsg.closest('div, label, fieldset, tr');
                if (parent) { firstInvalidElement = parent.querySelector('input, select, textarea, button'); }
            }
        }
        if (firstInvalidElement) {
            firstInvalidElement.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
            setTimeout(() => {
                if (typeof firstInvalidElement.focus === 'function') {
                    firstInvalidElement.focus({ preventScroll: true });
                }
            }, 300);
        }
    }, 60);
}