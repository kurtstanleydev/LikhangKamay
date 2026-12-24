import React from 'react';
import { Star, Check, Package, Clock, Award, X, Users, Ruler } from 'lucide-react';
import DiscountCountdownBadge from '@/Components/Consumer/DiscountCountdownBadge';
export default function ProductDetailsCard({ product, productRating, onOpenHeightComparison }) {
    return (
        <div className="p-3.5 sm:p-5 sm:pb-3 lg:col-span-7">
            <h1 className="text-xl font-bold text-gray-900 leading-tight mb-1">{product.name}</h1>
            <div className="flex flex-wrap items-center gap-2.5 text-xs mb-3">
                <div className="flex items-center gap-1">
                    <span className="text-clay-600 font-bold underline">{productRating}</span>
                    <div className="flex items-center gap-0.5">{[1, 2, 3, 4, 5].map((s) => (<Star key={s} size={10} className={s <= Math.round(productRating) ? 'fill-clay-600 text-clay-600' : 'text-gray-300'} />))}</div>
                </div>
                <span className="text-gray-300">|</span>
                <span className="text-gray-500 font-medium">{product.reviews_count || 0} Reviews</span>
                {product.sold > 0 && (<><span className="text-gray-300">|</span><span className="text-gray-500 font-medium">{product.sold} Sold</span></>)}
            </div>
            <div className="bg-clay-50/50 px-3.5 py-2.5 rounded-xl mb-3.5 border border-clay-100">
                {product.has_discount || product.discount_info ? (
                    <div>
                        <div className="flex items-baseline gap-2.5 flex-wrap">
                            <span className="text-xl sm:text-2xl font-bold text-clay-700">PHP {Number(product.effective_price || product.price).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</span>
                            <span className="text-sm font-semibold text-gray-400 line-through">PHP {Number(product.discount_info?.original_price || product.price).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</span>
                            {product.discount_info?.is_followers_only ? (
                                <span className="bg-sky-800 text-white text-[11px] font-bold px-2.5 py-0.5 rounded-full shadow-xs flex items-center gap-1"><Users size={11} /> {product.discount_info?.percentage_off ? `-${product.discount_info.percentage_off}% Followers Only` : 'Followers Deal'}</span>
                            ) : (
                                <span className="bg-rose-600 text-white text-[11px] font-bold px-2.5 py-0.5 rounded-full shadow-xs">{product.discount_info?.percentage_off ? `-${product.discount_info.percentage_off}% OFF` : 'PROMO'}</span>
                            )}
                        </div>
                        {product.discount_info?.saved_amount > 0 && (<p className="text-xs text-emerald-700 font-semibold mt-1">You save PHP {Number(product.discount_info.saved_amount).toLocaleString('en-PH', { minimumFractionDigits: 2 })}!</p>)}
                        {product.discount_info?.is_followers_only && (<p className="text-[11px] text-sky-800 font-semibold mt-1.5 flex items-center gap-1.5"><Users size={12} className="shrink-0" /> Follow this artisan studio to enjoy this exclusive discounted rate!</p>)}
                        {product.discount_info?.end_at && (<div className="mt-2"><DiscountCountdownBadge endAt={product.discount_info.end_at} /></div>)}
                    </div>
                ) : (
                    <span className="text-xl sm:text-2xl font-bold text-clay-700">PHP {Number(product.price).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</span>
                )}
            </div>
            <div className="bg-stone-50/80 border border-stone-200/60 rounded-xl p-3.5 mb-3.5">
                <div className="flex items-center justify-between gap-2 border-b border-stone-200/60 pb-2 mb-2.5">
                    <h4 className="text-[10px] font-black uppercase tracking-[0.18em] text-stone-400">Item Details &amp; Dimensions</h4>
                    {(product.height > 0 || product.width > 0) && onOpenHeightComparison && (
                        <button type="button" onClick={onOpenHeightComparison} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-stone-100 text-stone-700 text-[10px] font-bold transition active:scale-95 border border-stone-200 cursor-pointer shrink-0 min-h-[36px] sm:min-h-0" title="Compare scale with an adult human and everyday items">
                            <Ruler size={11} className="text-amber-600 shrink-0" />
                            <span>Compare Scale</span>
                        </button>
                    )}
                </div>
                <div className="grid grid-cols-2 gap-x-4 gap-y-2.5 text-xs">
                    {product.clay_type && (<div><span className="block text-stone-400 font-bold uppercase tracking-wider text-[9px]">Material</span><span className="text-stone-800 font-semibold truncate block">{product.clay_type}</span></div>)}
                    {product.glaze_type && (<div><span className="block text-stone-400 font-bold uppercase tracking-wider text-[9px]">Finish</span><span className="text-stone-800 font-semibold truncate block">{product.glaze_type}</span></div>)}
                    {(product.height > 0 || product.width > 0) && (
                        <div>
                            <span className="block text-stone-400 font-bold uppercase tracking-wider text-[9px]">Dimensions</span>
                            <span className="text-stone-800 font-semibold block">{Math.round(product.height || 0)} × {Math.round(product.width || 0)} cm <span className="text-stone-400 text-[10px] font-normal">({((product.height || 0) / 2.54).toFixed(1)}″ × {((product.width || 0) / 2.54).toFixed(1)}″)</span></span>
                        </div>
                    )}
                    {product.weight > 0 && (
                        <div>
                            <span className="block text-stone-400 font-bold uppercase tracking-wider text-[9px]">Weight</span>
                            <span className="text-stone-800 font-semibold block">{Number(product.weight) >= 1000 ? `${(Number(product.weight) / 1000).toFixed(1)} kg` : `${product.weight} g`} <span className="text-stone-400 text-[10px] font-normal">({(Number(product.weight) / 453.592).toFixed(1)} lbs)</span></span>
                        </div>
                    )}
                    {product.firing_method && (<div><span className="block text-stone-400 font-bold uppercase tracking-wider text-[9px]">Firing</span><span className="text-stone-800 font-semibold truncate block">{product.firing_method}</span></div>)}
                    <div>
                        <span className="block text-stone-400 font-bold uppercase tracking-wider text-[9px] mb-0.5">Food Safe</span>
                        {product.food_safe ? (
                            <span className="text-emerald-700 font-bold inline-flex items-center gap-1 bg-emerald-50 border border-emerald-100 px-2 py-0.5 rounded-full text-[10px]"><Check size={10} /> Yes</span>
                        ) : (
                            <span className="text-rose-700 font-bold inline-flex items-center gap-1 bg-rose-50 border border-rose-100 px-2 py-0.5 rounded-full text-[10px]"><X size={10} /> No (Decorative)</span>
                        )}
                    </div>
                </div>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 border-t border-gray-100 pt-3.5 text-xs">
                <div className="flex items-start gap-2 p-2.5 bg-stone-50/70 border border-stone-100 rounded-lg"><Package size={14} className="text-clay-600 mt-0.5 shrink-0" /><div className="min-w-0"><span className="block text-gray-900 font-semibold text-[10px] uppercase">Handled With Care</span><span className="text-gray-500 text-[10px] leading-snug block">Packed for safer delivery.</span></div></div>
                <div className="flex items-start gap-2 p-2.5 bg-stone-50/70 border border-stone-100 rounded-lg"><Clock size={14} className="text-clay-600 mt-0.5 shrink-0" /><div className="min-w-0"><span className="block text-gray-900 font-semibold text-[10px] uppercase">Lead Time</span><span className="text-gray-500 text-[10px] leading-snug block">{product.lead_time || 3}–{(product.lead_time || 3) + 2} business days</span></div></div>
                <div className="flex items-start gap-2 p-2.5 bg-stone-50/70 border border-stone-100 rounded-lg"><Award size={14} className="text-clay-600 mt-0.5 shrink-0" /><div className="min-w-0"><span className="block text-gray-900 font-semibold text-[10px] uppercase">Handmade Piece</span><span className="text-gray-500 text-[10px] leading-snug block">Verified artisan shop.</span></div></div>
            </div>
        </div>
    );
}
