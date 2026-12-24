import React from 'react';
import { motion, AnimatePresence, useReducedMotion } from '@/lib/motion';
const EASE_OUT = [0.23, 1, 0.32, 1];
export default function ContentTransition({ isShowingPlaceholder, placeholder, children, className = '' }) {
    const shouldReduceMotion = useReducedMotion();
    return (
        <AnimatePresence mode="wait">
            {isShowingPlaceholder ? (
                <motion.div key="placeholder" initial={{ opacity: 0 }} className={className}>{placeholder}</motion.div>
            ) : (
                <motion.div key="content" initial={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, filter: 'blur(2px)' }} animate={shouldReduceMotion ? { opacity: 1 } : { opacity: 1, filter: 'blur(0px)' }} className={className}>{children}</motion.div>
            )}
        </AnimatePresence>
    );
}