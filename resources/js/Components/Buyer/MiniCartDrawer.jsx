/* global route */
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from '@/lib/motion';
import { ArrowRight, Minus, Plus, ShoppingBag, ShoppingCart, Trash2 } from 'lucide-react';
import SlideOverDrawer from '@/Components/SlideOverDrawer';
import ProgressiveImage from '@/Components/ProgressiveImage';
import AnimatedCounter from '@/Components/AnimatedCounter';
import { useToast } from '@/Components/ToastContext';
import { resolveImageUrl } from '@/lib/media';
const getCartKey = (item) => item.cart_key || String(item.id);
export default function MiniCartDrawer({ show, onClose }) {
    const { auth } = usePage().props;
    const { addToast } = useToast();
    const shouldReduceMotion = useReducedMotion();
    const [localCart, setLocalCart] = useState({});
    const [loading, setLoading] = useState(false);
    const [hasLoadedOnce, setHasLoadedOnce] = useState(false);
    const qtyTimersRef = useRef({});
    const previousQtyRef = useRef({});
    const currency = useMemo(
        () => new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2, maximumFractionDigits: 2 }),
        []
    );
    const isPendingArtisan = auth?.user?.role === 'artisan' && auth?.user?.artisan_status === 'pending';
    const isAdmin = auth?.user?.role === 'super_admin' || auth?.user?.role === 'admin';
    useEffect(() => {
        return () => { Object.values(qtyTimersRef.current).forEach(clearTimeout); };
    }, []);
    useEffect(() => {
        if (!show) return undefined;
        let active = true;
        setLoading(true);
        window.axios
            .get(route('cart.index'), { headers: { Accept: 'application/json' } })
            .then((res) => {
                if (!active) return;
                const serverCart = res.data?.cart || {};
                setLocalCart(serverCart);
                setHasLoadedOnce(true);
                const count = Object.values(serverCart).reduce((sum, entry) => sum + (Number(entry?.qty) || 0), 0);
                window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count } }));
            })
            .catch(() => {
                if (!active) return;
                setHasLoadedOnce(true);
            })
            .finally(() => { if (active) setLoading(false); });
        return () => { active = false; };
    }, [show]);
    const syncCartCount = (cartMap) => {
        const nextCount = Object.values(cartMap || {}).reduce((sum, entry) => sum + (Number(entry?.qty) || 0), 0);
        try {
            localStorage.setItem('lk_cart_count', String(nextCount));
        } catch { /* noop */ }
        window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count: nextCount } }));
    };
    const cartItems = useMemo(() => Object.values(localCart || {}), [localCart]);
    const availableItems = useMemo(() => cartItems.filter((item) => item.is_available !== false), [cartItems]);
    const unavailableCount = cartItems.length - availableItems.length;
    const totalItems = useMemo(
        () => availableItems.reduce((sum, item) => sum + (Number(item.qty) || 0), 0),
        [availableItems]
    );
    const totalAmount = useMemo(
        () => availableItems.reduce((sum, item) => sum + (Number(item.price) || 0) * (Number(item.qty) || 0), 0),
        [availableItems]
    );
    const handleUpdateQty = (item, change) => {
        const key = Object.keys(localCart).find((k) => k === getCartKey(item) || getCartKey(localCart[k]) === getCartKey(item));
        if (!key || !localCart[key]) return;
        const minQty = item.is_b2b_supply && item.moq ? Number(item.moq) : 1;
        const nextQty = (Number(item.qty) || 1) + change;
        if (nextQty < minQty) return;
        if (item.stock && nextQty > item.stock) return;
        if (previousQtyRef.current[key] === undefined) { previousQtyRef.current[key] = localCart[key].qty; }
        const optimisticCart = {
            ...localCart,
            [key]: { ...localCart[key], qty: nextQty },
        };
        setLocalCart(optimisticCart);
        syncCartCount(optimisticCart);
        if (qtyTimersRef.current[key]) { clearTimeout(qtyTimersRef.current[key]); }
        qtyTimersRef.current[key] = setTimeout(async () => {
            try {
                const res = await window.axios.patch(route('cart.update'), { id: key, qty: nextQty });
                delete previousQtyRef.current[key];
                if (res.data?.cart) setLocalCart(res.data.cart);
                if (typeof res.data?.cart_count === 'number') {
                    window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count: res.data.cart_count } }));
                }
            } catch (error) {
                const revertQty = previousQtyRef.current[key] ?? item.qty;
                delete previousQtyRef.current[key];
                setLocalCart((prev) => {
                    if (!prev[key]) return prev;
                    const reverted = { ...prev, [key]: { ...prev[key], qty: revertQty } };
                    syncCartCount(reverted);
                    return reverted;
                });
                addToast(error.response?.data?.message || 'Could not update item quantity.', 'error');
            } finally { delete qtyTimersRef.current[key]; }
        }, 280);
    };
    const handleRemove = async (item) => {
        const key = Object.keys(localCart).find((k) => k === getCartKey(item) || getCartKey(localCart[k]) === getCartKey(item));
        if (!key || !localCart[key]) return;
        if (qtyTimersRef.current[key]) {
            clearTimeout(qtyTimersRef.current[key]);
            delete qtyTimersRef.current[key];
        }
        delete previousQtyRef.current[key];
        const prevCart = localCart;
        const removedItem = localCart[key];
        const nextCart = { ...localCart };
        delete nextCart[key];
        setLocalCart(nextCart);
        syncCartCount(nextCart);
        const canUndo = !removedItem.is_b2b_supply && removedItem.is_available !== false && Boolean(removedItem.id);
        addToast(
            `Removed "${removedItem.name}" from cart.`,
            'info',
            4500,
            canUndo
                ? () => {
                    setLocalCart((curr) => {
                        const restored = { ...curr, [key]: removedItem };
                        syncCartCount(restored);
                        return restored;
                    });
                    window.axios
                        .post(route('cart.store'), { product_id: removedItem.id, quantity: removedItem.qty || 1, variant: removedItem.variant || 'Standard' })
                        .then((res) => {
                            if (res.data?.cart) setLocalCart(res.data.cart);
                            if (typeof res.data?.cart_count === 'number') {
                                window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count: res.data.cart_count } }));
                            }
                        })
                        .catch(() => { addToast('Could not restore item to cart.', 'error'); });
                }
                : null,
            'Undo'
        );
        try {
            const res = await window.axios.delete(route('cart.destroy'), { data: { id: key } });
            if (typeof res.data?.cart_count === 'number') {
                window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count: res.data.cart_count } }));
            }
        } catch (error) { setLocalCart(prevCart); syncCartCount(prevCart); addToast(error.response?.data?.message || 'Failed to remove item from cart.', 'error'); }
    };
    const handleCheckout = () => {
        if (!auth?.user) {
            onClose();
            router.visit(route('login'));
            return;
        }
        const selectedKeys = availableItems.map((item) => getCartKey(item));
        if (selectedKeys.length === 0) return;
        onClose();
        router.get(route('checkout.create'), { items: selectedKeys });
    };
    const footerContent = availableItems.length > 0 ? (
        <div className="space-y-3">
            <div className="flex items-baseline justify-between"><span className="text-xs font-semibold text-stone-500">Subtotal ({totalItems} {totalItems === 1 ? 'item' : 'items'})</span> <span className="text-lg font-black text-clay-700"><AnimatedCounter value={totalAmount} animateOnMount={false} formatter={(v) => currency.format(v)} /></span></div>
            {unavailableCount > 0 && (<p className="text-[11px] font-medium text-amber-700">{unavailableCount} unavailable {unavailableCount === 1 ? 'piece' : 'pieces'} excluded from checkout.</p>)}
            <div className="grid grid-cols-2 gap-2">
                <Link href={route('cart.index')} onClick={onClose} className="inline-flex items-center justify-center rounded-xl border border-stone-200 bg-white px-3 py-2.5 text-xs font-bold text-stone-700 hover:bg-stone-50 active:scale-[0.97] transition-[background-color,transform] duration-150 min-h-[42px]">View Full Cart</Link>
                {!isAdmin && !isPendingArtisan ? (
                    <button type="button" onClick={handleCheckout} className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-clay-600 px-3 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-clay-700 active:scale-[0.97] transition-[background-color,transform] duration-150 min-h-[42px]"><span>Checkout</span> <ArrowRight size={14} /></button>
                ) : (
                    <Link href={route('cart.index')} onClick={onClose} className="inline-flex items-center justify-center rounded-xl bg-stone-900 px-3 py-2.5 text-xs font-bold text-white min-h-[42px]">Manage Cart</Link>
                )}
            </div>
        </div>
    ) : null;
    return (
        <SlideOverDrawer show={show} onClose={onClose} title="Your Cart" subtitle={totalItems > 0 ? `${totalItems} handcrafted ${totalItems === 1 ? 'piece' : 'pieces'} ready` : undefined} position="right" widthClass="max-w-md" bodyClassName="relative flex-1 overflow-y-auto custom-scrollbar p-4" footer={footerContent}>
            {loading && !hasLoadedOnce ? (
                <div className="space-y-3">
                    {[1, 2, 3].map((idx) => (
                        <div key={idx} className="flex gap-3 rounded-xl border border-stone-100 p-3 animate-pulse">
                            <div className="h-16 w-16 rounded-lg bg-stone-200 shrink-0" />
                            <div className="flex-1 space-y-2 py-1"><div className="h-3 w-3/4 rounded bg-stone-200" /> <div className="h-3 w-1/3 rounded bg-stone-100" /> <div className="h-6 w-24 rounded bg-stone-100" /></div>
                        </div>
                    ))}
                </div>
            ) : cartItems.length === 0 ? (
                <div className="flex flex-col items-center justify-center py-16 text-center"><div className="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-clay-50 text-clay-600"> <ShoppingBag size={24} /></div>
                    <h3 className="text-sm font-bold text-stone-900">Your cart is empty</h3>
                    <p className="mt-1 max-w-xs text-xs text-stone-500">Explore handcrafted pottery and artisan works from Cavite workshops.</p>
                    <Link href={route('shop.index')} onClick={onClose} className="mt-5 inline-flex items-center gap-1.5 rounded-xl bg-clay-600 px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-clay-700 active:scale-[0.97] transition-[background-color,transform] duration-150"><ShoppingCart size={14} /> <span>Browse Marketplace</span></Link>
                </div>
            ) : (
                <div className="space-y-2.5">
                    <AnimatePresence initial={false}>
                        {cartItems.map((item) => {
                            const key = getCartKey(item);
                            const isAvailable = item.is_available !== false;
                            const minQty = item.is_b2b_supply && item.moq ? Number(item.moq) : 1;
                            return (
                                <motion.div key={key} layout={!shouldReduceMotion} initial={false} exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, height: 0, overflow: 'hidden' }}>
                                    <div className={`flex gap-3 rounded-xl border p-3 ${ isAvailable ? 'border-stone-200/80 bg-white' : 'border-amber-200/70 bg-amber-50/40 opacity-80' }`}>
                                        <div className="h-16 w-16 shrink-0 overflow-hidden rounded-lg border border-stone-100"><ProgressiveImage src={resolveImageUrl(item.img || item.image)} alt={item.name} className="h-full w-full object-cover" /></div>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-start justify-between gap-2">
                                                {item.slug ? (
                                                    <Link href={route('product.show', item.slug)} onClick={onClose} className="line-clamp-2 text-xs font-bold text-stone-900 hover:text-clay-700 transition-colors leading-snug">{item.name}</Link>
                                                ) : (
                                                    <p className="line-clamp-2 text-xs font-bold text-stone-700 leading-snug">{item.name}</p>
                                                )}
                                                <button type="button" onClick={() => handleRemove(item)} aria-label={`Remove ${item.name}`} className="shrink-0 rounded-lg p-1 text-stone-400 hover:bg-rose-50 hover:text-rose-600 active:scale-90 transition-[background-color,color,transform] duration-150">
                                                    <Trash2 size={13} />
                                                </button>
                                            </div>
                                            <p className="mt-0.5 text-[11px] text-stone-400 truncate">{item.shop_name || item.seller || 'Artisan Workshop'}</p>
                                            <div className="mt-2 flex items-center justify-between gap-2">
                                                <span className="text-xs font-black tabular-nums text-clay-700">{currency.format((Number(item.price) || 0) * (Number(item.qty) || 1))}</span>
                                                {isAvailable ? (
                                                    <div className="inline-flex items-center rounded-lg border border-stone-200 bg-stone-50/70">
                                                        <button type="button" onClick={() => handleUpdateQty(item, -1)} disabled={item.qty <= minQty} aria-label="Decrease quantity" className="flex h-6 w-6 items-center justify-center text-stone-600 hover:bg-white active:scale-90 transition disabled:opacity-35">
                                                            <Minus size={11} />
                                                        </button>
                                                        <span className="w-7 text-center text-xs font-bold tabular-nums text-stone-900">{item.qty}</span>
                                                        <button type="button" onClick={() => handleUpdateQty(item, 1)} disabled={Boolean(item.stock) && item.qty >= item.stock} aria-label="Increase quantity" className="flex h-6 w-6 items-center justify-center text-stone-600 hover:bg-white active:scale-90 transition disabled:opacity-35">
                                                            <Plus size={11} />
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Unavailable</span>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </motion.div>
                            );
                        })}
                    </AnimatePresence>
                </div>
            )}
        </SlideOverDrawer>
    );
}