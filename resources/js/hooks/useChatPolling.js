import { useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';

/**
 * Shared visibility-aware, non-overlapping Inertia fallback poller for chat screens
 * when real-time Echo/Pusher WebSockets are disconnected.
 */
export default function useChatPolling({
    enabled,
    intervalMs,
    getReloadKeys,
    onSuccess,
    deps = [],
}) {
    const getReloadKeysRef = useRef(getReloadKeys);
    const onSuccessRef = useRef(onSuccess);

    useEffect(() => {
        getReloadKeysRef.current = getReloadKeys;
        onSuccessRef.current = onSuccess;
    });

    useEffect(() => {
        if (!enabled) return undefined;

        let tick = 0;
        let isPolling = false;

        const poll = () => {
            if (
                isPolling
                || (typeof document !== 'undefined' && document.hidden)
                || (typeof navigator !== 'undefined' && !navigator.onLine)
            ) {
                return;
            }

            isPolling = true;
            tick += 1;
            const reloadKeys = getReloadKeysRef.current(tick);

            router.reload({
                only: reloadKeys,
                preserveScroll: true,
                preserveState: true,
                showProgress: false,
                onSuccess: () => {
                    onSuccessRef.current?.();
                },
                onFinish: () => {
                    isPolling = false;
                },
            });
        };

        const interval = setInterval(poll, intervalMs);

        const handleVisibility = () => {
            if (typeof document !== 'undefined' && !document.hidden && (typeof navigator === 'undefined' || navigator.onLine)) {
                poll();
            }
        };

        document.addEventListener('visibilitychange', handleVisibility);
        window.addEventListener('focus', handleVisibility);

        return () => {
            clearInterval(interval);
            document.removeEventListener('visibilitychange', handleVisibility);
            window.removeEventListener('focus', handleVisibility);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [enabled, intervalMs, ...deps]);
}
