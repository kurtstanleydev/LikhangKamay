/* global route */
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Star, Pin, Trash2, Pencil, Loader2, Camera } from 'lucide-react';
import UserAvatar from '@/Components/UserAvatar';
import WorkspaceEmptyState from '@/Components/WorkspaceEmptyState';
import { compressImage } from '@/utils/imageCompressor';
import { resolveImageUrl } from '@/lib/media';
import ProductImageLightboxModal from './ProductImageLightboxModal';
import { useToast } from '@/Components/ToastContext';

const INITIAL_VISIBLE = 3;

const ReviewCard = React.memo(function ReviewCard({ review, seller, onOpenGallery }) {
    const [showFull, setShowFull] = useState(false);
    const isLong = (review.comment?.length || 0) > 160;
    return (
        <div className={`border-b border-gray-100 pb-2 last:border-0 ${review.is_pinned ? 'bg-amber-50/40 px-2 py-1.5 rounded-lg border-l-2 border-l-amber-400' : ''}`}>
            <div className="flex items-start gap-2">
                <UserAvatar user={review.user} className="w-5 h-5 border border-gray-100 shrink-0 mt-0.5 text-[9px]" />
                <div className="flex-1 min-w-0">
                    <div className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 leading-tight">
                        <span className="text-xs font-bold text-gray-900">{review.user?.name || 'Anonymous'}</span>
                        <span className="inline-flex">{[1, 2, 3, 4, 5].map((s) => (<Star key={s} size={9} className={s <= review.rating ? 'fill-amber-400 text-amber-400' : 'text-gray-200'} />))}</span>
                        <span className="text-[10px] text-gray-400">{new Date(review.created_at).toLocaleDateString('en-PH')}</span>
                        {review.is_pinned && (<span className="inline-flex items-center gap-0.5 text-[9px] font-bold text-amber-700 bg-amber-100/70 px-1.5 py-0.2 rounded uppercase tracking-wide"><Pin size={8} className="fill-amber-500 text-amber-500" /> Pinned</span>)}
                    </div>
                    <p className={`text-xs text-gray-700 mt-0.5 break-words leading-snug ${!showFull && isLong ? 'line-clamp-2' : ''}`}>{review.comment}</p>
                    {isLong && (<button type="button" onClick={() => setShowFull((v) => !v)} className="text-[10px] font-semibold text-clay-600 hover:underline">{showFull ? 'Show less' : 'Read more'}</button>)}
                    {review.photos && review.photos.length > 0 && (
                        <div className="flex gap-1 mt-1 overflow-x-auto">
                            {review.photos.map((photo, i) => (
                                <button key={i} type="button" onClick={() => onOpenGallery(review, i)} className="w-10 h-10 shrink-0 rounded-md overflow-hidden border border-gray-100 hover:border-clay-500 cursor-pointer transition" title={`View photo ${i + 1} of ${review.photos.length}`}>
                                    <img loading="lazy" decoding="async" src={resolveImageUrl(photo)} alt="Review Attachment" className="w-full h-full object-cover" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/placeholder.svg'; }} />
                                </button>
                            ))}
                        </div>
                    )}
                    {review.seller_reply && (
                        <div className="mt-1.5 border-l-2 border-orange-200 bg-orange-50/30 pl-2.5 pr-2 py-1 rounded-r text-[11px] leading-snug text-stone-600">
                            <span className="font-bold text-stone-800">{seller?.shop_name || seller?.name || 'Seller'}</span>
                            <span className="mx-1 text-[9px] font-bold uppercase text-orange-600">Reply:</span>
                            <span className="whitespace-pre-line">{review.seller_reply}</span>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
});

export default function ProductReviewsSection({ product, reviewsMeta = null, productRating, auth, currentUserReview, canWriteReview, isPendingArtisan, submitReview, handleDeleteReview, processing, deletingReview, errors, data, setData, reviewPhotoPreviewUrls, currentReviewPhotos }) {
    const [activeReviewGallery, setActiveReviewGallery] = useState({ open: false, photos: [], index: 0, title: '' });
    const [payloadError, setPayloadError] = useState(null);
    const [reviews, setReviews] = useState(() => product.reviews || []);
    const [page, setPage] = useState(reviewsMeta?.current_page || 1);
    const [hasMore, setHasMore] = useState(Boolean(reviewsMeta?.has_more));
    const [ratingFilter, setRatingFilter] = useState(null);
    const [withPhotosOnly, setWithPhotosOnly] = useState(false);
    const [expanded, setExpanded] = useState(false);
    const [loadingReviews, setLoadingReviews] = useState(false);
    const fetchAbortRef = useRef(null);
    const { addToast } = useToast() || {};

    const totalReviews = reviewsMeta?.total ?? product.reviews_count ?? product.reviews?.length ?? 0;
    const breakdown = reviewsMeta?.breakdown || null;
    const visibleReviews = expanded ? reviews : reviews.slice(0, INITIAL_VISIBLE);
    const hiddenLocalCount = expanded ? 0 : Math.max(0, reviews.length - INITIAL_VISIBLE);

    const fetchReviewsPage = useCallback(async ({ nextPage, nextRating, nextWithPhotos, append }) => {
        if (!product?.slug || !window.axios) return;
        fetchAbortRef.current?.abort();
        const controller = new window.AbortController();
        fetchAbortRef.current = controller;
        setLoadingReviews(true);
        try {
            const params = { page: nextPage, per_page: reviewsMeta?.per_page || 10 };
            if (nextRating) params.rating = nextRating;
            if (nextWithPhotos) params.with_photos = 1;
            const res = await window.axios.get(route('product.reviews', product.slug), { params, signal: controller.signal });
            const incoming = res.data?.reviews || [];
            setReviews((prev) => {
                if (!append) return incoming;
                const seen = new Set(prev.map((r) => r.id));
                return [...prev, ...incoming.filter((r) => !seen.has(r.id))];
            });
            setPage(res.data?.current_page || nextPage);
            setHasMore(Boolean(res.data?.has_more));
        } catch (err) {
            if (!window.axios.isCancel?.(err) && err?.name !== 'CanceledError') {
                addToast?.('Could not load more reviews right now.', 'error');
            }
        } finally {
            if (fetchAbortRef.current === controller) setLoadingReviews(false);
        }
    }, [product?.slug, reviewsMeta?.per_page, addToast]);

    const handleFilterChange = useCallback((nextRating, nextWithPhotos) => {
        setRatingFilter(nextRating);
        setWithPhotosOnly(nextWithPhotos);
        if (!nextRating && !nextWithPhotos) {
            setReviews(product.reviews || []);
            setPage(reviewsMeta?.current_page || 1);
            setHasMore(Boolean(reviewsMeta?.has_more));
            return;
        }
        fetchReviewsPage({ nextPage: 1, nextRating, nextWithPhotos, append: false });
    }, [product.reviews, reviewsMeta?.current_page, reviewsMeta?.has_more, fetchReviewsPage]);

    const handleOpenGallery = useCallback((review, index) => {
        const allPhotos = (review.photos || []).map((p) => resolveImageUrl(p));
        setActiveReviewGallery({ open: true, photos: allPhotos, index, title: `Review by ${review.user?.name || 'Customer'}` });
    }, []);

    useEffect(() => {
        setReviews(product.reviews || []);
        setPage(reviewsMeta?.current_page || 1);
        setHasMore(Boolean(reviewsMeta?.has_more));
        setRatingFilter(null);
        setWithPhotosOnly(false);
        setExpanded(false);
    }, [product.id, product.reviews, reviewsMeta?.current_page, reviewsMeta?.has_more]);

    useEffect(() => () => fetchAbortRef.current?.abort(), []);
    const handleFormSubmit = (e) => {
        e.preventDefault();
        let totalPayloadBytes = 0;
        if (Array.isArray(data.photos)) {
            data.photos.forEach((f) => {
                if (f instanceof File) { totalPayloadBytes += f.size || 0; }
            });
        }
        const MAX_MULTIPART_BYTES = 4 * 1024 * 1024; // 4MB ceiling for serverless multipart payload
        if (totalPayloadBytes > MAX_MULTIPART_BYTES) {
            const errorMsg = 'Total upload payload exceeds 4MB serverless limit. Please compress or remove some photos.';
            setPayloadError(errorMsg);
            if (typeof addToast === 'function') { addToast(errorMsg, 'error'); }
            return;
        }
        setPayloadError(null);
        submitReview(e);
    };
    return (
        <div className="mt-3 rounded-2xl border border-gray-100 bg-white p-3.5 shadow-sm sm:p-4">
            <div className="mb-2.5 pb-2 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="text-sm font-bold text-gray-900">Product Ratings ({totalReviews.toLocaleString()})</h2>
                    {totalReviews > 0 && (
                        <div className="flex flex-wrap items-center gap-1">
                            <button type="button" onClick={() => handleFilterChange(null, false)} className={`h-7 rounded-full px-2.5 text-[11px] font-semibold border transition ${!ratingFilter && !withPhotosOnly ? 'border-clay-600 bg-clay-600 text-white' : 'border-stone-200 bg-white text-stone-600 hover:border-clay-300'}`}>All ({totalReviews})</button>
                            {[5, 4, 3, 2, 1].map((star) => {
                                const count = breakdown ? breakdown[String(star)] ?? 0 : null;
                                if (count === 0) return null;
                                const active = ratingFilter === star;
                                return (
                                    <button key={star} type="button" onClick={() => handleFilterChange(active ? null : star, withPhotosOnly)} className={`inline-flex h-7 items-center gap-0.5 rounded-full px-2 text-[11px] font-semibold border transition ${active ? 'border-clay-600 bg-clay-600 text-white' : 'border-stone-200 bg-white text-stone-600 hover:border-clay-300'}`}>
                                        {star}<Star size={10} className={active ? 'fill-white text-white' : 'fill-amber-400 text-amber-400'} />{count !== null ? ` (${count})` : ''}
                                    </button>
                                );
                            })}
                            <button type="button" onClick={() => handleFilterChange(ratingFilter, !withPhotosOnly)} className={`inline-flex h-7 items-center gap-1 rounded-full px-2.5 text-[11px] font-semibold border transition ${withPhotosOnly ? 'border-clay-600 bg-clay-600 text-white' : 'border-stone-200 bg-white text-stone-600 hover:border-clay-300'}`}>
                                <Camera size={11} /> Photos
                            </button>
                        </div>
                    )}
                </div>
                <div className="flex items-center gap-1 bg-gray-50 px-2.5 py-0.5 rounded-lg"><span className="text-base font-bold text-clay-600">{productRating}</span> <span className="text-[11px] text-gray-400 font-bold">/ 5</span></div>
            </div>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3 lg:gap-5">
                <div className="lg:col-span-2">
                    {visibleReviews.length > 0 ? (
                        <>
                            <div className={`space-y-2 ${expanded ? 'max-h-[420px] overflow-y-auto pr-1.5' : ''}`}>
                                {visibleReviews.map((review) => (
                                    <ReviewCard key={review.id} review={review} seller={product.seller} onOpenGallery={handleOpenGallery} />
                                ))}
                            </div>
                            {(hiddenLocalCount > 0 || hasMore) && (
                                <div className="pt-2 flex items-center justify-center gap-2">
                                    {!expanded && hiddenLocalCount > 0 ? (
                                        <button type="button" onClick={() => setExpanded(true)} className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-stone-200 bg-stone-50 px-3.5 text-[11px] font-bold text-stone-700 transition hover:border-clay-300 hover:bg-clay-50 hover:text-clay-700">
                                            Show more ({hasMore ? `${totalReviews - INITIAL_VISIBLE}+` : hiddenLocalCount})
                                        </button>
                                    ) : hasMore ? (
                                        <button type="button" disabled={loadingReviews} onClick={() => fetchReviewsPage({ nextPage: page + 1, nextRating: ratingFilter, nextWithPhotos: withPhotosOnly, append: true })} className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-stone-200 bg-stone-50 px-3.5 text-[11px] font-bold text-stone-700 transition hover:border-clay-300 hover:bg-clay-50 hover:text-clay-700 disabled:opacity-50">
                                            {loadingReviews ? <><Loader2 size={12} className="animate-spin" /> Loading...</> : 'Load more'}
                                        </button>
                                    ) : null}
                                    {expanded && reviews.length > INITIAL_VISIBLE && (
                                        <button type="button" onClick={() => setExpanded(false)} className="inline-flex h-8 items-center rounded-lg px-2.5 text-[11px] font-semibold text-stone-500 hover:text-stone-800">
                                            Collapse
                                        </button>
                                    )}
                                </div>
                            )}
                        </>
                    ) : loadingReviews ? (
                        <div className="py-6 flex items-center justify-center gap-2 text-xs text-stone-500"><Loader2 size={14} className="animate-spin" /> Loading reviews...</div>
                    ) : (
                        <div className="py-4"><WorkspaceEmptyState compact icon={Star} title={ratingFilter || withPhotosOnly ? 'No matching reviews' : 'No reviews yet'} description={ratingFilter || withPhotosOnly ? 'Try clearing a filter to see all customer feedback.' : 'Customer feedback will appear here after completed purchases.'} /></div>
                    )}
                </div>
                <div className="lg:col-span-1 lg:sticky lg:top-24 self-start">
                    <div className="bg-gray-50 p-3 rounded-xl border border-gray-100">
                        <h3 className="text-[11px] font-bold text-gray-900 mb-2 uppercase tracking-wide">{currentUserReview ? 'Your Review' : 'Write a Review'}</h3>
                        {auth?.user ? (
                            isPendingArtisan ? (
                                <div className="rounded-xl border border-amber-100 bg-amber-50 px-3 py-3 text-[13px] leading-relaxed text-amber-700">Reviews are disabled for pending artisan accounts.</div>
                            ) : canWriteReview ? (
                                <form onSubmit={handleFormSubmit} className="space-y-3">
                                    {(Object.keys(errors).length > 0 || payloadError) && (
                                        <div className="rounded-xl border border-red-100 bg-red-50 px-3 py-2 text-[11px] text-red-600">
                                            {payloadError && <p className="font-semibold">{payloadError}</p>}
                                            {Object.values(errors).map((error, index) => (
                                                <p key={index}>{error}</p>
                                            ))}
                                        </div>
                                    )}
                                    <div>
                                        <label className="text-xs text-gray-500 mb-1 block">Rating</label>
                                        <div className="flex gap-1">
                                            {[1, 2, 3, 4, 5].map((star) => (
                                                <button key={star} type="button" onClick={() => setData('rating', star)} aria-label={`Set rating to ${star} star${star > 1 ? 's' : ''}`} className="focus:outline-none p-3 lg:p-1.5">
                                                    <Star size={20} className={star <= data.rating ? 'fill-amber-400 text-amber-400' : 'text-gray-300 hover:text-amber-200'} />
                                                </button>
                                            ))}
                                        </div>
                                    </div>
                                    <div><label className="text-xs text-gray-500 mb-1 block">Comment</label> <textarea rows="3" value={data.comment} onChange={(e) => setData('comment', e.target.value)} className="w-full px-3 py-2 border border-gray-200 rounded text-sm focus:ring-1 focus:ring-clay-200 focus:border-clay-400" placeholder="Share your thoughts..." required /></div>
                                    <div>
                                        <label className="text-xs text-gray-500 mb-1 block">{currentUserReview ? 'Replace Photos (Optional, Max 3)' : 'Add Photos (Max 3)'}</label>
                                        <input 
                                            type="file" 
                                            multiple 
                                            accept="image/*"
                                            onChange={async (e) => {
                                                setPayloadError(null);
                                                const rawFiles = Array.from(e.target.files || []).slice(0, 3);
                                                const compressed = await Promise.all(
                                                    rawFiles.map((file) => compressImage(file, 1600, 1600, 0.85))
                                                );
                                                setData('photos', compressed);
                                            }}
                                            className="w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-medium file:bg-clay-50 file:text-clay-700 hover:file:bg-clay-100 transition"
                                        />
                                        {data.photos && data.photos.length > 0 && (
                                            <div className="flex gap-2 mt-2">{reviewPhotoPreviewUrls.map((previewUrl, i) => ( <div key={i} className="w-10 h-10 rounded overflow-hidden border border-gray-200"><img src={previewUrl} alt="Preview" className="w-full h-full object-cover" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/placeholder.svg'; }} /></div> ))}</div>
                                        )}
                                        {!data.photos?.length && currentReviewPhotos.length > 0 && (
                                            <div className="mt-2">
                                                <p className="text-[11px] text-gray-400 mb-2">Current photos</p>
                                                <div className="flex gap-2">
                                                    {currentReviewPhotos.map((photo, i) => (
                                                        <div key={`${photo}-${i}`} className="w-10 h-10 rounded overflow-hidden border border-gray-200"><img loading="lazy" decoding="async" src={resolveImageUrl(photo)} alt="Current review" className="w-full h-full object-cover" onError={(event) => { event.currentTarget.onerror = null; event.currentTarget.src = '/images/placeholder.svg'; }} /></div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                        {currentUserReview && (<p className="text-[11px] text-gray-400 mt-1">Upload new photos only if you want to replace the current ones.</p>)}
                                    </div>
                                    <div className="flex gap-2">
                                        {currentUserReview && (
                                            <button type="button" onClick={handleDeleteReview} aria-label="Withdraw your review" disabled={deletingReview || processing} className="inline-flex flex-1 items-center justify-center gap-1.5 rounded border border-red-200 bg-red-50 h-11 lg:h-9 text-xs font-bold text-red-600 transition hover:bg-red-100 disabled:opacity-50">
                                                <Trash2 size={14} />
                                                {deletingReview ? 'Withdrawing...' : 'Withdraw'}
                                            </button>
                                        )}
                                        <button type="submit" disabled={processing || deletingReview} className="inline-flex flex-1 items-center justify-center gap-1.5 rounded bg-clay-600 h-11 lg:h-9 text-xs font-bold text-white transition hover:bg-clay-700 disabled:opacity-50">
                                            {currentUserReview ? <Pencil size={14} /> : null}
                                            {processing ? (currentUserReview ? 'Updating...' : 'Submitting...') : (currentUserReview ? 'Update Review' : 'Submit')}
                                        </button>
                                    </div>
                                </form>
                            ) : (
                                <div className="rounded-xl border border-amber-100 bg-amber-50 px-3 py-3 text-xs leading-6 text-amber-700">You can review this product after a completed purchase.</div>
                            )
                        ) : (
                            <div className="text-center py-4"><p className="text-xs text-gray-500 mb-2">Sign in to write a review</p> <Link href={route('login')} className="text-sm text-clay-600 font-medium hover:underline">Log In</Link></div>
                        )}
                    </div>
                </div>
            </div>
            {activeReviewGallery.open && activeReviewGallery.photos.length > 0 && (
                <ProductImageLightboxModal isOpen={activeReviewGallery.open} onClose={() => setActiveReviewGallery(prev => ({ ...prev, open: false }))} productName={activeReviewGallery.title} gallery={activeReviewGallery.photos} activeIndex={activeReviewGallery.index} onChangeIndex={(idx) => setActiveReviewGallery(prev => ({ ...prev, index: idx }))} has3D={false} />
            )}
        </div>
    );
}