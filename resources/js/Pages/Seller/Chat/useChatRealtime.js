import { useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';
import useChatPolling from '@/hooks/useChatPolling';

export default function useChatRealtime({
    auth,
    selectedUser,
    isEchoConnected,
    markAsRead,
    setMessages,
    setActiveContactList,
    setTypingUserId,
    typingTimeoutRef,
    threadCache,
    hasMoreMessages,
    activeOrderCtx,
    activeUserOrdersList,
}) {
    const latestMetaRef = useRef({ hasMoreMessages, activeOrderCtx, activeUserOrdersList, selectedUser });
    useEffect(() => {
        latestMetaRef.current = { hasMoreMessages, activeOrderCtx, activeUserOrdersList, selectedUser };
    }, [hasMoreMessages, activeOrderCtx, activeUserOrdersList, selectedUser]);

    // Fallback polling when Echo is disconnected or offline
    useChatPolling({
        enabled: !isEchoConnected,
        intervalMs: selectedUser ? 5000 : 12000,
        deps: [selectedUser?.id],
        getReloadKeys: (tick) => {
            if (selectedUser) {
                return (tick % 3 === 0)
                    ? ['activeMessages', 'conversations', 'currentOrderContext']
                    : ['activeMessages'];
            }
            return ['conversations'];
        },
    });

    // Real-time WebSockets via Echo
    useEffect(() => {
        if (!auth?.user?.id || !window.Echo) return undefined;

        const activeChannelId = auth?.effectiveSellerId || auth?.user?.id;
        const channel = window.Echo.private(`chat.${activeChannelId}`);

        channel.listen('.message.sent', (e) => {
            const senderId = Number(e.message.sender_id);
            const myId = Number(auth?.effectiveSellerId || auth?.user?.id);
            if (senderId === myId) return;

            const current = latestMetaRef.current;
            if (current.selectedUser && senderId === Number(current.selectedUser.id)) {
                const newMsg = {
                    id: e.message.id,
                    text: e.message.message,
                    attachment_path: e.message.attachment_path,
                    attachment_url: e.message.attachment_url,
                    attachment_type: e.message.attachment_type,
                    commission: e.message.commission || null,
                    sender: 'other',
                    created_at: e.message.created_at,
                    time: new Date(e.message.created_at).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }),
                    is_read: true,
                };
                setMessages(prev => {
                    if (prev.some(m => m.id === newMsg.id)) return prev;
                    const next = [...prev, newMsg];
                    threadCache.current.set(current.selectedUser.id, {
                        messages: next,
                        hasMore: current.hasMoreMessages,
                        currentOrderContext: current.activeOrderCtx,
                        userOrders: current.activeUserOrdersList,
                        currentChatUser: current.selectedUser,
                    });
                    return next;
                });
                markAsRead(current.selectedUser.id);
            } else {
                setActiveContactList(prev => prev.map(c => {
                    if (c.id === senderId) {
                        return { ...c, unread: (c.unread || 0) + 1, lastMsg: e.message.message || 'Sent an attachment' };
                    }
                    return c;
                }));
                if (threadCache.current.has(senderId)) {
                    const cached = threadCache.current.get(senderId);
                    cached.messages.push({
                        id: e.message.id,
                        text: e.message.message,
                        sender: 'other',
                        created_at: e.message.created_at,
                    });
                }
            }
        });

        channel.listen('.message.seen', (e) => {
            const sender = e.senderId ?? e.sender_id;
            const current = latestMetaRef.current;
            if (current.selectedUser && Number(sender) === Number(current.selectedUser.id)) {
                router.reload({ only: ['activeMessages'] });
            }
        });

        channel.listen('.user.typing', (e) => {
            const sender = Number(e.senderId ?? e.sender_id);
            const current = latestMetaRef.current;
            if (current.selectedUser && sender === Number(current.selectedUser.id)) {
                setTypingUserId(sender);
                if (typingTimeoutRef.current) clearTimeout(typingTimeoutRef.current);
                typingTimeoutRef.current = setTimeout(() => {
                    setTypingUserId(null);
                }, 4000);
            }
        });

        return () => {
            channel.stopListening('.message.sent');
            channel.stopListening('.message.seen');
            channel.stopListening('.user.typing');
            if (window.Echo) {
                window.Echo.leave(`chat.${activeChannelId}`);
            }
        };
    }, [auth?.user?.id, auth?.effectiveSellerId, selectedUser?.id, markAsRead, setActiveContactList, setMessages, setTypingUserId, threadCache, typingTimeoutRef]);
}
