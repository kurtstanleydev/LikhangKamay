import React, { useState, useEffect, useCallback } from 'react';

const INTRO_HOLD_MS = 680;
const INTRO_EXIT_MS = 450;

export default function LandingIntroLoader({ onComplete }) {
    const [exiting, setExiting] = useState(false);
    const [logoFailed, setLogoFailed] = useState(false);

    const dismiss = useCallback(() => {
        setExiting(true);
    }, []);

    useEffect(() => {
        const holdTimer = window.setTimeout(() => {
            setExiting(true);
        }, INTRO_HOLD_MS);

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                dismiss();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => {
            window.clearTimeout(holdTimer);
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [dismiss]);

    useEffect(() => {
        if (!exiting) return undefined;

        const doneTimer = window.setTimeout(() => {
            if (typeof onComplete === 'function') {
                onComplete();
            }
        }, INTRO_EXIT_MS);

        return () => window.clearTimeout(doneTimer);
    }, [exiting, onComplete]);

    return (
        <div
            role="status"
            aria-live="polite"
            aria-label="Loading LikhangKamay"
            data-exiting={exiting ? 'true' : 'false'}
            onClick={dismiss}
            className="landing-intro-curtain fixed inset-0 z-[100] flex flex-col items-center justify-center bg-clay-50 px-6 select-none cursor-pointer"
        >
            <div className="flex flex-col items-center gap-4">
                <div className="relative flex items-center justify-center w-24 h-24 sm:w-28 sm:h-28">
                    <svg
                        viewBox="0 0 104 104"
                        className="absolute inset-0 w-full h-full -rotate-90"
                        aria-hidden="true"
                    >
                        <circle
                            cx="52"
                            cy="52"
                            r="48"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="1.5"
                            className="text-clay-200"
                        />
                        <circle
                            cx="52"
                            cy="52"
                            r="48"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2"
                            strokeLinecap="round"
                            className="text-clay-600 landing-intro-ring"
                        />
                    </svg>

                    <div className="landing-intro-emblem flex items-center justify-center w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-white border border-clay-200/80 shadow-xs">
                        {!logoFailed ? (
                            <img
                                src="/images/logo.png"
                                alt="LikhangKamay"
                                className="w-11 h-11 sm:w-14 sm:h-14 object-contain"
                                onError={() => setLogoFailed(true)}
                            />
                        ) : (
                            <svg
                                viewBox="0 0 32 32"
                                className="w-9 h-9 text-clay-700"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.8"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M11 6h10l-1.5 4.5C22 12.5 23.5 15.5 23 19.5c-.4 3.5-3 6.5-7 6.5s-6.6-3-7-6.5c-.5-4 1-7 3.5-9L11 6Z" />
                                <path d="M10 17h12" />
                            </svg>
                        )}
                    </div>
                </div>

                <div className="overflow-hidden text-center">
                    <p className="landing-intro-wordmark font-serif text-2xl sm:text-3xl font-bold tracking-tight text-stone-900">
                        LikhangKamay
                    </p>
                </div>

                <div className="w-28 h-0.5 rounded-full bg-clay-200 overflow-hidden" aria-hidden="true">
                    <div className="w-full h-full bg-clay-600 landing-intro-progress" />
                </div>
            </div>
        </div>
    );
}
