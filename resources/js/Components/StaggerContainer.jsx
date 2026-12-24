import React from 'react';
import { motion, useReducedMotion } from '@/lib/motion';
const EASE_OUT = [0.23, 1, 0.32, 1];
export default function StaggerContainer({ children, className = '' }) {
    const shouldReduceMotion = useReducedMotion();
    return (<motion.div variants={{ hidden: { opacity: 0 }, show: { opacity: 1, transition: { staggerChildren: shouldReduceMotion ? 0 : 0.04, delayChildren: shouldReduceMotion ? 0 : 0.02, }, }, }} initial="hidden" animate="show" className={className}>{children}</motion.div>);
}
export const StaggerItem = ({ children, className = '' }) => {
    const shouldReduceMotion = useReducedMotion();
    return (<motion.div variants={{ hidden: shouldReduceMotion ? { opacity: 0 } : { opacity: 0, y: 8 }, show: { opacity: 1, y: 0, transition: { duration: shouldReduceMotion ? 0.14 : 0.24, ease: EASE_OUT, }, }, }} className={className}>{children}</motion.div>);
};