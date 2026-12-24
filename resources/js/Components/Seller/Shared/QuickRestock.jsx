import React from 'react';
import { Popover, PopoverButton, PopoverPanel, Transition } from '@headlessui/react';
export default function QuickRestock({ item, canEdit, onRestock, unit = 'units', type = 'product' }) {
    const [amount, setAmount] = React.useState('');
    const stockValue = type === 'product' ? item.stock : item.quantity;
    const submitAmount = (numAmount, close) => {
        if (!numAmount || numAmount <= 0) return;
        onRestock(item, numAmount);
        setAmount('');
        close();
    };
    const handleSubmit = (e, close) => {
        e.preventDefault();
        submitAmount(parseInt(amount, 10), close);
    };
    return (
        <Popover className="relative">
            {({ close }) => (
                <>
                    <PopoverButton
                        disabled={!canEdit}
                        title={canEdit ? 'Click to quick restock' : 'Read only'}
                        className={`px-2.5 py-1 rounded-full text-[10px] font-bold border tabular-nums transition-[background-color,border-color,box-shadow,transform] duration-150 ease-snappy active:scale-95 hover:ring-2 hover:ring-offset-1 focus:outline-none whitespace-nowrap inline-flex items-center justify-center gap-1 ${
                            stockValue < (item.min_stock || 10)
                                ? 'bg-rose-50 text-rose-600 border-rose-100 hover:ring-rose-200'
                                : 'bg-emerald-50 text-emerald-600 border-emerald-100 hover:ring-emerald-200'
                        } ${item._stockPending ? 'animate-pulse' : ''}`}
                    >
                        <span>{stockValue}</span>
                        <span>{unit}</span>
                    </PopoverButton>
                    <Transition as={React.Fragment} enter="transition-[opacity,transform] ease-snappy duration-150" enterFrom="opacity-0 translate-y-1 scale-[0.97]" enterTo="opacity-100 translate-y-0 scale-100" leave="transition-[opacity,transform] ease-snappy duration-100" leaveFrom="opacity-100 translate-y-0 scale-100" leaveTo="opacity-0 translate-y-1 scale-[0.97]">
                        <PopoverPanel anchor={{ to: 'bottom', gap: 8 }} className="origin-top z-[200] w-52 rounded-2xl bg-white p-3.5 shadow-[0_20px_50px_rgba(0,0,0,0.15)] border border-stone-100 focus:outline-none">
                            <form onSubmit={(e) => handleSubmit(e, close)} className="space-y-2.5">
                                <div>
                                    <label className="text-[10px] font-black uppercase tracking-widest text-stone-400 block mb-1.5">Quick Restock</label>
                                    <div className="mb-2 flex items-center gap-1.5">
                                        {[5, 10, 25].map((preset) => (
                                            <button key={preset} type="button" onClick={() => submitAmount(preset, close)} className="flex-1 rounded-lg border border-stone-200 bg-stone-50 py-1 text-[11px] font-bold text-stone-700 hover:border-clay-300 hover:bg-clay-50 hover:text-clay-700 active:scale-95 transition-[background-color,border-color,color,transform] duration-150">
                                                +{preset}
                                            </button>
                                        ))}
                                    </div>
                                    <input autoFocus type="number" min="1" placeholder="Custom amount..." value={amount} onChange={(e) => setAmount(e.target.value)} className="w-full rounded-xl border-stone-200 bg-stone-50 py-1.5 px-3 text-sm focus:border-clay-500 focus:ring-clay-500" />
                                </div>
                                <div className="flex gap-2">
                                    <button type="button" onClick={close} className="flex-1 rounded-lg px-2 py-1.5 text-[11px] font-bold text-stone-500 hover:bg-stone-50 transition-colors">Cancel</button>
                                    <button type="submit" disabled={!amount || parseInt(amount, 10) <= 0} className="flex-1 rounded-lg bg-clay-600 px-2 py-1.5 text-[11px] font-bold text-white shadow-sm hover:bg-clay-700 active:scale-95 transition-[background-color,transform] duration-150 disabled:opacity-50">Add</button>
                                </div>
                            </form>
                        </PopoverPanel>
                    </Transition>
                </>
            )}
        </Popover>
    );
}