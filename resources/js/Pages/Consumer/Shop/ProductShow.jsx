import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, useForm, router } from '@inertiajs/react';
import ShopLayout from '@/Layouts/ShopLayout';
import Modal from '@/Components/Modal';
import StickyActionBar from '@/Components/StickyActionBar';
import Breadcrumbs from '@/Components/Breadcrumbs';
import { ChevronRight, ChevronLeft, ShoppingCart, Loader2, MessageCircle } from 'lucide-react';
import { normalizeRating } from '@/utils/rating';
import { getRecentlyViewedProducts, isProductWishlisted, rememberViewedProduct, toggleWishlistedProduct } from '@/utils/buyerSignals';
import { useToast } from '@/Components/ToastContext';
import { resolveImageUrl } from '@/lib/media';
import ProductImageGallery from '@/Components/Consumer/Shop/ProductShow/ProductImageGallery';
import ProductDetailsCard from '@/Components/Consumer/Shop/ProductShow/ProductDetailsCard';
import ProductActionsPanel from '@/Components/Consumer/Shop/ProductShow/ProductActionsPanel';
import ProductReviewsSection from '@/Components/Consumer/Shop/ProductShow/ProductReviewsSection';
import RecentlyViewedGrid from '@/Components/Consumer/Shop/ProductShow/RecentlyViewedGrid';
import RelatedProductsGrid from '@/Components/Consumer/Shop/ProductShow/RelatedProductsGrid';
import SellerAboutPanel from '@/Components/Consumer/Shop/ProductShow/SellerAboutPanel';
import HeightComparisonModal from '@/Components/Consumer/Shop/ProductShow/HeightComparisonModal';
export default function ProductShow({ product, reviewsMeta = null, currentUserReview: initialUserReview = null, relatedProducts = [], isWorkshopInactive = false, auth }) {
    const { addToast } = useToast();
    const [isHeightComparisonOpen, setIsHeightComparisonOpen] = useState(false);
    const productRating = normalizeRating(product?.rating);
    const currentUserReview = initialUserReview ?? (auth?.user?.id ? product?.reviews?.find((review) => Number(review.user_id) === Number(auth.user.id)) || null : null);
    const canWriteReview = Boolean(currentUserReview || product.viewer_can_review);
    const currentReviewPhotos = (currentUserReview?.photos || []).map((photo) => resolveImageUrl(photo));
    const defaultQty = product?.is_b2b_supply && product?.moq ? Math.max(1, Number(product.moq)) : 1;
    const [quantity, setQuantity] = useState(defaultQty);
    const [viewMode, setViewMode] = useState('image');
    const [activeImageIndex, setActiveImageIndex] = useState(0);
    const [isAddingToCart, setIsAddingToCart] = useState(false);
    const [addedToCart, setAddedToCart] = useState(false);
    const [isWishlisted, setIsWishlisted] = useState(false);
    const [recentlyViewed, setRecentlyViewed] = useState([]);
    const [deletingReview, setDeletingReview] = useState(false);
    const [reviewPhotoPreviewUrls, setReviewPhotoPreviewUrls] = useState([]);
    const [isReporting, setIsReporting] = useState(false);
    const { data: reportData, setData: setReportData, post: postReport, processing: reportProcessing, reset: resetReport } = useForm({ reportable_type: 'App\\Models\\Product', reportable_id: product.id, reason: '' });
    const submitReport = (e) => {
        e.preventDefault();
        postReport(route('report.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setIsReporting(false);
                resetReport();
            }
        });
    };
    const isPendingArtisan = auth?.user?.role === 'artisan' && auth?.user?.artisan_status === 'pending';
    const chatRequirementMessage = !auth?.user ? 'Log in as a buyer first.' : auth?.user?.role && auth?.user?.role !== 'buyer' ? 'Buyer accounts only.' : product?.viewer_can_chat_seller ? '' : 'Chat opens after your first order.';
    const gallery = [
        resolveImageUrl(product.image || product.img),
        ...(product.gallery_urls || []).map((url) => resolveImageUrl(url))
    ].filter(Boolean);
    const { data: reviewData, setData: setReviewData, post: postReview, processing: reviewProcessing, errors: reviewErrors, reset: resetReview, transform: transformReview } = useForm({ product_id: product.id, rating: currentUserReview?.rating || 5, comment: currentUserReview?.comment || '', photos: [] });
    useEffect(() => {
        if (!reviewData.photos?.length) {
            setReviewPhotoPreviewUrls([]);
            return;
        }
        const nextUrls = reviewData.photos.map((file) => URL.createObjectURL(file));
        setReviewPhotoPreviewUrls(nextUrls);
        return () => { nextUrls.forEach((url) => URL.revokeObjectURL(url)); };
    }, [reviewData.photos]);
    useEffect(() => {
        setIsWishlisted(auth?.user ? isProductWishlisted(product.id, auth.user.id) : false);
        rememberViewedProduct(product);
        setRecentlyViewed(
            getRecentlyViewedProducts().filter((entry) => Number(entry.id) !== Number(product.id)).slice(0, 4)
        );
    }, [product, auth?.user]);
    const wishlistLabel = useMemo(() => (isWishlisted ? 'Saved' : 'Save'), [isWishlisted]);
    const submitReview = (e) => {
        e.preventDefault();
        let totalPayloadBytes = 0;
        if (Array.isArray(reviewData.photos)) {
            reviewData.photos.forEach((f) => {
                if (f instanceof File) { totalPayloadBytes += f.size || 0; }
            });
        }
        const MAX_MULTIPART_BYTES = 4 * 1024 * 1024; // 4MB ceiling for serverless multipart payload
        if (totalPayloadBytes > MAX_MULTIPART_BYTES) {
            if (typeof addToast === 'function') { addToast('Total review photos payload exceeds 4MB serverless limit. Please compress or remove some photos.', 'error'); }
            return;
        }
        const options = {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (currentUserReview) {
                    resetReview('photos');
                    return;
                }
                resetReview('comment', 'photos');
            },
        };
        if (currentUserReview) {
            transformReview((payload) => ({ ...payload, _method: 'patch' }));
            postReview(route('reviews.update', currentUserReview.id), options);
            return;
        }
        transformReview((payload) => payload);
        postReview(route('reviews.store'), options);
    };
    const handleDeleteReview = () => {
        if (!currentUserReview) return;
        router.delete(route('reviews.destroy', currentUserReview.id), { preserveScroll: true, onStart: () => setDeletingReview(true), onFinish: () => setDeletingReview(false) });
    };
    const addToCart = async () => {
        if (!auth?.user) {
            router.visit(route('login'));
            return;
        }
        if (isWorkshopInactive) {
            addToast('This workshop is currently taking a break.', 'info');
            return;
        }
        if (isAddingToCart) return;
        const qtyToAdd = Number(quantity) || 1;
        setIsAddingToCart(true);
        setAddedToCart(true);
        window.dispatchEvent(new CustomEvent('cart-add-animate', { detail: { quantity: qtyToAdd } }));
        try {
            const response = await window.axios.post(route('cart.store'), { product_id: product.id, quantity: qtyToAdd });
            if (typeof response.data?.cart_count === 'number') {
                window.dispatchEvent(new CustomEvent('cart-count-sync', { detail: { count: response.data.cart_count } }));
            }
            addToast(response.data?.message || 'Added to cart.', 'success');
            setTimeout(() => setAddedToCart(false), 1800);
        } catch (error) {
            setAddedToCart(false);
            window.dispatchEvent(new CustomEvent('cart-add-animate', { detail: { quantity: -qtyToAdd } }));
            const errorMsg = error.response?.data?.message || 'Failed to add to cart.';
            addToast(errorMsg, 'error');
        } finally { setIsAddingToCart(false); }
    };
    const handleBuyNow = () => {
        if (!auth?.user) {
            router.visit(route('login'));
            return;
        }
        if (isWorkshopInactive) {
            addToast('This workshop is currently taking a break.', 'info');
            return;
        }
        router.visit(route('checkout.create'), {
            data: { product_id: product.id, quantity: quantity }
        });
    };
    const handleChatSeller = () => {
        const sellerId = product?.seller?.id;
        if (!sellerId) {
            addToast('Seller chat is unavailable right now.', 'error');
            return;
        }
        if (!auth?.user) {
            router.visit(route('login'));
            return;
        }
        if (product?.viewer_can_chat_seller) {
            router.visit(route('buyer.chat', { user_id: sellerId }));
            return;
        }
        if (isPendingArtisan) {
            addToast('Chat is disabled while your shop is pending approval.', 'info');
            return;
        }
        if (auth?.user?.role && auth?.user?.role !== 'buyer') {
            addToast('This chat is only available from a buyer account.', 'info');
            return;
        }
        addToast('You can chat this seller after your first order with them.', 'info');
    };
    const handleWishlistToggle = () => {
        if (!auth?.user) {
            addToast('Please log in to save items to your wishlist.', 'info');
            router.get(route('login'));
            return;
        }
        const nextWishlisted = toggleWishlistedProduct(product, auth?.user?.id);
        setIsWishlisted(nextWishlisted);
        if (nextWishlisted) {
            addToast('Saved to your wishlist.', 'success');
        } else {
            addToast(
                'Removed from your wishlist.',
                'info',
                4000,
                () => {
                    const restored = toggleWishlistedProduct(product, auth?.user?.id);
                    setIsWishlisted(restored);
                },
                'Undo'
            );
        }
    };
    const isAdmin = auth?.user?.role === 'super_admin' || auth?.user?.role === 'admin';
    return (
        <ShopLayout>
            <Head title={product.name} />
            <div className="max-w-6xl mx-auto px-3 py-3 pb-28 sm:px-4 sm:py-4 sm:pb-4">
                {isAdmin && (
                    <div className="mb-4 bg-stone-900 border border-stone-850 rounded-xl p-3 sm:p-4 flex flex-col sm:flex-row items-center justify-between gap-3 shadow-md">
                        <div className="flex items-center gap-2.5">
                            <span className="flex h-2 w-2 rounded-full bg-amber-500 animate-pulse shrink-0" />
                            <div><p className="text-xs font-black text-white uppercase tracking-wider">Admin Live View</p> <p className="text-[10px] text-stone-400 font-medium mt-0.5">You are previewing this product as an administrator. Compliance status: {product.status || 'Active'}</p></div>
                        </div>
                        <div className="flex items-center gap-2 w-full sm:w-auto">
                            <Link href={route('admin.compliance')} className="w-full sm:w-auto flex items-center justify-center gap-1.5 bg-stone-800 text-stone-200 hover:text-white hover:bg-stone-750 px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all border border-stone-700"><ChevronLeft size={14} /> Back to Content Safety</Link>
                            <Link href={route('admin.dashboard')} className="w-full sm:w-auto flex items-center justify-center gap-1.5 bg-stone-800 text-stone-200 hover:text-white hover:bg-stone-750 px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all border border-stone-700">Admin Panel</Link>
                        </div>
                    </div>
                )}
                <Breadcrumbs showHome className="mb-4 hidden sm:flex" items={[ { label: 'Shop', href: route('shop.index') }, { label: product.category, href: route('shop.index', { category: product.category }) }, { label: product.name } ]} />
                <div className="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm sm:rounded-2xl">
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-0">
                        <ProductImageGallery product={product} gallery={gallery} viewMode={viewMode} setViewMode={setViewMode} activeImageIndex={activeImageIndex} setActiveImageIndex={setActiveImageIndex} isWishlisted={isWishlisted} wishlistLabel={wishlistLabel} handleWishlistToggle={handleWishlistToggle} auth={auth} setIsReporting={setIsReporting} onOpenHeightComparison={() => setIsHeightComparisonOpen(true)} />
                        <div className="lg:col-span-7 flex flex-col justify-between">
                            <ProductDetailsCard product={product} productRating={productRating} onOpenHeightComparison={() => setIsHeightComparisonOpen(true)} />
                            <ProductActionsPanel product={product} quantity={quantity} setQuantity={setQuantity} isPendingArtisan={isPendingArtisan} isWorkshopInactive={isWorkshopInactive} auth={auth} addToCart={addToCart} isAddingToCart={isAddingToCart} addedToCart={addedToCart} handleBuyNow={handleBuyNow} />
                        </div>
                    </div>
                </div>
                <SellerAboutPanel product={product} auth={auth} handleChatSeller={handleChatSeller} chatRequirementMessage={chatRequirementMessage} />
                <ProductReviewsSection 
                    product={product}
                    reviewsMeta={reviewsMeta}
                    productRating={productRating}
                    auth={auth}
                    currentUserReview={currentUserReview}
                    canWriteReview={canWriteReview}
                    isPendingArtisan={isPendingArtisan}
                    submitReview={submitReview}
                    handleDeleteReview={handleDeleteReview}
                    processing={reviewProcessing}
                    deletingReview={deletingReview}
                    errors={reviewErrors}
                    data={reviewData}
                    setData={setReviewData}
                    reviewPhotoPreviewUrls={reviewPhotoPreviewUrls}
                    currentReviewPhotos={currentReviewPhotos}
                />
            </div>
            <RecentlyViewedGrid recentlyViewed={recentlyViewed} />
            <RelatedProductsGrid relatedProducts={relatedProducts} />
            <div className="md:hidden">
                <StickyActionBar>
                    <div className="min-w-0 flex-1"><p className="text-[10px] font-bold uppercase tracking-[0.16em] text-stone-400">Price</p> <div className="flex items-baseline gap-2"><span className="text-sm font-bold text-clay-700">PHP {Number(product.price).toLocaleString('en-PH', { minimumFractionDigits: 2 })}</span> <span className="text-[11px] font-medium text-stone-500">Qty {quantity}</span></div></div>
                    {isPendingArtisan ? (
                        <div className="flex h-11 flex-1 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 text-[13px] font-bold text-amber-700">Disabled for pending shops</div>
                    ) : isWorkshopInactive ? (
                        <div className="flex h-11 flex-1 items-center justify-center rounded-xl border border-stone-200 bg-stone-50 px-4 text-[13px] font-bold text-stone-700">Workshop taking a break</div>
                    ) : isAdmin ? (
                        <div className="flex h-11 flex-1 items-center justify-center rounded-xl border border-stone-200 bg-stone-50 px-4 text-[13px] font-bold text-stone-700">Disabled for admins</div>
                    ) : (
                        <div className="flex gap-2">
                            <button
                                type="button"
                                onClick={handleChatSeller}
                                aria-label={product?.viewer_can_chat_seller ? 'Open seller chat' : 'View seller chat policy'}
                                className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border transition-all active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clay-500/30 ${
                                    product?.viewer_can_chat_seller
                                        ? 'border-stone-200 bg-white text-gray-700 hover:bg-stone-50'
                                        : 'border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100'
                                }`}
                            >
                                <MessageCircle size={16} />
                            </button>
                            <button
                                onClick={(e) => addToCart(e)}
                                disabled={product.stock === 0 || isAddingToCart}
                                className={`flex h-11 items-center justify-center gap-2 rounded-xl border-2 px-4 text-xs font-bold transition-all active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clay-500/30 ${
                                    addedToCart
                                        ? 'border-emerald-500 bg-emerald-500 text-white'
                                        : 'border-clay-600 bg-white text-clay-600'
                                } disabled:cursor-not-allowed disabled:opacity-50`}
                            >
                                {isAddingToCart ? <Loader2 size={16} className="animate-spin" /> : <ShoppingCart size={15} />}
                            </button>
                            <button onClick={handleBuyNow} disabled={product.stock === 0} className="flex h-11 items-center justify-center rounded-xl bg-clay-600 px-4 text-sm font-bold text-white shadow-sm shadow-clay-200 transition-all hover:bg-clay-700 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50">Buy Now</button>
                        </div>
                    )}
                </StickyActionBar>
            </div>
            <Modal show={isReporting} onClose={() => setIsReporting(false)} maxWidth="sm">
                <div className="p-6">
                    <h2 className="text-lg font-bold text-stone-900 mb-2">Report Content</h2>
                    <p className="text-sm text-stone-500 mb-4">If you believe this product violates community guidelines, please let us know why.</p>
                    <form onSubmit={submitReport}>
                        <textarea value={reportData.reason} onChange={(e) => setReportData('reason', e.target.value)} placeholder="Explain why you are reporting this product..." required rows={4} className="w-full rounded-xl border-stone-200 focus:ring-red-500 focus:border-red-500 text-sm shadow-sm resize-none mb-4" ></textarea>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setIsReporting(false)} className="px-4 py-2 rounded-xl text-stone-500 font-bold hover:bg-stone-50 transition">
                                Cancel
                            </button>
                            <button type="submit" disabled={reportProcessing} className="px-4 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700 active:scale-95 transition disabled:opacity-50">{reportProcessing ? 'Submitting...' : 'Submit Report'}</button>
                        </div>
                    </form>
                </div>
            </Modal>
            <HeightComparisonModal isOpen={isHeightComparisonOpen} onClose={() => setIsHeightComparisonOpen(false)} productName={product.name} initialHeight={product.height || 22} initialWidth={product.width || 16} initialDepth={product.depth || 14} category={product.category} />
        </ShopLayout>
    );
}