import React, { useMemo, useState, useEffect } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { motion } from '@/lib/motion';
import BuyerNavbar from '@/Layouts/BuyerNavbar';
import Footer from '@/Layouts/Footer';
import { MapPin, Calendar, Star, Package, Trophy, Crown, Flame, Sparkles, ArrowLeft, Heart, Search, X, Clock3, MessageSquare, BadgeCheck } from 'lucide-react';
import UserAvatar from '@/Components/UserAvatar';
import ProductCard from '@/Pages/Consumer/Shop/Partials/ProductCard';
import { hasRating, formatRating } from '@/utils/rating';
import { useToast } from '@/Components/ToastContext';
import { isShopFollowed, toggleFollowedShop } from '@/utils/buyerSignals';
import CompactPagination from '@/Components/CompactPagination';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
import { parsePrice, formatPrice } from '@/utils/money';
import { resolveImageUrl } from '@/lib/media';
export default function SellerProfile({ seller, products, bestSellers = [], stats, isStoreInactive = false }) {
    const { addToast } = useToast();
    const { auth } = usePage().props;
    const [searchTerm, setSearchTerm] = useState('');
    const [sortBy, setSortBy] = useState('featured');
    const [categoryFilter, setCategoryFilter] = useState('all');
    const [isFollowed, setIsFollowed] = useState(() => (auth?.user?.id ? isShopFollowed(seller.id, auth.user.id) : false));
    useEffect(() => {
        setIsFollowed(auth?.user?.id ? isShopFollowed(seller.id, auth.user.id) : false);
    }, [seller, auth?.user?.id]);
    const categoryOptions = useMemo(
        () => ['all', ...Array.from(new Set(products.map((product) => product.category).filter(Boolean)))],
        [products]
    );
    const filteredProducts = useMemo(() => {
        const normalizedSearch = searchTerm.trim().toLowerCase();
        const nextProducts = products.filter((product) => {
            if (categoryFilter !== 'all' && product.category !== categoryFilter) { return false; }
            if (!normalizedSearch) { return true; }
            return `${product.name} ${product.category}`.toLowerCase().includes(normalizedSearch);
        });
        return [...nextProducts].sort((left, right) => {
            switch (sortBy) {
                case 'price_low':
                    return parsePrice(left.price) - parsePrice(right.price);
                case 'price_high':
                    return parsePrice(right.price) - parsePrice(left.price);
                case 'popular':
                    return Number(right.sold || 0) - Number(left.sold || 0);
                case 'rating':
                    return Number(right.rating || 0) - Number(left.rating || 0);
                default:
                    return Number(right.is_new) - Number(left.is_new);
            }
        });
    }, [categoryFilter, products, searchTerm, sortBy]);
    const toggleFollow = () => {
        if (!auth?.user) {
            addToast('Please log in to follow artisan shops.', 'info');
            router.get(route('login'));
            return;
        }
        const nextFollowed = toggleFollowedShop(seller, auth?.user?.id);
        setIsFollowed(nextFollowed);
        addToast(nextFollowed ? 'Shop saved to your followed shops. Open Saved to view it.' : 'Shop removed from your followed shops.', 'success');
    };
    const ITEMS_PER_PAGE = 24;
    const [page, setPage] = useState(1);
    const totalPages = Math.max(1, Math.ceil(filteredProducts.length / ITEMS_PER_PAGE));
    const paginatedProducts = useMemo(() => {
        const start = (page - 1) * ITEMS_PER_PAGE;
        return filteredProducts.slice(start, start + ITEMS_PER_PAGE);
    }, [filteredProducts, page]);
    useEffect(() => setPage(1), [searchTerm, categoryFilter, sortBy]);
    const handleChatSeller = () => {
        if (!auth?.user) {
            router.visit(route('login', { redirect: window.location.pathname }));
            return;
        }
        router.visit(route('buyer.chat', { user_id: seller.id }));
    };
    return (
        <div className="min-h-screen bg-[#FDFBF9] font-sans text-gray-800 animate-in fade-in duration-500">
            <Head title={`${seller.name} - LikhangKamay Store`} />
            <BuyerNavbar hideMobileDock={true} />
            <main id="main-content" tabIndex={-1} className="max-w-7xl mx-auto px-4 lg:px-8 py-6 pb-24 md:pb-10 focus:outline-none">
                <Link href={route('shop.index')} className="inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-clay-700 mb-4 transition-colors"><ArrowLeft size={15} /> Back to Marketplace</Link>
                <section className="bg-white rounded-2xl border border-stone-200/80 overflow-hidden shadow-sm mb-8">
                    <div className="h-40 sm:h-52 relative overflow-hidden bg-stone-900">
                        <img
                            src={resolveImageUrl(seller.banner_image_url || seller.banner_image) || '/images/help-center-banner.jpg'}
                            alt={`${seller.name} Banner`}
                            className="w-full h-full object-cover object-center"
                            onError={(e) => {
                                if (!e.currentTarget.src.endsWith('/images/help-center-banner.jpg')) {
                                    e.currentTarget.src = '/images/help-center-banner.jpg';
                                } else {
                                    e.currentTarget.style.display = 'none';
                                }
                            }}
                        />
                        <div className="absolute inset-0 bg-gradient-to-t from-stone-950/55 via-stone-950/15 to-transparent" />
                    </div>

                    <div className="px-5 sm:px-8 pb-6">
                        <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 -mt-10 sm:-mt-12 relative z-10">
                            <div className="flex items-end gap-4 min-w-0">
                                <div className="shrink-0">
                                    <UserAvatar user={seller} className="w-20 h-20 sm:w-24 sm:h-24 aspect-square rounded-full border-4 border-white bg-white shadow-md overflow-hidden text-2xl sm:text-3xl" />
                                </div>
                                <div className="pb-1 min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h1 className="font-serif text-xl sm:text-2xl font-bold tracking-tight text-stone-900 truncate">
                                            {seller.name}
                                        </h1>
                                        {seller.premium_tier === 'premium' && (
                                            <span title="Premium Artisan" className="inline-flex items-center justify-center bg-amber-100 text-amber-600 rounded-full p-1"><Crown size={14} strokeWidth={2.5} /></span>
                                        )}
                                        {seller.premium_tier === 'super_premium' && (
                                            <span title="Elite Artisan" className="inline-flex items-center justify-center bg-violet-100 text-violet-600 rounded-full p-1"><Sparkles size={14} strokeWidth={2.5} /></span>
                                        )}
                                        <span className="inline-flex items-center gap-1 text-[11px] font-bold bg-clay-50 text-clay-700 border border-clay-200/80 px-2 py-0.5 rounded-full">
                                            <BadgeCheck size={12} className="text-clay-600" />
                                            Verified Artisan
                                        </span>
                                    </div>
                                    <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-stone-500 font-medium">
                                        <span className="inline-flex items-center gap-1"><MapPin size={13} className="text-stone-400" /> {seller.location}</span>
                                        <span className="inline-flex items-center gap-1"><Calendar size={13} className="text-stone-400" /> Joined {seller.joined_at}</span>
                                    </div>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 shrink-0 pb-1">
                                <motion.button
                                    type="button"
                                    onClick={toggleFollow}
                                    className={`inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold transition-colors ${
                                        isFollowed
                                            ? 'border-rose-200 bg-rose-50 text-rose-600'
                                            : 'border-stone-200 bg-white text-stone-700 hover:border-clay-300 hover:text-clay-700'
                                    }`}
                                >
                                    <Heart size={14} className={isFollowed ? 'fill-current' : ''} />
                                    <span>{isFollowed ? 'Following' : 'Follow Shop'}</span>
                                </motion.button>
                                <button
                                    type="button"
                                    onClick={handleChatSeller}
                                    className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-clay-600 hover:bg-clay-700 text-white px-4 text-xs font-bold transition-colors shadow-sm"
                                >
                                    <MessageSquare size={14} />
                                    <span>Chat</span>
                                </button>
                            </div>
                        </div>

                        <div className="mt-4 pt-4 border-t border-stone-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                            <p className="text-sm text-stone-600 leading-relaxed max-w-2xl">
                                {seller.bio || 'Handcrafted pottery and ceramics made in Cavite.'}
                            </p>
                            <div className="inline-flex items-center divide-x divide-stone-200 bg-stone-50 border border-stone-200/80 rounded-xl shrink-0 self-start lg:self-auto">
                                <div className="px-4 py-2 text-center">
                                    <p className="text-base font-bold text-stone-900 leading-none tabular-nums">{stats.products}</p>
                                    <p className="text-[10px] text-stone-500 font-semibold uppercase tracking-wider mt-1">Products</p>
                                </div>
                                <div className="px-4 py-2 text-center">
                                    <p className="text-base font-bold text-stone-900 leading-none tabular-nums">{stats.sales}</p>
                                    <p className="text-[10px] text-stone-500 font-semibold uppercase tracking-wider mt-1">Sales</p>
                                </div>
                                <div className="px-4 py-2 text-center">
                                    <p className="text-base font-bold text-stone-900 leading-none inline-flex items-center gap-1 tabular-nums">
                                        {stats.rating} <Star size={12} className="fill-amber-400 text-amber-400" />
                                    </p>
                                    <p className="text-[10px] text-stone-500 font-semibold uppercase tracking-wider mt-1">Rating</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
                {isStoreInactive && (
                    <div className="my-10 rounded-[2rem] border border-amber-200 bg-stone-50 p-10 sm:p-14 text-center max-w-2xl mx-auto shadow-2xs">
                        <div className="w-14 h-14 rounded-2xl bg-amber-100/80 text-amber-800 flex items-center justify-center mx-auto mb-4 border border-amber-200 shadow-2xs"><Clock3 className="w-7 h-7" /></div>
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-amber-100 text-amber-900 border border-amber-300 mb-3">Temporarily Paused</span>
                        <h3 className="text-xl sm:text-2xl font-serif font-black text-stone-900 tracking-tight">Workshop Taking a Break</h3>
                        <p className="mt-2 text-sm sm:text-base text-stone-600 leading-relaxed max-w-lg mx-auto">This artisan workshop is temporarily resting while updating studio operations. Craft listings and ordering will resume once the workshop reopens.</p>
                    </div>
                )}
                {!isStoreInactive && (
                    <>
                {bestSellers.length > 0 && (
                    <section className="mb-8">
                        <div className="flex items-center justify-between gap-2 mb-3.5 px-0.5">
                            <h2 className="text-lg font-serif font-bold text-stone-900 flex items-center gap-2 tracking-tight">
                                <Trophy size={17} className="text-clay-600 shrink-0" />
                                <span>Store Best Sellers</span>
                            </h2>
                            <span className="text-xs text-stone-400 font-medium">Top {bestSellers.length} pieces</span>
                        </div>
                        <div className="flex overflow-x-auto flex-nowrap lg:grid lg:grid-cols-5 gap-3.5 pb-2 scrollbar-none snap-x snap-mandatory -mx-4 px-4 lg:mx-0 lg:px-0">
                            {bestSellers.map((product, idx) => {
                                const isTop = idx === 0;
                                return (
                                    <Link
                                        href={route('product.show', product.slug)}
                                        key={product.id}
                                        className="group bg-white rounded-xl border border-stone-200/80 hover:border-clay-300 hover:shadow-md overflow-hidden transition-all duration-200 flex flex-col w-[172px] sm:w-[200px] lg:w-auto shrink-0 snap-start"
                                    >
                                        <div className="aspect-square relative overflow-hidden bg-stone-100 select-none">
                                            <img
                                                loading="lazy"
                                                src={resolveImageUrl(product.image || product.img)}
                                                alt={product.name}
                                                className="w-full h-full object-cover transition-transform duration-300 group-hover:scale-[1.03]"
                                                onError={(e) => { e.target.onerror = null; e.target.src = '/images/placeholder.svg'; }}
                                            />
                                            <div className={`absolute top-2 left-2 h-6 min-w-[24px] px-1.5 rounded-md flex items-center justify-center gap-0.5 text-[10px] font-bold shadow-sm ${
                                                isTop ? 'bg-clay-600 text-white' : 'bg-stone-900/80 text-white'
                                            }`}>
                                                {isTop ? <><Crown size={11} strokeWidth={2.5} /><span>#1</span></> : <span>#{idx + 1}</span>}
                                            </div>
                                            {hasRating(product.rating) && (
                                                <div className="absolute top-2 right-2 bg-white/95 shadow-sm text-[10px] font-bold px-1.5 py-0.5 rounded-md flex items-center gap-0.5 text-stone-700">
                                                    {formatRating(product.rating)} <Star size={9} className="fill-amber-400 text-amber-400" />
                                                </div>
                                            )}
                                        </div>
                                        <div className="p-3 flex flex-col flex-1">
                                            <h3 className="text-xs font-bold text-stone-800 group-hover:text-clay-700 line-clamp-2 leading-snug mb-2 transition-colors">
                                                {product.name}
                                            </h3>
                                            <div className="flex items-center justify-between gap-2 mt-auto pt-2 border-t border-stone-100">
                                                <span className="font-bold text-sm text-stone-900 tabular-nums">₱{formatPrice(product.price)}</span>
                                                <span className="text-[11px] text-stone-500 font-medium inline-flex items-center gap-0.5 shrink-0">
                                                    <Flame size={11} className="text-clay-500" /> {product.sold} sold
                                                </span>
                                            </div>
                                        </div>
                                    </Link>
                                );
                            })}
                        </div>
                    </section>
                )}

                <section>
                    <div className="mb-4 flex flex-col gap-3 rounded-2xl border border-stone-200/80 bg-white p-3.5 sm:p-4 shadow-sm md:flex-row md:items-center md:justify-between">
                        <div className="flex items-center gap-2 px-1">
                            <Package size={16} className="text-clay-600 shrink-0" />
                            <h2 className="text-base font-serif font-bold text-stone-900 tracking-tight">Products Collection</h2>
                            <span className="text-xs bg-stone-100 text-stone-600 px-2 py-0.5 rounded-full font-bold tabular-nums">
                                {filteredProducts.length}
                            </span>
                            {(searchTerm || categoryFilter !== 'all') && (
                                <button
                                    type="button"
                                    onClick={() => { setSearchTerm(''); setCategoryFilter('all'); }}
                                    className="text-xs font-bold text-clay-700 hover:underline"
                                >
                                    Reset
                                </button>
                            )}
                        </div>

                        <div className="flex flex-col md:flex-row md:items-center gap-2.5 w-full md:w-auto">
                            <div className="flex md:hidden items-center gap-1.5 overflow-x-auto whitespace-nowrap scrollbar-none pb-0.5 select-none">
                                {categoryOptions.map((option) => (
                                    <button
                                        key={option}
                                        type="button"
                                        onClick={() => setCategoryFilter(option)}
                                        className={`inline-flex items-center justify-center rounded-lg px-3 py-1.5 text-xs font-bold transition-colors min-h-[36px] shrink-0 border ${
                                            categoryFilter === option
                                                ? 'bg-clay-600 border-clay-600 text-white'
                                                : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-50'
                                        }`}
                                    >
                                        {option === 'all' ? 'All' : option}
                                    </button>
                                ))}
                            </div>
                            <div className="flex flex-wrap items-center gap-2 w-full md:w-auto">
                                <div className="relative flex-1 min-w-[180px] md:w-60">
                                    <Search size={14} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-stone-400" />
                                    <input
                                        type="search"
                                        inputMode="search"
                                        value={searchTerm}
                                        onChange={(event) => setSearchTerm(event.target.value)}
                                        placeholder="Search shop products..."
                                        aria-label="Search shop products"
                                        className="w-full h-10 rounded-xl border-stone-200 bg-stone-50/80 pl-9 pr-8 text-base sm:text-xs font-medium text-stone-800 placeholder-stone-400 transition-colors focus:bg-white focus:border-clay-500 focus:ring-clay-500/20 focus:ring-2"
                                    />
                                    {searchTerm && (
                                        <button
                                            type="button"
                                            onClick={() => setSearchTerm('')}
                                            className="absolute right-2 top-1/2 -translate-y-1/2 text-stone-400 hover:text-stone-600 p-1 rounded-full"
                                            aria-label="Clear search"
                                        >
                                            <X size={14} />
                                        </button>
                                    )}
                                </div>
                                <select
                                    value={categoryFilter}
                                    onChange={(event) => setCategoryFilter(event.target.value)}
                                    aria-label="Filter by category"
                                    className="hidden md:block h-10 rounded-xl border-stone-200 bg-stone-50/80 pl-3 pr-8 text-xs font-semibold text-stone-700 focus:bg-white focus:border-clay-500 focus:ring-clay-500/20 focus:ring-2 cursor-pointer"
                                >
                                    {categoryOptions.map((option) => (
                                        <option key={option} value={option}>{option === 'all' ? 'All Categories' : option}</option>
                                    ))}
                                </select>
                                <select
                                    value={sortBy}
                                    onChange={(event) => setSortBy(event.target.value)}
                                    aria-label="Sort products"
                                    className="h-10 rounded-xl border-stone-200 bg-stone-50/80 pl-3 pr-8 text-xs font-semibold text-stone-700 focus:bg-white focus:border-clay-500 focus:ring-clay-500/20 focus:ring-2 cursor-pointer"
                                >
                                    <option value="featured">Featured</option>
                                    <option value="popular">Most Sold</option>
                                    <option value="rating">Top Rated</option>
                                    <option value="price_low">Price: Low to High</option>
                                    <option value="price_high">Price: High to Low</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    {paginatedProducts.length > 0 ? (
                        <div className="flex flex-col gap-8">
                            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3.5">
                                {paginatedProducts.map((product) => (
                                    <ProductCard key={product.id} product={product} />
                                ))}
                            </div>
                            {totalPages > 1 && (
                                <div className="mt-4 border-t border-stone-200 pt-6 flex justify-center">
                                    <CompactPagination currentPage={page} totalPages={totalPages} totalItems={filteredProducts.length} itemsPerPage={ITEMS_PER_PAGE} onPageChange={setPage} />
                                </div>
                            )}
                        </div>
                    ) : (
                        <WorkspaceEmptyState icon={Package} title="No matching products found" description={products.length > 0 ? "We couldn't find any products matching your search or filters. Try adjusting them." : "This artisan hasn't added any products to their shop yet."} className="py-14" />
                    )}
                </section>
                    </>
                )}
            </main>
            <Footer />
            <div className="md:hidden fixed bottom-0 inset-x-0 bg-white/95 backdrop-blur-md border-t border-stone-200/85 px-4 py-3.5 flex items-center justify-between gap-3 z-40 shadow-[0_-10px_30px_rgba(0,0,0,0.05)] select-none">
                <div className="flex items-center gap-2.5 min-w-0"><UserAvatar user={seller} className="w-9 h-9 rounded-full border border-stone-100 shrink-0" /> <div className="min-w-0"><h4 className="truncate text-xs font-bold text-stone-900 tracking-tight">{seller.name}</h4> <p className="text-[9px] text-stone-400 font-semibold uppercase tracking-wider">{seller.location}</p></div></div>
                <div className="flex items-center gap-1.5 shrink-0">
                    <motion.button type="button" onClick={toggleFollow} className={`inline-flex items-center justify-center rounded-xl px-3 py-2 text-[10px] font-bold border transition-all min-h-[36px] ${ isFollowed ? 'border-rose-100 bg-rose-50 text-rose-600' : 'border-stone-200 bg-white text-stone-600' }`}>
                        <Heart size={11} className={`mr-1 ${isFollowed ? 'fill-rose-500 text-rose-500' : ''}`} />
                        {isFollowed ? 'Following' : 'Follow'}
                    </motion.button>
                    <button type="button" onClick={handleChatSeller} className="inline-flex items-center justify-center rounded-xl bg-stone-950 text-white px-3 py-2 text-[10px] font-bold transition-all active:scale-95 min-h-[36px]">Chat</button>
                </div>
            </div>
        </div>
    );
}