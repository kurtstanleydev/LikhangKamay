import React, { useEffect, useRef, useState } from 'react';
import { Check, Loader2 } from 'lucide-react';
/**
 * MorphingSubmitButton
 * Smoothly transitions between Idle -> Saving (spinner) -> Saved (emerald checkmark) -> Idle.
 * Works with Inertia useForm's `processing` + `recentlySuccessful` or automatic transition
 * when `processing` settles without validation errors.
 */
export default function MorphingSubmitButton({ processing = false, recentlySuccessful = false, hasErrors = false, disabled = false, type = 'submit', idleLabel = 'Save Changes', processingLabel = 'Saving...', savedLabel = 'Saved', icon: IdleIcon = null, savedDurationMs = 1600, className = '', ...props }) {
    const [showSaved, setShowSaved] = useState(false);
    const wasProcessingRef = useRef(false);
    const timerRef = useRef(null);
    useEffect(() => {
        if (recentlySuccessful) {
            setShowSaved(true);
            if (timerRef.current) clearTimeout(timerRef.current);
            timerRef.current = setTimeout(() => setShowSaved(false), savedDurationMs);
        }
    }, [recentlySuccessful, savedDurationMs]);
    useEffect(() => {
        if (wasProcessingRef.current && !processing && !hasErrors) {
            setShowSaved(true);
            if (timerRef.current) clearTimeout(timerRef.current);
            timerRef.current = setTimeout(() => setShowSaved(false), savedDurationMs);
        }
        wasProcessingRef.current = processing;
    }, [processing, hasErrors, savedDurationMs]);
    useEffect(() => {
        return () => { if (timerRef.current) clearTimeout(timerRef.current); };
    }, []);
    const isSavedState = showSaved && !processing;
    const isDisabled = disabled || processing;
    return (
        <button
            type={type}
            disabled={isDisabled}
            {...props}
            className={`relative inline-flex items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-xs sm:text-sm font-bold text-white shadow-sm transition-[background-color,box-shadow,transform] duration-200 ease-snappy active:scale-[0.97] disabled:active:scale-100 disabled:cursor-not-allowed min-h-[42px] ${
                isSavedState
                    ? 'bg-emerald-600 hover:bg-emerald-600 shadow-emerald-200/60'
                    : 'bg-clay-600 hover:bg-clay-700 active:bg-clay-800 disabled:opacity-55'
            } ${className}`.trim()}
        >
            <span className="inline-flex items-center justify-center gap-2 transition-[opacity,transform,filter] duration-150 ease-snappy">
                {processing ? (
                    <>
                        <Loader2 size={15} className="animate-spin shrink-0" />
                        <span>{processingLabel}</span>
                    </>
                ) : isSavedState ? (
                    <>
                        <Check size={15} strokeWidth={2.75} className="shrink-0" />
                        <span>{savedLabel}</span>
                    </>
                ) : (
                    <>
                        {IdleIcon && <IdleIcon size={15} className="shrink-0" />}
                        <span>{idleLabel}</span>
                    </>
                )}
            </span>
        </button>
    );
}