import { useEffect, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import { getSupabaseClient } from '@/utils/supabase';
import { useToast } from '@/Components/ToastContext';
import useNetworkStatus from '@/hooks/useNetworkStatus';
/**
 * useRealtime hook
 * Listens for database changes and triggers Inertia reloads for specific keys.
 * Falls back to active Inertia polling if Supabase is unavailable in local environment.
 */
export const useRealtime = () => {
    const { props, url } = usePage();
    const { auth, notifications, currentChatUser, currentChannel } = props;
    const { addToast } = useToast();
    const { isDegraded } = useNetworkStatus();
    const user = auth?.user;
    const seenNotificationIdsRef = useRef(new Set());
    const prevUrlRef = useRef(url);
    const initialReloadFinished = useRef(false);
    const isReloadingRef = useRef(false);
    const isDegradedRef = useRef(isDegraded);
    useEffect(() => {
        isDegradedRef.current = isDegraded;
    }, [isDegraded]);
    useEffect(() => {
        if (!user) {
            initialReloadFinished.current = false;
            seenNotificationIdsRef.current.clear();
            prevUrlRef.current = url;
            return;
        }
        if (notifications === undefined) { return; }
        const isNavigating = prevUrlRef.current !== url;
        prevUrlRef.current = url;
        const isNotificationsPage = 
            (url && url.startsWith('/notifications')) || 
            (typeof window !== 'undefined' && window.location.pathname.startsWith('/notifications'));
        if (!initialReloadFinished.current || isNavigating || isNotificationsPage) {
            (notifications || []).forEach(n => { if (n?.id) seenNotificationIdsRef.current.add(n.id); });
            initialReloadFinished.current = true;
            return;
        }
        const now = Date.now();
        const newUnread = (notifications || []).filter(n => {
            if (!n || n.read_at || seenNotificationIdsRef.current.has(n.id)) { return false; }
            if (n.created_at_raw) {
                const createdAtMs = new Date(n.created_at_raw).getTime();
                if (!isNaN(createdAtMs) && (now - createdAtMs > 120000)) {
                    seenNotificationIdsRef.current.add(n.id);
                    return false;
                }
            }
            return true;
        });
        if (newUnread.length > 0) {
            newUnread.forEach(n => {
                seenNotificationIdsRef.current.add(n.id);
                if (n.type === 'new_message' || n.type === 'team_message') {
                    if (currentChatUser && Number(n.sender_id) === Number(currentChatUser.id)) {
                        return; // Skip toast for active conversation counterpart
                    }
                }
                addToast(
                    n.message ? `${n.title}: ${n.message}` : n.title,
                    'info',
                    6000
                );
            });
        }
        (notifications || []).forEach(n => { if (n?.id) seenNotificationIdsRef.current.add(n.id); });
    }, [notifications, url, user, addToast, currentChatUser, currentChannel]);
    useEffect(() => {
        if (!user) return;
        let notificationChannel = null;
        let sellerNotificationChannel = null;
        let orderChannel = null;
        let buyerOrderChannel = null;
        let adminChannel = null;
        let fallbackPollTimeout = null;
        let isDisposed = false;
        const getPollKeys = () => {
            const reloadKeys = ['notifications', 'unreadNotificationCount', 'unreadMessageCount'];
            const path = window.location.pathname;
            if (path.includes('/products')) { reloadKeys.push('products', 'metrics'); }
            if (path.includes('/seller/pos')) { reloadKeys.push('products', 'recentOrders', 'historySummary'); }
            if (path.includes('/orders') || path.includes('/my-orders')) { reloadKeys.push('orders', 'tabCounts'); }
            if (path.includes('/admin/catalog')) { reloadKeys.push('products'); }
            if (path.includes('/admin/disputes')) { reloadKeys.push('disputes'); }
            if (path.includes('/admin/payouts')) { reloadKeys.push('payouts'); }
            if (path.includes('/hr')) { reloadKeys.push('staff', 'payrolls', 'locations'); }
            if (path.includes('/procurement')) { reloadKeys.push('supplies', 'requests', 'finances', 'totalItems', 'lowStockItems', 'totalValue'); }
            if (path.includes('/accounting')) { reloadKeys.push('pendingRequests', 'history', 'finances', 'channelBreakdown'); }
            if (path.includes('/reviews')) { reloadKeys.push('reviews'); }
            if (path.includes('/approvals')) { reloadKeys.push('approvals', 'pendingCount', 'stats'); }
            if (path.includes('/stock-request')) { reloadKeys.push('requests'); }
            if (path.includes('/wholesale-sales')) {
                reloadKeys.push('orders', 'activeSalesCount', 'pendingSalesCount', 'processingSalesCount', 'shippedSalesCount', 'deliveredSalesCount', 'completedSalesCount', 'cancelledSalesCount');
            }
            if (path.includes('/sourcing-orders')) { reloadKeys.push('orders', 'activeOrdersCount', 'deliveredOrdersCount', 'completedOrdersCount', 'cancelledOrdersCount', 'openOrdersCount'); }
            if (path.includes('/driver-deliveries') || path.includes('/deliveries')) { reloadKeys.push('activeDeliveries', 'completedToday', 'driverProfile'); }
            if (path.includes('/staff') && !path.includes('/driver-deliveries')) { reloadKeys.push('attendance', 'hub'); }
            if (user.role === 'super_admin') {
                reloadKeys.push('pendingArtisanCount', 'pendingComplianceCount', 'activeDisputesCount');
                if (path.includes('/admin/operations') || path.includes('/admin/activity')) { reloadKeys.push('logs'); }
                if (path === '/admin' || path.includes('/admin/dashboard') || path.includes('/admin/insights')) { reloadKeys.push('adminStats'); }
            } else if (user.role === 'artisan' || user.role === 'staff') {
                if (path === '/dashboard' || path.startsWith('/staff') || path === '/seller/dashboard') { reloadKeys.push('metrics', 'stats', 'recentOrders'); }
            }
            return reloadKeys;
        };
        const getBasePollIntervalMs = () => {
            if (isDegradedRef.current) return 60000;
            const path = typeof window !== 'undefined' ? window.location.pathname : '';
            const isOperationalRoute = path.includes('/orders')
                || path.includes('/my-orders')
                || path.includes('/seller/pos')
                || path.includes('/driver-deliveries')
                || path.includes('/deliveries');
            return isOperationalRoute ? 20000 : 45000;
        };
        let lastSyncAt = 0;
        const executeSync = (force = false) => {
            if (isReloadingRef.current || isDisposed) return;
            if (typeof document !== 'undefined' && document.hidden) return;
            if (typeof navigator !== 'undefined' && !navigator.onLine) return;
            const now = Date.now();
            if (!force && now - lastSyncAt < 5000) return;
            lastSyncAt = now;
            isReloadingRef.current = true;
            router.reload({ only: getPollKeys(), preserveScroll: true, preserveState: true, showProgress: false, onFinish: () => { isReloadingRef.current = false; } });
        };
        const scheduleFallbackPoll = (delayMs) => {
            if (isDisposed) return;
            if (fallbackPollTimeout) {
                clearTimeout(fallbackPollTimeout);
                fallbackPollTimeout = null;
            }
            fallbackPollTimeout = setTimeout(() => {
                if (isDisposed) return;
                if (typeof document !== 'undefined' && document.hidden) { return; }
                if (typeof navigator !== 'undefined' && !navigator.onLine) { return; }
                if (isReloadingRef.current) {
                    scheduleFallbackPoll(5000);
                    return;
                }
                lastSyncAt = Date.now();
                isReloadingRef.current = true;
                router.reload({ only: getPollKeys(), preserveScroll: true, preserveState: true, showProgress: false, onFinish: () => { isReloadingRef.current = false; if (!isDisposed) { scheduleFallbackPoll(getBasePollIntervalMs()); } } });
            }, delayMs);
        };
        const startFallbackPolling = () => {
            if (fallbackPollTimeout) return;
            scheduleFallbackPoll(getBasePollIntervalMs());
        };
        const stopFallbackPolling = () => {
            if (fallbackPollTimeout) {
                clearTimeout(fallbackPollTimeout);
                fallbackPollTimeout = null;
            }
        };
        let activeSupabaseClient = null;
        startFallbackPolling();
        const handleFocusSync = () => {
            if (typeof document !== 'undefined' && !document.hidden && typeof navigator !== 'undefined' && navigator.onLine) {
                executeSync();
                startFallbackPolling();
            }
        };
        window.addEventListener('focus', handleFocusSync);
        document.addEventListener('visibilitychange', handleFocusSync);
        getSupabaseClient().then((supabase) => {
            if (!supabase || isDisposed) return;
            activeSupabaseClient = supabase;
            notificationChannel = supabase
                .channel(`notifications:notifiable_id=eq.${user.id}`)
                .on(
                    'postgres_changes',
                    {
                        event: 'INSERT',
                        schema: 'public',
                        table: 'notifications',
                        filter: `notifiable_id=eq.${user.id}`,
                    },
                    (payload) => {
                        const notifData = typeof payload.new.data === 'string' ? JSON.parse(payload.new.data) : payload.new.data;
                        const notifType = notifData?.type;
                        const notifChannelId = notifData?.team_channel_id;
                        const notifSenderId = notifData?.sender_id;
                        if (
                            window.location.pathname.includes('/team-messages') &&
                            (notifType === 'team_channel_message' || notifType === 'team_mention' || notifType === 'team_message')
                        ) {
                            if (notifChannelId && currentChannel && Number(notifChannelId) === Number(currentChannel.id)) { return; }
                            if (!notifChannelId && currentChatUser && Number(notifSenderId) === Number(currentChatUser.id)) { return; }
                        }
                        executeSync(true);
                        window.dispatchEvent(new CustomEvent('new-notification', { detail: payload.new }));
                    }
                )
                .subscribe((status) => {
                    if (status === 'CHANNEL_ERROR' || status === 'TIMED_OUT' || status === 'CLOSED') { startFallbackPolling(); }
                });
            const effectiveSellerId = auth?.effectiveSellerId;
            if (effectiveSellerId && effectiveSellerId !== user.id) {
                sellerNotificationChannel = supabase
                    .channel(`notifications:notifiable_id=eq.${effectiveSellerId}`)
                    .on(
                        'postgres_changes',
                        {
                            event: 'INSERT',
                            schema: 'public',
                            table: 'notifications',
                            filter: `notifiable_id=eq.${effectiveSellerId}`,
                        },
                        (payload) => {
                            const notifData = typeof payload.new.data === 'string' ? JSON.parse(payload.new.data) : payload.new.data;
                            const notifType = notifData?.type;
                            const notifChannelId = notifData?.team_channel_id;
                            const notifSenderId = notifData?.sender_id;
                            if (
                                window.location.pathname.includes('/team-messages') &&
                                (notifType === 'team_channel_message' || notifType === 'team_mention' || notifType === 'team_message')
                            ) {
                                if (notifChannelId && currentChannel && Number(notifChannelId) === Number(currentChannel.id)) { return; }
                                if (!notifChannelId && currentChatUser && Number(notifSenderId) === Number(currentChatUser.id)) { return; }
                            }
                            executeSync(true);
                            window.dispatchEvent(new CustomEvent('new-notification', { detail: payload.new }));
                        }
                    )
                    .subscribe();
            }
            const isSellerActor = user.role === 'artisan' || user.role === 'staff';
            const sellerIdForOrders = effectiveSellerId || user.id;
            if (isSellerActor && sellerIdForOrders) {
                orderChannel = supabase
                    .channel(`orders:artisan_id=eq.${sellerIdForOrders}`)
                    .on(
                        'postgres_changes',
                        {
                            event: '*',
                            schema: 'public',
                            table: 'orders',
                            filter: `artisan_id=eq.${sellerIdForOrders}`,
                        },
                        (payload) => {
                            if (payload.eventType === 'INSERT' && payload.new?.order_type !== 'pos_walkin') {
                                addToast(`New Order Received! #${payload.new.order_number}`, 'success', 8000);
                                window.dispatchEvent(new CustomEvent('new-order', { detail: payload.new }));
                            }
                            const currentPath = window.location.pathname;
                            let posOnlyKeys = ['orders', 'metrics', 'stats', 'recentOrders', 'tabCounts'];
                            if (currentPath.includes('/seller/pos')) {
                                posOnlyKeys = [...posOnlyKeys, 'products', 'historySummary'];
                            } else if (currentPath.includes('/accounting')) { posOnlyKeys = ['pendingRequests', 'history', 'finances', 'channelBreakdown']; }
                            router.reload({ only: posOnlyKeys, preserveScroll: true });
                        }
                    )
                    .subscribe();
            }
            if (!isSellerActor && user?.id) {
                buyerOrderChannel = supabase
                    .channel(`orders:user_id=eq.${user.id}`)
                    .on(
                        'postgres_changes',
                        {
                            event: '*',
                            schema: 'public',
                            table: 'orders',
                            filter: `user_id=eq.${user.id}`,
                        },
                        () => {
                            router.reload({ only: ['orders'], preserveScroll: true });
                        }
                    )
                    .subscribe();
            }
            if (user.role === 'super_admin') {
                adminChannel = supabase
                    .channel('admin-activity')
                    .on(
                        'postgres_changes',
                        { event: 'INSERT', schema: 'public', table: 'platform_activities' },
                        () => {
                            router.reload({ only: ['logs', 'adminStats'], preserveScroll: true });
                        }
                    )
                    .subscribe();
            }
        });
        return () => {
            isDisposed = true;
            isReloadingRef.current = false;
            window.removeEventListener('focus', handleFocusSync);
            document.removeEventListener('visibilitychange', handleFocusSync);
            if (activeSupabaseClient) {
                if (notificationChannel) activeSupabaseClient.removeChannel(notificationChannel);
                if (sellerNotificationChannel) activeSupabaseClient.removeChannel(sellerNotificationChannel);
                if (orderChannel) activeSupabaseClient.removeChannel(orderChannel);
                if (buyerOrderChannel) activeSupabaseClient.removeChannel(buyerOrderChannel);
                if (adminChannel) activeSupabaseClient.removeChannel(adminChannel);
            }
            stopFallbackPolling();
        };
    }, [user?.id, auth?.effectiveSellerId]);
};