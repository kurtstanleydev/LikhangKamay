import axios from 'axios';
window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
window.axios.defaults.timeout = 12000;
const MAX_IDEMPOTENT_RETRIES = 2;
window.axios.interceptors.response.use(
    (response) => response,
    async (error) => {
        const { config, response } = error;
        if (axios.isCancel(error) || config?.signal?.aborted) { return Promise.reject(error); }
        if (!config || config._noRetry || config.retry === false) { return Promise.reject(error); }
        const method = (config.method || 'get').toLowerCase();
        if (method !== 'get') { return Promise.reject(error); }
        config.__retryCount = config.__retryCount || 0;
        const isTimeout = error.code === 'ECONNABORTED' || (typeof error.message === 'string' && error.message.toLowerCase().includes('timeout'));
        const isNetworkDrop = error.code === 'ERR_NETWORK' || (!response && Boolean(error.request));
        const isGatewayError = response && [502, 503, 504].includes(response.status);
        const isTransientFailure = isTimeout || isNetworkDrop || isGatewayError;
        if (isTransientFailure) {
            // Signal global network degradation to the UI (suspends prefetching & slows realtime polling)
            if (typeof window !== 'undefined') { window.dispatchEvent(new CustomEvent('network-degraded')); }
            if (config.__retryCount < MAX_IDEMPOTENT_RETRIES) {
                config.__retryCount += 1;
                const baseDelay = Math.round(1000 * Math.pow(1.5, config.__retryCount - 1));
                const jitter = Math.floor(Math.random() * 350);
                const delayMs = baseDelay + jitter;
                await new Promise((resolve) => setTimeout(resolve, delayMs));
                return window.axios(config);
            }
        }
        return Promise.reject(error);
    }
);
const echoEnv = (typeof import.meta !== 'undefined' && import.meta.env) ? import.meta.env : {};
const pusherKey = echoEnv.VITE_PUSHER_APP_KEY;
let echoInitPromise = null;
window.ensureEcho = () => {
    if (window.Echo) return Promise.resolve(window.Echo);
    if (!pusherKey) return Promise.resolve(null);
    if (!echoInitPromise) {
        echoInitPromise = Promise.all([import('laravel-echo'), import('pusher-js')])
            .then(([{ default: Echo }, { default: Pusher }]) => {
                window.Pusher = Pusher;
                window.Echo = new Echo({ broadcaster: 'pusher', key: pusherKey, forceTLS: true, cluster: echoEnv.VITE_PUSHER_APP_CLUSTER });
                window.dispatchEvent(new CustomEvent('echo-ready'));
                return window.Echo;
            })
            .catch((e) => {
                echoInitPromise = null;
                console.error('Failed to initialize Laravel Echo:', e);
                return null;
            });
    }
    return echoInitPromise;
};