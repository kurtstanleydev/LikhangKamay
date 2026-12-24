import React, { forwardRef, useEffect, useState } from 'react';
const MOTION_PROPS = new Set([
    'initial', 'animate', 'exit', 'transition', 'variants',
    'whileHover', 'whileTap', 'whileFocus', 'whileInView', 'viewport',
    'layout', 'layoutId', 'drag', 'dragConstraints', 'dragElastic',
    'dragMomentum', 'onDragStart', 'onDragEnd', 'onAnimationStart',
    'onAnimationComplete', 'custom', 'inherit', 'transformTemplate',
]);
const cache = new Map();
const getMotionComponent = (tag) => {
    if (!cache.has(tag)) {
        const Comp = forwardRef(({ className, children, ...rest }, ref) => {
            const domProps = {};
            let hasEnter = false;
            for (const key in rest) {
                if (MOTION_PROPS.has(key)) {
                    if (key === 'initial' && rest[key] !== false) hasEnter = true;
                    continue;
                }
                domProps[key] = rest[key];
            }
            const mergedClass = hasEnter ? `${className ? `${className} ` : ''}animate-page-enter` : className;
            return React.createElement(tag, { ref, className: mergedClass, ...domProps }, children);
        });
        Comp.displayName = `motion.${String(tag)}`;
        cache.set(tag, Comp);
    }
    return cache.get(tag);
};
export const motion = new Proxy({}, { get: (_, tag) => getMotionComponent(tag) });
export function AnimatePresence({ children }) { return children ?? null; }
export function useReducedMotion() {
    const [reduced, setReduced] = useState(() =>
        typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    );
    useEffect(() => {
        if (typeof window === 'undefined' || !window.matchMedia) return undefined;
        const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
        const onChange = (e) => setReduced(e.matches);
        mq.addEventListener?.('change', onChange);
        return () => mq.removeEventListener?.('change', onChange);
    }, []);
    return reduced;
}
export function animate(from, to, options = {}) {
    const { duration = 0.6, onUpdate, onComplete } = options;
    if (typeof window === 'undefined' || duration <= 0 || from === to) {
        onUpdate?.(to);
        onComplete?.();
        return { stop: () => {} };
    }
    let rafId = null;
    let stopped = false;
    const start = window.performance.now();
    const ms = duration * 1000;
    const tick = (now) => {
        if (stopped) return;
        const t = Math.min(1, (now - start) / ms);
        const eased = 1 - Math.pow(1 - t, 3);
        onUpdate?.(from + (to - from) * eased);
        if (t < 1) {
            rafId = window.requestAnimationFrame(tick);
        } else { onComplete?.(); }
    };
    rafId = window.requestAnimationFrame(tick);
    return {
        stop: () => {
            stopped = true;
            if (rafId !== null) window.cancelAnimationFrame(rafId);
        },
    };
}