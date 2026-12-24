import { useState, useEffect } from 'react';
export default function useEchoConnection() {
    const [isConnected, setIsConnected] = useState(
        () => typeof window !== 'undefined' && window.Echo?.connector?.pusher?.connection?.state === 'connected'
    );
    useEffect(() => {
        if (typeof window === 'undefined') return undefined;
        let active = true;
        let pusher = null;
        const onChange = (states) => active && setIsConnected(states.current === 'connected');
        const bind = () => {
            pusher = window.Echo?.connector?.pusher || null;
            if (!pusher || !active) return;
            pusher.connection.bind('state_change', onChange);
            setIsConnected(pusher.connection.state === 'connected');
        };
        if (window.Echo) {
            bind();
        } else if (typeof window.ensureEcho === 'function') { window.ensureEcho().then(bind); }
        return () => {
            active = false;
            pusher?.connection?.unbind('state_change', onChange);
        };
    }, []);
    return isConnected;
}