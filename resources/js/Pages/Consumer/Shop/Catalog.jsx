import React, { useState, useEffect, useRef } from 'react';
import { Head, router } from '@inertiajs/react';
import BuyerNavbar from '@/Layouts/BuyerNavbar';
import { ChevronDown, SlidersHorizontal, MapPin, X, ArrowUpDown, Store, Star } from 'lucide-react';
import { normalizeRating } from '@/utils/rating';
import { useSponsoredImpressionTracking } from '@/utils/sponsorshipTracking';
import CatalogFilterSidebar from './Partials/CatalogFilterSidebar';
import CatalogProductGrid from './Partials/CatalogProductGrid';
import CatalogActiveFilterChips from './Partials/CatalogActiveFilterChips';
import { getFollowedShopIds } from '@/utils/buyerSignals';
export default function Catalog(props) {
    const initialProducts = Array.isArray(props.products?.data) ? props.products.data.map((product) => ({ ...product, rating: normalizeRating(product?.rating) })) : [];
    const safeFilters = (props.filters && typeof props.filters === 'object' && !Array.isArray(props.filters)) ? props.filters : {};
    const [products, setProducts] = useState(initialProducts);
    const [nextPageUrl, setNextPageUrl] = useState(props.products?.next_page_url);
    const [isLoadingMore, setIsLoadingMore] = useState(false);
    const observerRef = useRef(null);
    const [minPrice, setMinPrice] = useState(safeFilters.price_min || '');
    const [maxPrice, setMaxPrice] = useState(safeFilters.price_max || '');
    const [activeCategory, setActiveCategory] = useState(safeFilters.category || 'All');
    const [sortBy, setSortBy] = useState(safeFilters.sort || 'popular');
    const [searchTerm, setSearchTerm] = useState(safeFilters.search || '');
    const [followedOnly, setFollowedOnly] = useState(Boolean(safeFilters.followed_only));
    const initialLocations = safeFilters.locations ? String(safeFilters.locations).split(',') : [];
    const [selectedLocations, setSelectedLocations] = useState(initialLocations);
    const initialMaterials = safeFilters.materials ? String(safeFilters.materials).split(',') : [];
    const [selectedMaterials, setSelectedMaterials] = useState(initialMaterials);
    const [minRating, setMinRating] = useState(safeFilters.min_rating || '');
    const [isFilterOpen, setIsFilterOpen] = useState(false);
    const [isLoading, setIsLoading] = useState(false);
    useEffect(() => {
        if (!props.products?.current_page || props.products.current_page === 1) {
            setProducts(initialProducts);
            setNextPageUrl(props.products?.next_page_url || null);
        }
        setSearchTerm(safeFilters.search || '');
        setActiveCategory(safeFilters.category || 'All');
        setMinPrice(safeFilters.price_min || '');
        setMaxPrice(safeFilters.price_max || '');
        setSelectedLocations(safeFilters.locations ? String(safeFilters.locations).split(',') : []);
        setSelectedMaterials(safeFilters.materials ? String(safeFilters.materials).split(',') : []);
        setMinRating(safeFilters.min_rating || '');
        setFollowedOnly(Boolean(safeFilters.followed_only));
        setSortBy(safeFilters.sort || 'popular');
    }, [props.products, props.filters]);
    const sponsoredProducts = Array.isArray(props.sponsoredProducts) ? props.sponsoredProducts.map((product) => ({ ...product, rating: normalizeRating(product?.rating) })) : [];
    const categories = Array.isArray(props.categories) ? props.categories : ['All', 'Tableware', 'Drinkware', 'Vases & Jars', 'Planters & Pots', 'Home Decor', 'Kitchenware', 'Artisan Sets'];
    const availableLocations = Array.isArray(props.availableLocations) ? props.availableLocations : [];
    const availableMaterials = Array.isArray(props.availableMaterials) ? props.availableMaterials : [];
    const categoryCounts = (props.categoryCounts && typeof props.categoryCounts === 'object') ? props.categoryCounts : {};
    const materialCounts = (props.materialCounts && typeof props.materialCounts === 'object') ? props.materialCounts : {};
    const locationCounts = (props.locationCounts && typeof props.locationCounts === 'object') ? props.locationCounts : {};
    const sponsoredResultsPlacement = 'catalog_sponsored_results';
    const sponsoredGridPlacement = 'catalog_sponsored_grid';
    const sponsoredGridProducts = products.filter((product) => product.is_sponsored);
    useSponsoredImpressionTracking(sponsoredProducts, sponsoredResultsPlacement);
    useSponsoredImpressionTracking(sponsoredGridProducts, sponsoredGridPlacement);
    const sortOptions = [
        { value: 'popular', label: 'Most Popular' },
        { value: 'newest', label: 'Newest Arrivals' },
        { value: 'rating', label: 'Highest Rated' },
        { value: 'price_low', label: 'Price: Low to High' },
        { value: 'price_high', label: 'Price: High to Low' },
    ];
    const applyFilters = (overrides = {}) => {
        const isFollowed = overrides.followed_only !== undefined ? overrides.followed_only : (followedOnly ? 1 : undefined);
        const localFollowedIds = getFollowedShopIds(props.auth?.user?.id);
        const params = {
            search: searchTerm,
            category: activeCategory,
            price_min: minPrice,
            price_max: maxPrice,
            sort: sortBy,
            locations: selectedLocations.join(','),
            materials: selectedMaterials.join(','),
            min_rating: minRating,
            followed_only: isFollowed ? 1 : undefined,
            followed_shop_ids: isFollowed && localFollowedIds.length > 0 ? localFollowedIds.join(',') : undefined,
            ...overrides
        };
        Object.keys(params).forEach(key => { if (params[key] === undefined || params[key] === null || params[key] === '' || params[key] === 'All') delete params[key]; });
        setIsLoading(true);
        router.get(route('shop.index'), params, { preserveState: true, preserveScroll: true, showProgress: false, onFinish: () => setIsLoading(false) });
    };
    const handleCategoryClick = (cat) => { 
        setActiveCategory(cat); 
        applyFilters({ category: cat }); 
    };
    const handleLocationChange = (loc) => {
        let newLocs = selectedLocations.includes(loc) ? selectedLocations.filter(l => l !== loc) : [...selectedLocations, loc];
        setSelectedLocations(newLocs);
        applyFilters({ locations: newLocs.join(',') });
    };
    const handleMaterialChange = (material) => {
        let newMaterials = selectedMaterials.includes(material) ? selectedMaterials.filter(m => m !== material) : [...selectedMaterials, material];
        setSelectedMaterials(newMaterials);
        applyFilters({ materials: newMaterials.join(',') });
    };
    const handleRatingChange = (rating) => {
        setMinRating(rating);
        applyFilters({ min_rating: rating });
    };
    const handleSortChange = (sort) => {
        setSortBy(sort);
        setProducts((prev) => {
            if (!Array.isArray(prev) || prev.length <= 1) return prev;
            const copy = [...prev];
            if (sort === 'price_low') { return copy.sort((a, b) => (Number(a.price) || 0) - (Number(b.price) || 0)); }
            if (sort === 'price_high') { return copy.sort((a, b) => (Number(b.price) || 0) - (Number(a.price) || 0)); }
            if (sort === 'rating') { return copy.sort((a, b) => (Number(b.rating) || 0) - (Number(a.rating) || 0)); }
            return prev;
        });
        applyFilters({ sort });
    };
    const clearSearch = () => {
        setSearchTerm('');
        applyFilters({ search: '' });
    };
    const clearAllFilters = () => {
        setActiveCategory('All');
        setSearchTerm('');
        setMinPrice('');
        setMaxPrice('');
        setSelectedLocations([]);
        setSelectedMaterials([]);
        setMinRating('');
        setFollowedOnly(false);
        setSortBy('newest');
        router.visit(route('shop.index'));
    };
    const activeFilterCount = [activeCategory !== 'All', minPrice || maxPrice, selectedLocations.length > 0, selectedMaterials.length > 0, minRating, followedOnly].filter(Boolean).length;
    const quickRecoverySearches = ['Planter', 'Mug', 'Tableware'];
    const loadMore = () => {
        if (!nextPageUrl || isLoadingMore) return;
        setIsLoadingMore(true);
        router.get(
            nextPageUrl,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                only: ['products'],
                showProgress: false,
                onSuccess: (page) => {
                    const incomingProducts = Array.isArray(page.props.products?.data) ? page.props.products.data.map((product) => ({ ...product, rating: normalizeRating(product?.rating) })) : [];
                    setProducts((prev) => {
                        const existingIds = new Set(prev.map((p) => p.id));
                        const uniqueNew = incomingProducts.filter((p) => !existingIds.has(p.id));
                        return [...prev, ...uniqueNew];
                    });
                    setNextPageUrl(page.props.products?.next_page_url || null);
                },
                onError: (err) => {
                    console.error("Error loading more products:", err);
                    setNextPageUrl(null);
                },
                onFinish: () => { setIsLoadingMore(false); },
            }
        );
    };
    useEffect(() => {
        if (!nextPageUrl || isLoadingMore) return;
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries[0].isIntersecting && !isLoadingMore && nextPageUrl) { loadMore(); }
            },
            { rootMargin: '250px' }
        );
        const currentTarget = observerRef.current;
        if (currentTarget) { observer.observe(currentTarget); }
        return () => {
            if (currentTarget) { observer.unobserve(currentTarget); }
            observer.disconnect();
        };
    }, [nextPageUrl, isLoadingMore]);
    return (
        <div className="min-h-screen bg-[#FDFBF9] font-sans text-gray-800 flex flex-col">
            <Head title="Shop Collection" />
            <BuyerNavbar />
            <main id="main-content" tabIndex={-1} className="w-full max-w-7xl mx-auto px-4 lg:px-8 py-6 min-w-0 flex-1 focus:outline-none">
                <div className="w-full flex flex-col lg:flex-row gap-8 items-start">
                    <CatalogFilterSidebar
                        isFilterOpen={isFilterOpen}
                        setIsFilterOpen={setIsFilterOpen}
                        categories={categories}
                        availableLocations={availableLocations}
                        availableMaterials={availableMaterials}
                        categoryCounts={categoryCounts}
                        materialCounts={materialCounts}
                        locationCounts={locationCounts}
                        activeCategory={activeCategory}
                        minPrice={minPrice}
                        setMinPrice={setMinPrice}
                        maxPrice={maxPrice}
                        setMaxPrice={setMaxPrice}
                        minRating={minRating}
                        selectedLocations={selectedLocations}
                        selectedMaterials={selectedMaterials}
                        activeFilterCount={activeFilterCount}
                        onCategoryClick={handleCategoryClick}
                        onApplyPrice={() => applyFilters({ price_min: minPrice, price_max: maxPrice })}
                        onRatingChange={handleRatingChange}
                        onMaterialChange={handleMaterialChange}
                        onLocationChange={handleLocationChange}
                        onClearAll={clearAllFilters}
                    />
                    <div className="w-full lg:flex-1 min-w-0">
                        <div className="w-full flex flex-col sm:flex-row justify-between items-start sm:items-center mb-5 gap-3">
                            <div>
                                {safeFilters.search ? (
                                    <div><p className="text-[10px] font-medium text-gray-400 uppercase tracking-wider mb-0.5">Search Results</p> <h1 className="text-lg font-semibold text-gray-900 flex items-center gap-2">&ldquo;{safeFilters.search}&rdquo; <button onClick={clearSearch} className="text-gray-300 hover:text-red-500 transition-all active:scale-95" title="Clear"><X size={16} /></button></h1></div>
                                ) : (
                                    <h1 className="text-lg font-semibold text-gray-900">{activeCategory === 'All' ? 'All Products' : activeCategory} <span className="ml-2 text-sm font-normal text-gray-400">({products.length})</span></h1>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2.5 ml-auto sm:ml-0">
                                <button
                                    type="button"
                                    onClick={() => {
                                        const nextVal = !followedOnly;
                                        setFollowedOnly(nextVal);
                                        applyFilters({ followed_only: nextVal ? 1 : undefined });
                                    }}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition ${ followedOnly ? 'bg-clay-700 text-white border-clay-700 shadow-2xs' : 'bg-white text-stone-700 border-stone-200 hover:border-stone-300 hover:bg-stone-50' }`}
                                >
                                    <Store size={13} className={followedOnly ? 'text-white' : 'text-clay-700'} />
                                    Studios You Follow
                                </button>
                                <div className="flex items-center gap-2">
                                    <ArrowUpDown size={14} className="text-gray-400" />
                                    <span className="text-xs text-gray-400">Sort:</span>
                                    <div className="relative">
                                        <select value={sortBy} onChange={(e) => handleSortChange(e.target.value)} className="appearance-none bg-white border border-gray-200 text-gray-700 py-1.5 pl-3 pr-8 rounded-lg text-sm font-medium focus:outline-none focus:ring-1 focus:ring-clay-200 cursor-pointer hover:border-clay-300 transition active:scale-95">
                                            {sortOptions.map(option => (
                                                <option key={option.value} value={option.value}>{option.label}</option>
                                            ))}
                                        </select>
                                        <ChevronDown className="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" size={14} />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <CatalogActiveFilterChips
                            activeFilterCount={activeFilterCount}
                            searchTerm={searchTerm}
                            followedOnly={followedOnly}
                            setFollowedOnly={setFollowedOnly}
                            activeCategory={activeCategory}
                            minPrice={minPrice}
                            maxPrice={maxPrice}
                            setMinPrice={setMinPrice}
                            setMaxPrice={setMaxPrice}
                            minRating={minRating}
                            selectedMaterials={selectedMaterials}
                            selectedLocations={selectedLocations}
                            applyFilters={applyFilters}
                            clearSearch={clearSearch}
                            handleCategoryClick={handleCategoryClick}
                            handleRatingChange={handleRatingChange}
                            handleMaterialChange={handleMaterialChange}
                            handleLocationChange={handleLocationChange}
                            clearAllFilters={clearAllFilters}
                        />
                        <div className="flex lg:hidden sticky top-16 z-30 bg-[#FDFBF9] py-3 -mx-4 px-4 border-b border-stone-100/80 items-center gap-3 mb-4">
                            <button onClick={() => setIsFilterOpen(true)} className="flex-shrink-0 flex items-center justify-center bg-white border border-stone-200 text-stone-700 h-9 w-9 rounded-full hover:border-clay-300 transition active:scale-95 shadow-sm relative" aria-label="Open Filters">
                                <SlidersHorizontal size={14} strokeWidth={2.2} />
                                {activeFilterCount > 0 && (<span className="absolute -top-1.5 -right-1.5 bg-clay-600 text-white text-[9px] font-black w-4.5 h-4.5 min-w-[18px] rounded-full flex items-center justify-center border border-white shadow-sm">{activeFilterCount}</span>)}
                            </button>
                            <div className="flex-1 overflow-x-auto scrollbar-hide flex gap-2">
                                {categories.map((cat) => {
                                    const isActive = activeCategory === cat;
                                    return (
                                        <button key={cat} onClick={() => handleCategoryClick(cat)} className={`flex-shrink-0 px-4 py-1.5 rounded-full text-xs font-black transition-all active:scale-95 border ${ isActive ? 'bg-stone-900 border-stone-900 text-white shadow-sm' : 'bg-white border-stone-200 text-stone-600 hover:text-stone-950' }`}>
                                            {cat}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                        {activeFilterCount > 0 && (
                            <div className="flex lg:hidden flex-wrap gap-2 mb-4">
                                {selectedMaterials.map(material => (
                                    <span key={material} className="inline-flex items-center gap-1 bg-clay-50 text-clay-700 text-xs font-medium px-2.5 py-1 rounded-full">
                                        {material}
                                        <button onClick={() => handleMaterialChange(material)} className="hover:text-red-500 active:scale-95 transition-all">
                                            <X size={12} />
                                        </button>
                                    </span>
                                ))}
                                {selectedLocations.map(loc => (
                                    <span key={loc} className="inline-flex items-center gap-1 bg-stone-100 text-stone-800 text-xs font-medium px-2.5 py-1 rounded-full">
                                        <MapPin size={10} /> {loc}
                                        <button onClick={() => handleLocationChange(loc)} className="hover:text-red-500 active:scale-95 transition-all">
                                            <X size={12} />
                                        </button>
                                    </span>
                                ))}
                                {minRating && (
                                    <span className="inline-flex items-center gap-1 bg-amber-50 text-amber-700 text-xs font-medium px-2.5 py-1 rounded-full">
                                        <span className="flex items-center gap-0.5">{minRating} <Star size={11} className="fill-amber-500 text-amber-500" /></span> &amp; Up
                                        <button onClick={() => handleRatingChange('')} className="hover:text-red-500 active:scale-95 transition-all">
                                            <X size={12} />
                                        </button>
                                    </span>
                                )}
                            </div>
                        )}
                        <CatalogProductGrid isLoading={isLoading} products={products} sponsoredGridPlacement={sponsoredGridPlacement} nextPageUrl={nextPageUrl} isLoadingMore={isLoadingMore} observerRef={observerRef} searchFilter={safeFilters.search || ''} onClearAllFilters={clearAllFilters} onQuickSearch={(term) => { setSearchTerm(term); applyFilters({ search: term }); }} quickRecoverySearches={quickRecoverySearches} />
                    </div>
                </div>
            </main>
        </div>
    );
}