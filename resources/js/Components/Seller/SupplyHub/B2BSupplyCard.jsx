import React, { useState } from 'react';
import { Store, ShieldCheck, MapPin, Plus, Minus, ShoppingCart, Bike, Car, Truck, Eye, Building2 } from 'lucide-react';
import { router } from '@inertiajs/react';
import { resolveImageUrl } from '@/lib/media';
const formatCurrency = (val) => `₱${Number(val || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const formatSupplyUnit = (unit, count) => {
    if (!unit) return 'pcs';
    if (count <= 1 || unit.toLowerCase().endsWith('s')) return unit;
    return `${unit}s`;
};
function B2BSupplyCard({ supply, item: propItem, quantity: controlledQuantity, onQuantityChange, onAddToCart, onQuickOrder, onOpenDetail, onViewDetail }) {
    const item = supply || propItem;
    const minOrderQty = Math.max(1, Number(item?.moq) || 1);
    const [localQty, setLocalQty] = useState(minOrderQty);
    if (!item) return null;
    const qty = controlledQuantity !== undefined ? controlledQuantity : localQty;
    const handleQtyChange = (newQty) => {
        const validated = Math.max(minOrderQty, Math.min(Number(item.stock) || 9999, newQty));
        if (onQuantityChange) {
            onQuantityChange(item, validated);
        } else { setLocalQty(validated); }
    };
    const handleDetailClick = () => {
        if (onViewDetail) {
            onViewDetail(item);
        } else if (onOpenDetail) { onOpenDetail(item); }
    };
    const handleQuickOrderClick = () => {
        if (onQuickOrder) {
            onQuickOrder(item, qty);
        } else if (onAddToCart) { onAddToCart(item, qty); router.visit(route('seller.supply-hub.cart')); }
    };
    const hasDiscount = item.wholesale_price && item.wholesale_min_qty && qty >= item.wholesale_min_qty;
    const unitPrice = hasDiscount ? Number(item.wholesale_price) : Number(item.effective_price || item.price || 0);
    const totalWeight = Math.round((qty * (Number(item.weight) || 1.0) * 1.10) * 10) / 10;
    const discountPercentage = (item.wholesale_price && (item.effective_price || item.price)) ? Math.round((((item.effective_price || item.price) - item.wholesale_price) / (item.effective_price || item.price)) * 100) : null;
    const vehicleLabel = totalWeight > 300 ? 'Large Van' : totalWeight > 200 ? 'MPV' : totalWeight > 20 ? 'Sedan' : 'Motorcycle';
    const sellerName = item.seller?.shop_name || item.seller?.name || item.shop_name || 'Artisan Workshop';
    const sellerCity = item.seller?.city || item.city || 'Cavite';
    const isSellerVerified = item.seller?.is_verified ?? true;
    return (
        <div className="group bg-white rounded-2xl border border-stone-200/90 shadow-2xs hover:shadow-md hover:border-stone-300 transition-all duration-200 flex flex-col overflow-hidden">
            <div onClick={handleDetailClick} className="aspect-4/3 relative overflow-hidden bg-stone-100 border-b border-stone-150 cursor-pointer">
                <img loading="lazy" decoding="async" src={resolveImageUrl(item.img || item.image)} alt={item.name} className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.04]" onError={(e) => { e.target.onerror = null; e.target.src = '/images/placeholder.svg'; }} />
                <div className="absolute top-1.5 left-1.5 right-1.5 sm:top-2 sm:left-2 sm:right-2 z-10 flex items-center justify-between pointer-events-none gap-1">
                    <span className="bg-stone-900/80 text-white text-[9px] sm:text-[10px] font-bold px-1.5 sm:px-2 py-0.5 rounded-md shadow-2xs whitespace-nowrap">Min. {minOrderQty} {formatSupplyUnit(item.supply_unit, minOrderQty)}</span>
                    {discountPercentage && discountPercentage > 0 && (<span className="bg-rose-600 text-white text-[9px] sm:text-[10px] font-extrabold px-1.5 sm:px-2 py-0.5 rounded-full shadow-xs whitespace-nowrap">-{discountPercentage}%</span>)}
                </div>
                <div className="absolute inset-0 bg-stone-900/20 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center pointer-events-none"><span className="bg-white/95 text-stone-900 text-[11px] font-bold px-3 py-1.5 rounded-xl shadow-md inline-flex items-center gap-1.5 whitespace-nowrap"><Eye size={13} className="text-clay-600 shrink-0" /> View Details</span></div>
            </div>
            <div className="p-2.5 sm:p-3.5 flex flex-col flex-1 justify-between space-y-2 sm:space-y-2.5">
                <div className="space-y-1 sm:space-y-1.5">
                    <div className="flex items-center justify-between gap-1.5 text-[10px] sm:text-[11px] text-stone-500">
                        <div className="flex items-center gap-1 min-w-0 flex-1 font-medium">
                            {item.seller?.is_supplier ? (
                                <Building2 size={11} className="text-emerald-600 shrink-0" />
                            ) : (
                                <Store size={11} className="text-clay-600 shrink-0" />
                            )}
                            <span className="truncate font-semibold text-stone-800" title={sellerName}>{sellerName}</span>
                            {item.seller?.is_supplier ? (
                                <span className="hidden sm:inline-block px-1.5 py-0.2 rounded text-[8px] font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200 shrink-0 uppercase tracking-wider">Factory Direct</span>
                            ) : (
                                isSellerVerified && (
                                    <ShieldCheck size={11} className="text-blue-600 shrink-0" />
                                )
                            )}
                        </div>
                        <span className="hidden min-[480px]:flex items-center gap-0.5 text-stone-400 shrink-0 text-[9px] sm:text-[10px]"><MapPin size={9} /> {sellerCity}</span>
                    </div>
                    <div>
                        <h3 onClick={handleDetailClick} className="font-bold text-stone-900 text-xs line-clamp-2 min-h-[2rem] leading-snug group-hover:text-clay-700 transition-colors cursor-pointer" title={item.name}>{item.name}</h3>
                        <div className="flex flex-wrap items-center gap-1 mt-1">
                            <span className="inline-block rounded bg-stone-100 px-1.5 py-0.2 text-[8px] sm:text-[9px] font-semibold text-stone-600">{item.category}</span>
                            {item.lead_time && item.lead_time <= 2 && (<span className="inline-flex items-center px-1.5 py-0.2 rounded text-[8px] sm:text-[9px] font-bold bg-amber-50 text-amber-800 border border-amber-200/70">⚡ Ships in {item.lead_time}d</span>)}
                            {item.firing_method && (<span className="inline-flex items-center px-1.5 py-0.2 rounded text-[8px] sm:text-[9px] font-medium bg-stone-100 text-stone-700">{item.firing_method}</span>)}
                            {item.clay_type && (<span className="inline-flex items-center px-1.5 py-0.2 rounded text-[8px] sm:text-[9px] font-medium bg-stone-100 text-stone-700">{item.clay_type}</span>)}
                            {item.food_safe && (<span className="inline-flex items-center px-1.5 py-0.2 rounded text-[8px] sm:text-[9px] font-medium bg-emerald-50 text-emerald-800">Food Safe</span>)}
                        </div>
                    </div>
                    <div className="pt-0.5 flex flex-wrap items-baseline justify-between gap-1">
                        <div><span className="text-xs sm:text-sm font-extrabold text-stone-900">{formatCurrency(unitPrice)}</span> <span className="text-[9px] sm:text-[10px] text-stone-400 ml-0.5">/{item.supply_unit || 'pcs'}</span></div>
                        {item.wholesale_price && item.wholesale_min_qty && (
                            <span className={`text-[9px] sm:text-[10px] font-bold px-1.5 py-0.2 rounded ${
                                hasDiscount ? 'bg-emerald-100 text-emerald-800 font-extrabold' : 'bg-stone-100 text-stone-600'
                            }`}>
                                {formatCurrency(item.wholesale_price)} ({item.wholesale_min_qty}+)
                            </span>
                        )}
                    </div>
                    <div className="rounded-lg bg-stone-50 border border-stone-150 px-1.5 sm:px-2 py-0.5 text-[9px] sm:text-[10px] text-stone-600 flex items-center justify-between">
                        <span className="flex items-center gap-1 font-medium truncate">
                            {totalWeight > 200 ? (
                                <Truck size={10} className="text-clay-600 shrink-0" />
                            ) : totalWeight > 20 ? (
                                <Car size={10} className="text-amber-600 shrink-0" />
                            ) : (
                                <Bike size={10} className="text-stone-500 shrink-0" />
                            )}
                            <span className="truncate">{vehicleLabel}</span>
                        </span>
                        <span className="font-semibold text-stone-600 shrink-0 ml-1">{totalWeight} kg</span>
                    </div>
                </div>
                <div className="pt-2 border-t border-stone-150 flex flex-col sm:flex-row items-stretch sm:items-center gap-1.5">
                    <div className="flex items-center gap-1.5 flex-1">
                        <div className="flex-1 flex items-center justify-between rounded-xl border border-stone-200 bg-stone-50/50 shrink-0 h-10 sm:h-[38px] min-h-[40px] sm:min-h-[38px]">
                            <button type="button" onClick={() => handleQtyChange(qty - 1)} disabled={qty <= minOrderQty} className="px-2.5 sm:px-2 min-w-[32px] sm:min-w-0 h-full text-stone-600 hover:bg-stone-100 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer transition active:scale-95 flex items-center justify-center" aria-label="Decrease quantity">
                                <Minus size={11} />
                            </button>
                            <span className="px-1 text-xs font-bold text-stone-900 min-w-[18px] sm:min-w-[22px] text-center">{qty}</span>
                            <button type="button" onClick={() => handleQtyChange(qty + 1)} disabled={qty >= (Number(item.stock) || 9999)} className="px-2.5 sm:px-2 min-w-[32px] sm:min-w-0 h-full text-stone-600 hover:bg-stone-100 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer transition active:scale-95 flex items-center justify-center" aria-label="Increase quantity">
                                <Plus size={11} />
                            </button>
                        </div>
                        <button
                            type="button"
                            onClick={() => onAddToCart && onAddToCart(item, qty)}
                            className="h-10 w-10 sm:h-[38px] sm:w-[38px] min-h-[40px] min-w-[40px] sm:min-h-[38px] sm:min-w-[38px] flex items-center justify-center rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-stone-50 hover:border-stone-300 transition-all shadow-2xs shrink-0 cursor-pointer active:scale-95"
                            title="Add to Cart"
                            aria-label="Add to cart"
                        >
                            <ShoppingCart size={14} className="sm:w-3.5 sm:h-3.5" />
                        </button>
                    </div>
                    <button type="button" onClick={handleQuickOrderClick} className="w-full sm:w-auto sm:flex-1 h-10 sm:h-[38px] min-h-[40px] sm:min-h-[38px] flex items-center justify-center rounded-xl bg-clay-600 px-3 text-xs font-bold text-white shadow-2xs hover:bg-clay-700 transition-all cursor-pointer active:scale-95"><span>Order</span></button>
                </div>
            </div>
        </div>
    );
}
export default React.memo(B2BSupplyCard);