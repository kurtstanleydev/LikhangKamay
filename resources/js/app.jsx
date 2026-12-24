import '../css/app.css';
import './bootstrap';
import { ToastProvider } from '@/Components/ToastContext';
import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import ErrorBoundary from '@/Components/ErrorBoundary';
import { scrollToFirstError } from '@/lib/formHelpers';
import NetworkStatusBanner from '@/Components/Common/NetworkStatusBanner';
// Global listener to automatically smooth-scroll to first invalid input on validation failures
router.on('error', (event) => {
    const errors = event?.detail?.errors || event?.errors || null;
    scrollToFirstError(errors);
});
router.on('invalid', (event) => {
    const status = event?.detail?.response?.status;
    if (status === 419) {
        event.preventDefault();
        window.location.reload();
    } else if (status === 429) {
        event.preventDefault();
        const retryAfter = event?.detail?.response?.headers?.['retry-after'] || 60;
        window.dispatchEvent(
            new CustomEvent('app-toast', {
                detail: {
                    type: 'warning',
                    message: `Too many requests. Please wait ${retryAfter} seconds before trying again.`,
                },
            })
        );
    }
});
if (typeof window !== 'undefined') {
    const VITE_RELOAD_KEY = 'vite_preload_reloaded';
    window.addEventListener('vite:preloadError', (event) => {
        event.preventDefault();
        if (typeof navigator !== 'undefined' && !navigator.onLine) { return; }
        try {
            const hasReloaded = sessionStorage.getItem(VITE_RELOAD_KEY);
            if (!hasReloaded) {
                sessionStorage.setItem(VITE_RELOAD_KEY, 'true');
                window.location.reload();
                return;
            }
        } catch { /* noop */ }
        console.error('Dynamic chunk failed to load after reload retry:', event?.payload || event);
    });
    router.on('success', () => {
        try {
            sessionStorage.removeItem(VITE_RELOAD_KEY);
        } catch { /* noop */ }
    });
}
if (typeof document !== 'undefined') {
    let lastActiveTime = Date.now();
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            if (typeof sessionStorage !== 'undefined') {
                try {
                    sessionStorage.removeItem('vite_preload_reloaded');
                } catch { /* noop */ }
            }
            const idleMinutes = (Date.now() - lastActiveTime) / 60000;
            if (idleMinutes > 20) {
                if (window.axios) {
                    window.axios.get('/ping').catch(() => {});
                }
            }
            lastActiveTime = Date.now();
        } else { lastActiveTime = Date.now(); }
    });
}
const appName = import.meta.env.VITE_APP_NAME || 'LikhangKamay';
const initSentryDeferred = () => {
    const dsn = import.meta.env.VITE_SENTRY_DSN_PUBLIC;
    if (!dsn) return;
    const loadSentry = () => {
        import('@sentry/react')
            .then((Sentry) => {
                Sentry.init({
                    dsn,
                    integrations: [Sentry.browserTracingIntegration(), Sentry.replayIntegration()],
                    ignoreErrors: [
                        "Cannot read properties of undefined (reading 'startTime')",
                        "Cannot read properties of undefined (reading 'M_ID')",
                        /Cannot read properties of undefined \(reading ['"]M_ID['"]\)/,
                        "reportAllChanges",
                    ],
                    tracesSampleRate: import.meta.env.PROD ? 0.1 : 1.0,
                    replaysSessionSampleRate: import.meta.env.PROD ? 0.05 : 0.1,
                    replaysOnErrorSampleRate: 1.0,
                });
            })
            .catch(() => {});
    };
    if (typeof window !== 'undefined' && 'requestIdleCallback' in window) {
        window.requestIdleCallback(loadSentry, { timeout: 2500 });
    } else if (typeof window !== 'undefined') { window.setTimeout(loadSentry, 1500); }
};
if (typeof window !== 'undefined') {
    window.addEventListener('unhandledrejection', (event) => {
        const msg = event?.reason?.message || '';
        if (typeof msg === 'string' && msg.includes('M_ID')) { event.preventDefault(); }
    });
}
createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        return title.includes(appName) ? title : `${title} - ${appName}`;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob(['./Pages/**/*.jsx', '!./Pages/**/Partials/**']),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);
        if (typeof sessionStorage !== 'undefined') {
            try {
                sessionStorage.removeItem('vite_preload_reloaded');
            } catch { /* noop */ }
        }
        root.render(
            <ErrorBoundary><ToastProvider><NetworkStatusBanner /> <App {...props} /></ToastProvider></ErrorBoundary>
        );
        initSentryDeferred();
    },
    progress: { color: '#a65638', showSpinner: false },
});
if (typeof window !== 'undefined' && 'serviceWorker' in navigator && (import.meta.env.PROD || (typeof process !== 'undefined' && process?.env?.NODE_ENV === 'production'))) {
    const registerSW = () => {
        navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .then((registration) => {
                setInterval(() => {
                    registration.update().catch(() => {});
                }, 60 * 60 * 1000);
            })
            .catch((err) => { console.debug('[SW] Service worker registration skipped:', err); });
    };
    if (document.readyState === 'complete') {
        registerSW();
    } else { window.addEventListener('load', registerSW); }
}