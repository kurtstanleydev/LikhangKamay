/* global route */
import React, { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import useNetworkStatus from '@/hooks/useNetworkStatus';
import { Star, Award, Heart, ShoppingCart, Check } from 'lucide-react';
import { hasRating, formatRating } from '@/utils/rating';
import { trackSponsorshipEvent } from '@/utils/sponsorshipTracking';
import { formatPrice } from '@/utils/money';
import DiscountCountdownBadge from '@/Components/Consumer/DiscountCountdownBadge';
import ProgressiveImage from '@/Components/ProgressiveImage';
import { useToast } from '@/Components/ToastContext';
import { isProductWishlisted, toggleWishlistedProduct } from '@/utils/buyerSignals';
import { resolveImageUrl } from '@/lib/media';
import { supportsViewTransitions, visitWithViewTransition } from '@/lib/viewTransitions';
const ProductCard = React.memo(function ProductCard({ product, sponsoredPlacement, previewOnly = false }) {
    const { canPrefetch } = useNetworkStatus();
    const { auth } = usePage().props;
    const { addToast } = useToast() || {};
    const user = auth?.user;
    const isAdmin = user?.role === 'super_admin' || user?.role === 'admin';
    const isPendingArtisan = user?.role === 'artisan' && user?.artisan_status === 'pending';
    const [isWishlisted, setIsWishlisted] = useState(() =>
        user?.id && !previewOnly ? isProductWishlisted(product.id, user.id) : false
    );
    const [justAdded, setJustAdded] = useState(false);
    const [isAdding, setIsAdding] = useState(false);
    const addedTimerRef = useRef(null);
    useEffect(() => {
        return () => { if (addedTimerRef.current) clearTimeout(addedTimerRef.current); };
    }, []);
    const hasActiveDiscount = (product.has_discount || Boolean(product.discount_info)) && product.discount_info?.end_at;
    const targetUrl = previewOnly ? route('products.index', { search: product.name }) : route('product.show', product.slug);
    const canQuickBuy = !previewOnly && !isAdmin && !isPendingArtisan && (product.stock === undefined || Number(product.stock) > 0);
    const canQuickSave = !previewOnly && !isAdmin;
    const handleCardNavigate = (e) => {
        if (product.is_sponsored) {
            trackSponsorshipEvent({ productId: product.id, eventType: 'click', placement: sponsoredPlacement, oncePerSession: true });
        }
        if (
            !previewOnly &&
            supportsViewTransitions() &&
            !e.metaKey &&
            !e.ctrlKey &&
            !e.shiftKey &&
            !e.altKey &&
            e.button === 0
        ) { e.preventDefault(); visitWithViewTransition(targetUrl); }
    };
    const handleToggleWishlist = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (!user?.id) {
            if (addToast) addToast('Please log in to save items to your wishlist.', 'info');
            router.visit(route('login'));
            return;
        }
        const nextSaved = toggleWishlistedProduct(product, user.id);
        setIsWishlisted(nextSaved);
        if (!addToast) return;
        if (nextSaved) {
            addToast(`Saved "${product.name}" to wishlist.`, 'success', 2600);
        } else {
            addToast(
                `Removed "${product.name}" from wishlist.`,
                'info',
                4000,
                () => {
                    const restored = toggleWishlistedProduct(product, user.id);
                    setIsWishlisted(restored);
                },
                'Undo'
            );
        }
    };
    const handleQuickAdd = async (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (!user?.id) {
            if (addToast) addToast('Please log in to add items to your cart.', 'info');
            router.visit(route('login'));
            return;
        }
        if (isAdding) return;
        setIsAdding(true);
        setJustAdded(true);
        window.dispatchEvent(new CustomEvent('cart-add-animate', { detail: { quantity: 1 } }));
        try {
            const response = await window.axios.post(route('cart.store'), { product_id: product.id, quantity: 1 });
            if (typeof response.data?.cart_count === 'number') {
                window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count: response.data.cart_count } }));
            }
            if (addToast) addToast(`Added "${product.name}" to cart.`, 'success', 2600);
            if (addedTimerRef.current) clearTimeout(addedTimerRef.current);
            addedTimerRef.current = setTimeout(() => setJustAdded(false), 1500);
        } catch (error) {
            setJustAdded(false);
            window.dispatchEvent(new CustomEvent('cart-add-animate', { detail: { quantity: -1 } }));
            if (addToast) { addToast(error.response?.data?.message || 'Could not add item to cart.', 'error'); }
        } finally { setIsAdding(false); }
    };
    return (
        <div
            data-sponsored-placement={product.is_sponsored ? sponsoredPlacement : undefined}
            data-sponsored-product-id={product.is_sponsored ? product.id : undefined}
            className={`cv-auto group relative bg-white rounded-xl border transition-[border-color,box-shadow,transform] duration-200 ease-snappy flex flex-col h-full overflow-hidden hover-lift ${
                product.is_sponsored
                    ? 'border-amber-200 shadow-sm shadow-amber-50 hover:border-amber-400 hover:shadow-md'
                    : 'border-gray-100 hover:border-gray-200 hover:shadow-md'
            }`}
        >
            <div className="aspect-square relative overflow-hidden bg-stone-100">
                <Link href={targetUrl} prefetch={canPrefetch ? 'hover' : false} onClick={handleCardNavigate} className="block h-full w-full" aria-label={product.name}><ProgressiveImage src={resolveImageUrl(product.image || product.img)} alt={product.name} className="absolute inset-0 block h-full w-full object-cover transition-transform duration-300 ease-snappy group-hover:scale-[1.03]" /></Link>
                <div className="pointer-events-none absolute top-2 left-2 z-10 flex flex-col gap-1">
                    {hasActiveDiscount ? (
                        <DiscountCountdownBadge endAt={product.discount_info.end_at} compact />
                    ) : product.is_sponsored ? (
                        <span className="bg-amber-100 text-amber-700 text-[9px] font-bold px-1.5 py-0.5 rounded shadow-sm flex items-center gap-1 border border-amber-200"><Award size={9} /> Sponsored</span>
                    ) : product.is_new ? (
                        <span className="bg-clay-600 text-white text-[9px] font-bold px-1.5 py-0.5 rounded uppercase">New</span>
                    ) : null}
                </div>
                <div className="absolute top-2 right-2 z-20 flex flex-col items-end gap-1.5">
                    {product.has_discount || product.discount_info ? (
                        <span className={`pointer-events-none text-white text-[10px] font-extrabold px-2 py-0.5 rounded-full uppercase shadow-sm ${ product.discount_info?.is_followers_only ? 'bg-sky-800' : 'bg-rose-600' }`}>
                            {product.discount_info?.is_followers_only ? (product.discount_info?.percentage_off ? `-${product.discount_info.percentage_off}% Followers` : 'Followers Deal') : (product.discount_info?.percentage_off ? `-${product.discount_info.percentage_off}% OFF` : 'SALE')}
                        </span>
                    ) : null}
                    {canQuickSave && (
                        <button
                            type="button"
                            onClick={handleToggleWishlist}
                            aria-label={isWishlisted ? `Remove ${product.name} from wishlist` : `Save ${product.name} to wishlist`}
                            aria-pressed={isWishlisted}
                            className={`flex h-7 w-7 items-center justify-center rounded-full border shadow-xs transition-[transform,background-color,color,opacity] duration-150 ease-snappy active:scale-90 ${
                                isWishlisted
                                    ? 'border-rose-200 bg-rose-50/95 text-rose-600 opacity-100'
                                    : 'border-white/70 bg-white/95 text-stone-500 hover:bg-white hover:text-rose-500 sm:opacity-0 sm:group-hover:opacity-100 focus-visible:opacity-100'
                            }`}
                        >
                            <Heart size={13} className={isWishlisted ? 'fill-rose-500 text-rose-500' : ''} />
                        </button>
                    )}
                </div>
                {canQuickBuy && (
                    <button
                        type="button"
                        onClick={handleQuickAdd}
                        disabled={isAdding}
                        aria-label={`Quick add ${product.name} to cart`}
                        className={`absolute bottom-2 right-2 z-20 inline-flex items-center gap-1 rounded-full px-2.5 py-1.5 text-[10px] font-bold shadow-md transition-[transform,background-color,opacity] duration-150 ease-snappy active:scale-95 ${
                            justAdded
                                ? 'bg-emerald-600 text-white opacity-100'
                                : 'bg-stone-900/90 text-white hover:bg-clay-600 sm:opacity-0 sm:translate-y-1 sm:group-hover:opacity-100 sm:group-hover:translate-y-0 focus-visible:opacity-100 focus-visible:translate-y-0'
                        }`}
                    >
                        {justAdded ? (
                            <>
                                <Check size={11} strokeWidth={2.75} />
                                <span>Added</span>
                            </>
                        ) : (
                            <>
                                <ShoppingCart size={11} />
                                <span className="hidden sm:inline">Quick Add</span>
                            </>
                        )}
                    </button>
                )}
            </div>
            <Link href={targetUrl} prefetch={canPrefetch ? 'hover' : false} onClick={handleCardNavigate} className={`p-3 flex flex-col flex-1 justify-between active:opacity-85 ${product.is_sponsored ? 'bg-amber-50/10' : ''}`}>
                <div><h3 className={`text-xs font-bold line-clamp-2 leading-tight min-h-[2rem] mb-1 transition-colors ${product.is_sponsored ? 'text-amber-900 group-hover:text-amber-600' : 'text-gray-800 group-hover:text-clay-600'}`}>{product.name}</h3></div>
                <div className="mt-auto pt-1">
                    <div className="flex items-center gap-1 mb-1.5"><span className="text-[10px] text-gray-400 truncate">{product.seller}</span> <span className="text-gray-300">·</span> <span className="text-[10px] text-gray-400 truncate">{product.location}</span></div>
                    <div className="flex items-end justify-between gap-1">
                        <div>
                            {product.has_discount || product.discount_info ? (
                                <div className="flex items-baseline gap-1.5 flex-wrap"><span className="text-sm font-black tabular-nums text-clay-700">&#8369;{formatPrice(product.price)}</span> <span className="text-[10px] text-gray-400 line-through tabular-nums">&#8369;{formatPrice(product.original_price || product.discount_info?.original_price)}</span></div>
                            ) : (
                                <span className={`text-sm font-black tabular-nums ${product.is_sponsored ? 'text-amber-700' : 'text-clay-600'}`}>&#8369;{formatPrice(product.price)}</span>
                            )}
                        </div>
                        {hasRating(product.rating) && (<div className="flex items-center gap-0.5 text-[10px] font-bold text-gray-600 shrink-0 tabular-nums">{formatRating(product.rating)} <Star size={10} className="fill-amber-400 text-amber-400" /></div>)}
                    </div>
                </div>
            </Link>
        </div>
    );
});
export default ProductCard;