import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { ArrowRight, Command, CornerDownLeft, Loader2, Search, X } from 'lucide-react';
import { getResultIcon } from './globalSearchData';
/**
 * CommandPaletteModal
 * Instant-open (zero enter/exit animation per keyboard-first UX craft) command palette
 * combining fuzzy-matched workspace navigation commands and live backend search results.
 */
export default function CommandPaletteModal({ isOpen, onClose, query, setQuery, commands = [], results = [], isLoading = false, effectiveScope = null, onNavigate }) {
    const inputRef = useRef(null);
    const listRef = useRef(null);
    const [activeIndex, setActiveIndex] = useState(0);
    useEffect(() => {
        if (isOpen) {
            setActiveIndex(0);
            inputRef.current?.focus();
        }
    }, [isOpen]);
    const cleanQuery = query.replace(/^>/, '').trim().toLowerCase();
    const matchedCommands = useMemo(() => {
        if (!cleanQuery) { return commands.slice(0, 7); }
        return commands
            .filter(
                (cmd) =>
                    cmd.label.toLowerCase().includes(cleanQuery) ||
                    cmd.cmd.toLowerCase().includes(cleanQuery)
            )
            .slice(0, 8);
    }, [commands, cleanQuery]);
    const combinedItems = useMemo(() => {
        const items = [];
        matchedCommands.forEach((cmd) => {
            items.push({ kind: 'command', ...cmd });
        });
        if (!query.startsWith('>') && Array.isArray(results) && results.length > 0) {
            results.forEach((res) => {
                items.push({ kind: 'result', ...res });
            });
        }
        return items;
    }, [matchedCommands, results, query]);
    useEffect(() => {
        setActiveIndex(0);
    }, [query, results.length]);
    useEffect(() => {
        if (!isOpen || !listRef.current) return;
        const activeEl = listRef.current.querySelector(`[data-palette-index="${activeIndex}"]`);
        if (activeEl) {
            activeEl.scrollIntoView({ block: 'nearest' });
        }
    }, [activeIndex, isOpen]);
    if (!isOpen || typeof document === 'undefined') { return null; }
    const handleKeyDown = (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            onClose();
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActiveIndex((prev) => (combinedItems.length > 0 ? Math.min(prev + 1, combinedItems.length - 1) : 0));
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActiveIndex((prev) => Math.max(prev - 1, 0));
            return;
        }
        if (e.key === 'Enter' && combinedItems.length > 0) {
            e.preventDefault();
            const chosen = combinedItems[activeIndex] || combinedItems[0];
            if (chosen?.url) { onNavigate(chosen.url); }
        }
    };
    const scopeLabel = effectiveScope === 'admin' ? 'Admin Workspace' : 'Seller Workspace';
    return createPortal(
        <div role="dialog" aria-modal="true" aria-label="Quick command palette" className="fixed inset-0 z-[260] flex items-start justify-center bg-stone-950/45 px-4 pt-[12vh] backdrop-blur-[2px]" onMouseDown={(e) => { if (e.target === e.currentTarget) { onClose(); } }}>
            <div className="w-full max-w-xl overflow-hidden rounded-2xl border border-stone-200/90 bg-white shadow-2xl shadow-stone-950/25 ring-1 ring-black/5">
                <div className="flex items-center gap-3 border-b border-stone-100 px-4 py-3">
                    <Search size={18} className="shrink-0 text-clay-600" />
                    <input
                        ref={inputRef}
                        type="text"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        onKeyDown={handleKeyDown}
                        placeholder={ effectiveScope === 'admin' ? 'Jump to any admin page or search users, orders, disputes...' : 'Jump to any module or search orders, products, staff...' }
                        className="w-full border-0 bg-transparent p-0 text-sm font-medium text-stone-900 placeholder:text-stone-400 focus:outline-none focus:ring-0"
                    />
                    {isLoading ? (
                        <Loader2 size={15} className="shrink-0 animate-spin text-clay-600" />
                    ) : query ? (
                        <button type="button" onClick={() => { setQuery(''); inputRef.current?.focus(); }} aria-label="Clear command query" className="shrink-0 rounded-lg p-1 text-stone-400 hover:bg-stone-100 hover:text-stone-700">
                            <X size={15} />
                        </button>
                    ) : null}
                    <button type="button" onClick={onClose} className="shrink-0 rounded-md border border-stone-200 bg-stone-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-stone-500 hover:bg-stone-100">ESC</button>
                </div>
                <div ref={listRef} className="max-h-[55vh] overflow-y-auto p-2">
                    {matchedCommands.length > 0 && (
                        <div className="mb-1.5">
                            <p className="px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-stone-400">{cleanQuery ? 'Matching Pages' : `Quick Navigation · ${scopeLabel}`}</p>
                            <div className="space-y-0.5">
                                {matchedCommands.map((cmd, idx) => {
                                    const Icon = cmd.icon;
                                    const isActive = activeIndex === idx;
                                    return (
                                        <button key={`${cmd.cmd}-${cmd.url}`} type="button" data-palette-index={idx} onMouseEnter={() => setActiveIndex(idx)} onClick={() => onNavigate(cmd.url)} className={`flex w-full items-center justify-between gap-3 rounded-xl px-2.5 py-2 text-left text-xs font-semibold ${ isActive ? 'bg-clay-50 text-clay-900' : 'text-stone-700 hover:bg-stone-50' }`}>
                                            <div className="flex min-w-0 items-center gap-2.5"><span className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-lg ${ cmd.color || 'bg-stone-100 text-stone-600' }`}>{Icon ? <Icon size={14} /> : <Command size={14} />}</span> <span className="truncate">{cmd.label}</span></div>
                                            <span className="shrink-0 flex items-center gap-1.5 text-[10px] font-mono text-stone-400"><span>{cmd.cmd.replace(/^>\s*/, '')}</span> {isActive && <ArrowRight size={12} className="text-clay-600" />}</span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    {!query.startsWith('>') && results.length > 0 && (
                        <div className="mt-2 border-t border-stone-100 pt-2">
                            <p className="px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-stone-400">Live Workspace Records</p>
                            <div className="space-y-0.5">
                                {results.map((item, idx) => {
                                    const combinedIdx = matchedCommands.length + idx;
                                    const isActive = activeIndex === combinedIdx;
                                    return (
                                        <button key={`${item.type}-${item.id || item.url}-${idx}`} type="button" data-palette-index={combinedIdx} onMouseEnter={() => setActiveIndex(combinedIdx)} onClick={() => onNavigate(item.url)} className={`flex w-full items-center justify-between gap-3 rounded-xl px-2.5 py-2 text-left ${ isActive ? 'bg-clay-50 text-clay-900' : 'text-stone-700 hover:bg-stone-50' }`}>
                                            <div className="flex min-w-0 items-center gap-2.5">
                                                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-stone-100 text-stone-600">{getResultIcon(item.type)}</span>
                                                <div className="min-w-0"><p className="truncate text-xs font-bold text-stone-900">{item.title || item.name || item.label}</p> {(item.subtitle || item.meta) && (<p className="truncate text-[11px] text-stone-500">{item.subtitle || item.meta}</p>)}</div>
                                            </div>
                                            <span className="shrink-0 rounded-md bg-stone-100 px-1.5 py-0.5 text-[10px] font-bold text-stone-500">{item.type}</span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    {combinedItems.length === 0 && !isLoading && (
                        <div className="py-10 text-center"><Search size={24} className="mx-auto mb-2 text-stone-300" /> <p className="text-xs font-bold text-stone-700">No matching commands or records</p> <p className="mt-0.5 text-[11px] text-stone-400">Try searching by order number, product name, or module name.</p></div>
                    )}
                </div>
                <div className="flex items-center justify-between border-t border-stone-100 bg-stone-50/80 px-4 py-2 text-[10px] font-semibold text-stone-500">
                    <div className="flex items-center gap-3"><span className="inline-flex items-center gap-1"><kbd className="rounded border border-stone-200 bg-white px-1 py-0.5 font-mono text-[9px]">↑↓</kbd> Navigate</span> <span className="inline-flex items-center gap-1"><kbd className="rounded border border-stone-200 bg-white px-1 py-0.5 font-mono text-[9px]"><CornerDownLeft size={9} /></kbd> Open</span></div>
                    <span className="font-mono text-[10px] text-stone-400">Ctrl+K</span>
                </div>
            </div>
        </div>,
        document.body
    );
}