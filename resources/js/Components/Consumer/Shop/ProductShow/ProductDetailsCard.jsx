import React from 'react';
import { Star, Check, Package, Clock, Award, X, Users, Ruler } from 'lucide-react';
import DiscountCountdownBadge from '@/Components/Consumer/DiscountCountdownBadge';
export default function ProductDetailsCard({ product, productRating, onOpenHeightComparison }) {
    return (
        <div className="p-3.5 sm:p-5 lg:col-span-7">
            <h1 className="text-xl font-bold text-gray-900 leading-tight mb-1.5">{product.name}</h1>
            <div className="flex flex-wrap items-center gap-2.5 text-xs mb-3"><div className="flex items-center gap-1"> <span className="text-clay-600 font-bold underline">{productRating}</span> <div className="flex items-center gap-0.5">{[1, 2, 3, 4, 5].map(s => ( <Star key={s} size={10} className={s <= Math.round(productRating) ? 'fill-clay-600 text-clay-600' : 'text-gray-300'} /> ))}</div></div>
                <span className="text-gray-300">|</span>
                <span className="text-gray-500 font-medium">{product.reviews_count || 0} Reviews</span>
                {product.sold > 0 && (
                    <>
                        <span className="text-gray-300">|</span>
                        <span className="text-gray-500 font-medium">{product.sold} Sold</span>
                    </>
                )}
            </div>
            <div className="bg-clay-50/50 px-4 py-3.5 rounded-xl mb-4 border border-clay-100">
                {product.has_discount || product.discount_info ? (
                    <div>
                        <div className="flex items-baseline gap-2.5 flex-wrap">
                            <span className="text-xl sm:text-2xl font-bold text-clay-700">PHP {Number(product.effective_price || product.price).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</span>
                            <span className="text-sm font-semibold text-gray-400 line-through">PHP {Number(product.discount_info?.original_price || product.price).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</span>
                            {product.discount_info?.is_followers_only ? (
                                <span className="bg-sky-800 text-white text-[11px] font-bold px-2.5 py-0.5 rounded-full shadow-xs flex items-center gap-1"><Users size={11} /> {product.discount_info?.percentage_off ? `-${product.discount_info.percentage_off}% Followers Only` : 'Followers Deal'}</span>
                            ) : (
                                <span className="bg-rose-600 text-white text-[11px] font-bold px-2 py-0.5 rounded-full shadow-xs">{product.discount_info?.percentage_off ? `-${product.discount_info.percentage_off}% OFF` : 'PROMO'}</span>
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
            <div className="bg-[#FAF8F5]/85 border border-stone-200/40 rounded-2xl p-4 sm:p-5 mb-5 space-y-3 shadow-sm">
                <h4 className="text-[10px] font-black uppercase tracking-[0.2em] text-stone-400 border-b border-stone-200/50 pb-2 mb-2">Item Details & Dimensions</h4>
                <div className="grid grid-cols-2 gap-y-3 gap-x-4 text-[11px] sm:flex sm:flex-col sm:space-y-2 sm:text-xs">
                    {product.clay_type && (<div className="flex flex-col sm:flex-row sm:items-baseline"><span className="text-stone-400 font-bold uppercase tracking-wider mb-0.5 sm:w-24 sm:mb-0 text-[9px]">Material</span> <span className="text-stone-700 font-bold truncate">{product.clay_type}</span></div>)}
                    {product.glaze_type && (<div className="flex flex-col sm:flex-row sm:items-baseline"><span className="text-stone-400 font-bold uppercase tracking-wider mb-0.5 sm:w-24 sm:mb-0 text-[9px]">Finish</span> <span className="text-stone-700 font-bold truncate">{product.glaze_type}</span></div>)}
                    {(product.height > 0 || product.width > 0) && (
                        <div className="flex flex-col sm:flex-row sm:items-baseline justify-between gap-1">
                            <div className="flex flex-col sm:flex-row sm:items-baseline">
                                <span className="text-stone-400 font-bold uppercase tracking-wider mb-0.5 sm:w-24 sm:mb-0 text-[9px]">Dimensions</span>
                                <span className="text-stone-700 font-bold truncate">{Math.round(product.height || 0)} cm H × {Math.round(product.width || 0)} cm W <span className="text-stone-400 text-[10px] font-normal ml-1">({((product.height || 0) / 2.54).toFixed(1)}″ × {((product.width || 0) / 2.54).toFixed(1)}″)</span></span>
                            </div>
                            {onOpenHeightComparison && (
                                <button type="button" onClick={onOpenHeightComparison} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-stone-100 hover:bg-stone-200 text-stone-800 text-[10px] font-bold transition-all active:scale-95 border border-stone-200 cursor-pointer self-start sm:self-auto shrink-0 shadow-2xs min-h-[44px] sm:min-h-0 sm:px-2.5 sm:py-1" title="Compare scale with an adult human and everyday items">
                                    <Ruler size={12} className="text-amber-600 shrink-0" />
                                    <span>Compare Scale</span>
                                </button>
                            )}
                        </div>
                    )}
                    {product.weight > 0 && (
                        <div className="flex flex-col sm:flex-row sm:items-baseline">
                            <span className="text-stone-400 font-bold uppercase tracking-wider mb-0.5 sm:w-24 sm:mb-0 text-[9px]">Weight</span>
                            <span className="text-stone-700 font-bold truncate">{Number(product.weight) >= 1000 ? `${(Number(product.weight) / 1000).toFixed(1)} kg` : `${product.weight} g`} <span className="text-stone-400 text-[10px] font-normal ml-1">({(Number(product.weight) / 453.592).toFixed(1)} lbs)</span></span>
                        </div>
                    )}
                    {product.firing_method && (<div className="flex flex-col sm:flex-row sm:items-baseline"><span className="text-stone-400 font-bold uppercase tracking-wider mb-0.5 sm:w-24 sm:mb-0 text-[9px]">Firing</span> <span className="text-stone-700 font-bold truncate">{product.firing_method}</span></div>)}
                    <div className="flex flex-col sm:flex-row sm:items-center">
                        <span className="text-stone-400 font-bold uppercase tracking-wider mb-0.5 sm:w-24 sm:mb-0 text-[9px]">Food Safe</span>
                        {product.food_safe ? (
                            <span className="text-emerald-600 font-bold flex items-center gap-1 bg-emerald-50 border border-emerald-100/50 px-2 py-0.5 rounded-full text-[9px] sm:text-[10px] w-fit"><Check size={10} /> Yes</span>
                        ) : (
                            <span className="text-rose-600 font-bold flex items-center gap-1 bg-rose-50 border border-rose-100/50 px-2 py-0.5 rounded-full text-[9px] sm:text-[10px] w-fit"><X size={10} /> No (Decorative only)</span>
                        )}
                    </div>
                </div>
            </div>
            <div className="border-t border-gray-100 pt-5 space-y-2.5 text-xs">
                <div className="flex items-start gap-3 p-2.5 bg-gray-50 rounded-lg"><Package size={16} className="text-clay-600 mt-0.5 flex-shrink-0" /> <div><span className="block text-gray-900 font-semibold text-[11px] uppercase mb-0.5">Handled With Care</span> <span className="text-gray-600 text-[11px]">Packed carefully for safer delivery.</span></div></div>
                <div className="flex items-start gap-3 p-2.5 bg-gray-50 rounded-lg"><Clock size={16} className="text-clay-600 mt-0.5 flex-shrink-0" /> <div><span className="block text-gray-900 font-semibold text-[11px] uppercase mb-0.5">Lead Time</span> <span className="text-gray-600 text-[11px]">{product.lead_time || 3}-{(product.lead_time || 3) + 2} business days</span></div></div>
                <div className="flex items-start gap-3 p-2.5 bg-gray-50 rounded-lg"><Award size={16} className="text-clay-600 mt-0.5 flex-shrink-0" /> <div><span className="block text-gray-900 font-semibold text-[11px] uppercase mb-0.5">Handmade Piece</span> <span className="text-gray-600 text-[11px]">Made by a verified artisan shop.</span></div></div>
            </div>
        </div>
    );
}