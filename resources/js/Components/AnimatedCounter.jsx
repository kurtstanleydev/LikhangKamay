import React, { useEffect, useRef } from 'react';
import { animate, useReducedMotion } from '@/lib/motion';
/**
 * Smooth rolling numeric counter.
 * Animates from previous value -> next value (rather than resetting to 0 on updates)
 * with tabular numerals so live totals and KPIs never jitter horizontally.
 */
const AnimatedCounter = ({ value, formatter = (v) => Math.round(v).toLocaleString(), duration = 0.45, animateOnMount = true, className = '' }) => {
    const shouldReduceMotion = useReducedMotion();
    const numericValue = Number.isFinite(Number(value)) ? Number(value) : 0;
    const nodeRef = useRef(null);
    const formatterRef = useRef(formatter);
    const prevValueRef = useRef(animateOnMount ? 0 : numericValue);
    const hasMountedRef = useRef(false);
    useEffect(() => {
        formatterRef.current = formatter;
    }, [formatter]);
    useEffect(() => {
        if (!nodeRef.current) return undefined;
        const from = hasMountedRef.current ? prevValueRef.current : (animateOnMount ? 0 : numericValue);
        hasMountedRef.current = true;
        if (shouldReduceMotion || from === numericValue) {
            nodeRef.current.textContent = formatterRef.current(numericValue);
            prevValueRef.current = numericValue;
            return undefined;
        }
        const effectiveDuration = from === 0 && animateOnMount ? duration : Math.min(duration, 0.35);
        const controls = animate(from, numericValue, {
            duration: effectiveDuration,
            ease: [0.23, 1, 0.32, 1],
            onUpdate(v) {
                if (nodeRef.current) { nodeRef.current.textContent = formatterRef.current(v); }
            },
            onComplete() {
                if (nodeRef.current) { nodeRef.current.textContent = formatterRef.current(numericValue); }
                prevValueRef.current = numericValue;
            },
        });
        return () => {
            controls.stop();
            prevValueRef.current = numericValue;
        };
    }, [numericValue, duration, animateOnMount, shouldReduceMotion]);
    const initialDisplay = animateOnMount && !shouldReduceMotion ? formatter(0) : formatter(numericValue);
    return (
        <span ref={nodeRef} className={`tabular-nums ${className}`.trim()}>{initialDisplay}</span>
    );
};
export default AnimatedCounter;