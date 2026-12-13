import { useCallback, useState } from 'react';
import { copyToClipboard } from '@/utils/clipboard';
import { useToast } from '@/Components/ToastContext';

/**
 * Shared phone/SMS action handler: allows native tel:/sms: navigation on touch/mobile devices,
 * and falls back to clipboard copy + toast feedback on desktop browsers.
 */
export default function usePhoneAction(formatToastMessage = (phone) => `Copied ${phone} to clipboard.`) {
    const { addToast } = useToast() || {};
    const [copiedPhoneType, setCopiedPhoneType] = useState(null);

    const handlePhoneAction = useCallback(async (e, phone, type = 'call') => {
        if (!phone) return;
        const isMobile = typeof window !== 'undefined' && (
            /Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)
            || (navigator.maxTouchPoints > 0 && window.innerWidth <= 768)
        );

        if (!isMobile) {
            e.preventDefault();
            const ok = await copyToClipboard(phone);
            if (ok) {
                setCopiedPhoneType(type);
                if (addToast) {
                    addToast(formatToastMessage(phone), 'success');
                }
                setTimeout(() => setCopiedPhoneType(null), 2500);
            }
        }
    }, [addToast, formatToastMessage]);

    return { copiedPhoneType, handlePhoneAction };
}
