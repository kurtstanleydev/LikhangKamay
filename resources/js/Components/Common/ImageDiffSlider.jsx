import React, { useState, useRef, useEffect, useCallback } from 'react';
import { MoveHorizontal, RotateCcw, ImageIcon, AlertCircle } from 'lucide-react';
import { resolveImageUrl } from '@/lib/media';
/**
 * Reusable Side-by-Side Image Diff Slider for visual dispute inspections.
 * Allows comparing baseline/pre-shipment photos against buyer defect proof photos.
 */
export default function ImageDiffSlider({ beforeImage, afterImage, beforeLabel = 'Shop Pre-Shipment', afterLabel = 'Customer Defect Photo', beforeOptions = [], afterOptions = [], selectedBeforeIndex = 0, selectedAfterIndex = 0, onSelectBefore, onSelectAfter, className = '' }) {
    const [sliderPosition, setSliderPosition] = useState(50);
    const [isDragging, setIsDragging] = useState(false);
    const [containerWidth, setContainerWidth] = useState(null);
    const containerRef = useRef(null);
    useEffect(() => {
        const node = containerRef.current;
        if (!node) return undefined;
        const updateWidth = () => setContainerWidth(node.clientWidth || null);
        updateWidth();
        if (typeof window !== 'undefined' && typeof window.ResizeObserver !== 'undefined') {
            const observer = new window.ResizeObserver(updateWidth);
            observer.observe(node);
            return () => observer.disconnect();
        }
        window.addEventListener('resize', updateWidth);
        return () => window.removeEventListener('resize', updateWidth);
    }, []);
    const normalizeUrl = (url) => resolveImageUrl(url, '');
    const beforeSrc = normalizeUrl(beforeImage);
    const afterSrc = normalizeUrl(afterImage);
    const updateSliderPosition = useCallback((clientX) => {
        if (!containerRef.current) return;
        const rect = containerRef.current.getBoundingClientRect();
        const rawX = clientX - rect.left;
        const boundedX = Math.max(0, Math.min(rawX, rect.width));
        const percentage = (boundedX / rect.width) * 100;
        setSliderPosition(Math.round(percentage));
    }, []);
    const handleMouseDown = (e) => {
        e.preventDefault();
        setIsDragging(true);
    };
    const handleTouchMove = (e) => {
        if (!isDragging && e.type !== 'touchmove') return;
        if (e.touches && e.touches[0]) { updateSliderPosition(e.touches[0].clientX); }
    };
    useEffect(() => {
        const handleMouseMove = (e) => {
            if (!isDragging) return;
            updateSliderPosition(e.clientX);
        };
        const handleMouseUp = () => { if (isDragging) setIsDragging(false); };
        if (isDragging) {
            window.addEventListener('mousemove', handleMouseMove);
            window.addEventListener('mouseup', handleMouseUp);
        }
        return () => {
            window.removeEventListener('mousemove', handleMouseMove);
            window.removeEventListener('mouseup', handleMouseUp);
        };
    }, [isDragging, updateSliderPosition]);
    const handleReset = () => { setSliderPosition(50); };
    if (!beforeSrc && !afterSrc) {
        return (
            <div className={`p-8 text-center bg-stone-50 border border-stone-200 rounded-2xl ${className}`}><ImageIcon className="w-8 h-8 mx-auto text-stone-300 mb-2" /> <p className="text-xs text-stone-500 font-medium">No comparison images available for diff inspection.</p></div>
        );
    }
    return (
        <div className={`flex flex-col bg-white border border-stone-200/90 rounded-2xl overflow-hidden shadow-2xs ${className}`}>
            <div className="px-4 py-3 bg-[#FCFBF9] border-b border-stone-100 flex flex-wrap items-center justify-between gap-2.5">
                <div className="flex items-center gap-2"><span className="p-1 rounded-lg bg-clay-100 text-clay-700 border border-clay-200/60"><MoveHorizontal size={14} /></span> <div><h4 className="text-xs font-bold text-stone-900">Photo Evidence Comparison</h4> <p className="text-[10px] text-stone-500 font-medium">Drag the center divider or use arrow keys to compare photos</p></div></div>
                <div className="flex items-center gap-2">
                    <span className="text-[10px] font-mono font-bold text-stone-500 bg-white px-2 py-0.5 rounded border border-stone-200">{sliderPosition}% : {100 - sliderPosition}%</span>
                    <button type="button" onClick={handleReset} title="Reset slider to 50%" className="inline-flex items-center gap-1 text-[10px] font-bold text-stone-600 hover:text-stone-900 bg-white hover:bg-stone-50 border border-stone-200 px-2 py-0.5 rounded-lg transition"><RotateCcw size={11} /> <span>Center</span></button>
                </div>
            </div>
            <div ref={containerRef} className="relative w-full aspect-[16/10] sm:aspect-[16/9] max-h-[380px] bg-stone-100 select-none overflow-hidden cursor-ew-resize border-y border-stone-100" onMouseDown={handleMouseDown} onTouchStart={() => setIsDragging(true)} onTouchMove={handleTouchMove} onTouchEnd={() => setIsDragging(false)}>
                <div className="absolute inset-0 w-full h-full">
                    {afterSrc ? (
                        <img src={afterSrc} alt={afterLabel} className="w-full h-full object-contain pointer-events-none" draggable={false} onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />
                    ) : (
                        <div className="w-full h-full flex flex-col items-center justify-center bg-stone-100 text-stone-500 p-4 text-center"><AlertCircle size={22} className="mb-1 text-stone-400" /> <p className="text-xs font-semibold text-stone-700">No customer defect photo uploaded</p></div>
                    )}
                </div>
                <div className="absolute inset-0 h-full overflow-hidden" style={{ width: `${sliderPosition}%` }}>
                    <div className="absolute inset-0 h-full" style={{ width: containerWidth ? `${containerWidth}px` : '100%', maxWidth: 'none' }}>
                        {beforeSrc ? (
                            <img src={beforeSrc} alt={beforeLabel} className="w-full h-full object-contain pointer-events-none" draggable={false} onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />
                        ) : (
                            <div className="w-full h-full flex flex-col items-center justify-center bg-stone-100 text-stone-500 p-4 text-center"><AlertCircle size={22} className="mb-1 text-stone-400" /> <p className="text-xs font-semibold text-stone-700">No shop packing photo</p> <p className="text-[10px] text-stone-400 mt-0.5">The shop did not upload pre-shipment photos</p></div>
                        )}
                    </div>
                </div>
                <div className="absolute top-0 bottom-0 z-20 pointer-events-none flex flex-col items-center" style={{ left: `${sliderPosition}%`, transform: 'translateX(-50%)' }}>
                    <div className="w-0.5 h-full bg-stone-700/80 shadow-[0_0_8px_rgba(0,0,0,0.3)]" />
                    <div className="absolute top-1/2 -translate-y-1/2 flex items-center justify-center w-8 h-8 rounded-full bg-stone-800 text-white border-2 border-white shadow-md pointer-events-auto cursor-ew-resize hover:scale-105 active:scale-95 transition-transform"><MoveHorizontal size={14} className="text-stone-200" /></div>
                </div>
                <div className="absolute top-3 left-3 z-10 pointer-events-none"><span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-stone-900/85 text-stone-100 text-[10px] font-bold border border-white/20 shadow-sm"><span className="w-2 h-2 rounded-full bg-indigo-400" /> {beforeLabel}</span></div>
                <div className="absolute top-3 right-3 z-10 pointer-events-none"><span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-stone-900/85 text-stone-100 text-[10px] font-bold border border-white/20 shadow-sm"><span className="w-2 h-2 rounded-full bg-rose-400" /> {afterLabel}</span></div>
                <input type="range" min="0" max="100" value={sliderPosition} onChange={(e) => setSliderPosition(Number(e.target.value))} className="sr-only" aria-label="Image comparison divider position" />
            </div>
            {(beforeOptions.length > 1 || afterOptions.length > 1) && (
                <div className="p-3 bg-stone-50/80 border-t border-stone-100 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    {beforeOptions.length > 1 && (
                        <div className="space-y-1.5">
                            <span className="text-[10px] font-bold uppercase tracking-wider text-stone-500">Shop Photos ({beforeOptions.length})</span>
                            <div className="flex gap-1.5 overflow-x-auto pb-1">
                                {beforeOptions.map((opt, idx) => {
                                    const optSrc = normalizeUrl(typeof opt === 'string' ? opt : opt?.url);
                                    const isSelected = selectedBeforeIndex === idx;
                                    return (
                                        <button key={idx} type="button" onClick={() => onSelectBefore && onSelectBefore(idx)} className={`relative w-12 h-12 rounded-lg overflow-hidden border shrink-0 transition-all cursor-pointer ${ isSelected ? 'border-indigo-600 ring-2 ring-indigo-500/30' : 'border-stone-200 opacity-60 hover:opacity-100' }`}>
                                            <img src={optSrc} alt={`Option ${idx + 1}`} className="w-full h-full object-cover" onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />
                                            {isSelected && (<span className="absolute bottom-0 inset-x-0 bg-indigo-600 text-[8px] text-white text-center font-bold">Active</span>)}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    {afterOptions.length > 1 && (
                        <div className="space-y-1.5">
                            <span className="text-[10px] font-bold uppercase tracking-wider text-stone-500">Customer Photos ({afterOptions.length})</span>
                            <div className="flex gap-1.5 overflow-x-auto pb-1">
                                {afterOptions.map((opt, idx) => {
                                    const optSrc = normalizeUrl(typeof opt === 'string' ? opt : opt?.url);
                                    const isSelected = selectedAfterIndex === idx;
                                    return (
                                        <button key={idx} type="button" onClick={() => onSelectAfter && onSelectAfter(idx)} className={`relative w-12 h-12 rounded-lg overflow-hidden border shrink-0 transition-all ${ isSelected ? 'border-rose-600 ring-2 ring-rose-500/30' : 'border-stone-200 opacity-60 hover:opacity-100' }`}>
                                            <img src={optSrc} alt={`Proof ${idx + 1}`} className="w-full h-full object-cover" onError={(e) => { e.currentTarget.onerror = null; e.currentTarget.src = '/images/placeholder.svg'; }} />
                                            {isSelected && (<span className="absolute bottom-0 inset-x-0 bg-rose-600 text-[8px] text-white text-center font-bold">Active</span>)}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}