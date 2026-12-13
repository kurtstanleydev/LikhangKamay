const supabaseUrl = import.meta.env.VITE_SUPABASE_URL;
const supabaseAnonKey = import.meta.env.VITE_SUPABASE_ANON_KEY;

// Realtime WebSockets strictly require a signed JWT anon key ('eyJ...').
// Supabase publishable keys ('sb_publishable_...') cause HTTP 101 / 401 handshake failures on the realtime endpoint.
const isJwtKey = typeof supabaseAnonKey === 'string' &&
    supabaseAnonKey.startsWith('eyJ') &&
    supabaseAnonKey.split('.').length === 3;

let clientPromise = null;

/**
 * Lazily load and initialize the Supabase client ONLY when valid JWT credentials exist.
 * Avoids statically bundling @supabase/supabase-js into all layouts when production uses Neon PostgreSQL + Inertia polling.
 */
export async function getSupabaseClient() {
    if (!supabaseUrl || !supabaseAnonKey || !isJwtKey) {
        return null;
    }

    if (!clientPromise) {
        clientPromise = import('@supabase/supabase-js')
            .then(({ createClient }) => {
                const instance = createClient(supabaseUrl, supabaseAnonKey, {
                    auth: {
                        persistSession: false,
                        autoRefreshToken: false,
                    },
                    realtime: {
                        timeout: 10000,
                        params: {
                            eventsPerSecond: 10,
                        },
                    },
                });

                if (instance?.realtime) {
                    instance.realtime.onError((err) => {
                        console.warn('[Supabase Realtime] WebSocket connection error handled gracefully:', err?.message || err);
                    });
                }

                return instance;
            })
            .catch((err) => {
                console.warn('[Supabase] Failed to initialize Supabase client:', err);
                clientPromise = null;
                return null;
            });
    }

    return clientPromise;
}

export const supabase = null;
