/* global route */
import React, { useState, useEffect } from 'react';
import { Link, router } from '@inertiajs/react';
import { MessageCircle, Store, MapPin, Crown, Sparkles, Heart } from 'lucide-react';
import UserAvatar from '@/Components/UserAvatar';
import { isShopFollowed, toggleFollowedShop } from '@/utils/buyerSignals';
import { useToast } from '@/Components/ToastContext';

export default function SellerAboutPanel({ product, handleChatSeller, chatRequirementMessage, auth }) {
    const { addToast } = useToast();
    const [isExpanded, setIsExpanded] = useState(false);
    const sellerId = product.seller?.id || product.user_id;
    const [isFollowed, setIsFollowed] = useState(() => (auth?.user?.id && sellerId ? isShopFollowed(sellerId, auth.user.id) : false));

    useEffect(() => {
        setIsFollowed(auth?.user?.id && sellerId ? isShopFollowed(sellerId, auth.user.id) : false);
    }, [sellerId, auth?.user?.id]);

    const toggleFollow = () => {
        if (!auth?.user) {
            addToast('Please log in to follow artisan studios.', 'info');
            router.get(route('login'));
            return;
        }
        const sellerObj = product.seller || { id: sellerId, name: product.seller_name };
        const nextFollowed = toggleFollowedShop(sellerObj, auth?.user?.id);
        setIsFollowed(nextFollowed);
        addToast(nextFollowed ? 'Studio followed! You will receive restock and new release alerts.' : 'Studio removed from followed shops.', 'success');
    };

    const descriptionText = product.description || 'A beautifully handcrafted piece made with care and traditional techniques by a skilled Filipino artisan.';
    const isLongDesc = descriptionText.length > 260;

    return (
        <div className="mt-3 rounded-2xl border border-stone-200 bg-white shadow-sm overflow-hidden">
            <div className="flex flex-col gap-3 border-b border-stone-100 p-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5 sm:py-3.5">
                <div className="flex items-center gap-3 min-w-0">
                    <UserAvatar user={product.seller} className="w-10 h-10 text-base shrink-0" />
                    <div className="min-w-0">
                        <h3 className="font-semibold text-gray-900 text-sm truncate flex items-center gap-1.5">
                            {product.seller?.shop_name || product.seller?.name || 'Artisan'}
                            {product.seller?.premium_tier === 'premium' && (<span className="inline-flex items-center gap-1 text-[9px] font-black uppercase px-1.5 py-0.5 rounded bg-amber-100/80 text-amber-900 border border-amber-200/70"><Crown size={9} className="fill-amber-500 text-amber-500" /> Pro</span>)}
                            {product.seller?.premium_tier === 'super_premium' && (<span className="inline-flex items-center gap-1 text-[9px] font-black uppercase px-1.5 py-0.5 rounded bg-violet-100/80 text-violet-900 border border-violet-200/70"><Sparkles size={9} className="fill-violet-500 text-violet-500" /> Elite</span>)}
                        </h3>
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-gray-500 mt-0.5">
                            <span className="inline-flex items-center gap-1"><MapPin size={11} className="text-gray-400" /> {product.seller?.location || 'Philippines'}</span>
                            {!product?.viewer_can_chat_seller && chatRequirementMessage && (
                                <span className="text-stone-400">· {chatRequirementMessage}</span>
                            )}
                        </div>
                    </div>
                </div>
                <div className="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        onClick={toggleFollow}
                        className={`inline-flex h-10 sm:h-8 flex-1 sm:flex-initial items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-xs font-bold transition-colors ${
                            isFollowed
                                ? 'border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100'
                                : 'border border-stone-200 bg-white text-stone-700 hover:border-clay-300 hover:text-clay-700 hover:bg-stone-50'
                        }`}
                    >
                        <Heart size={13} className={isFollowed ? 'fill-current text-rose-600' : 'text-stone-500'} />
                        {isFollowed ? 'Following' : 'Follow'}
                    </button>
                    <button
                        type="button"
                        onClick={handleChatSeller}
                        aria-label={product?.viewer_can_chat_seller ? 'Open seller chat' : 'View seller chat policy'}
                        className={`inline-flex h-10 sm:h-8 flex-1 sm:flex-initial items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-xs font-bold transition-colors ${
                            product?.viewer_can_chat_seller
                                ? 'border border-gray-200 text-gray-700 hover:bg-gray-50'
                                : 'border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100'
                        }`}
                    >
                        <MessageCircle size={13} />
                        {product?.viewer_can_chat_seller ? 'Chat' : 'Policy'}
                    </button>
                    <Link href={route('shop.seller', product.seller?.slug || '#')} className="inline-flex h-10 sm:h-8 flex-1 sm:flex-initial items-center justify-center gap-1.5 whitespace-nowrap rounded-lg bg-clay-600 px-3.5 text-xs font-bold text-white transition-colors hover:bg-clay-700">
                        <Store size={13} /> Shop
                    </Link>
                </div>
            </div>
            <div className="px-3.5 py-3 sm:px-5 sm:py-3.5">
                <h2 className="text-[10px] font-black uppercase tracking-[0.16em] text-stone-400 mb-1">About This Piece</h2>
                <p className={`text-xs text-gray-600 leading-relaxed whitespace-pre-line ${!isExpanded && isLongDesc ? 'line-clamp-3' : ''}`}>{descriptionText}</p>
                {isLongDesc && (
                    <button type="button" onClick={() => setIsExpanded((v) => !v)} className="mt-1 text-[11px] font-bold text-clay-600 hover:text-clay-700 transition">
                        {isExpanded ? 'Show Less' : 'Read More'}
                    </button>
                )}
            </div>
        </div>
    );
}
