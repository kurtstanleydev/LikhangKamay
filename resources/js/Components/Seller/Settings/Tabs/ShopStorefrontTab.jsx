import React, { useState, useRef, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { useToast } from '@/Components/ToastContext';
import { compressImage } from '@/utils/imageCompressor';
import ProductCard from '@/Pages/Consumer/Shop/Partials/ProductCard';
import MorphingSubmitButton from '@/Components/MorphingSubmitButton';
import { Camera, Star, Pencil, MapPin, Calendar, Crown, Sparkles, Heart, CheckCircle2, AlertCircle, MessageSquare, Package, BadgeCheck } from 'lucide-react';
import { resolveImageUrl } from '@/lib/media';
const getImageUrl = (url, path) => {
    if (!url && !path) return null;
    return resolveImageUrl(url || path, null);
};
export default function ShopStorefrontTab({ sellerOwner, stats, products = [], permissions }) {
    const { addToast } = useToast();
    const canEdit = permissions?.can_edit_shop_settings ?? true;
    const isPremiumOrElite = permissions?.is_premium_tier ?? (sellerOwner?.premium_tier === 'premium' || sellerOwner?.premium_tier === 'super_premium');
    const bannerInputRef = useRef(null);
    const avatarInputRef = useRef(null);
    const [bannerPreview, setBannerPreview] = useState(() => getImageUrl(sellerOwner?.banner_image_url, sellerOwner?.banner_image));
    const [avatarPreview, setAvatarPreview] = useState(() => getImageUrl(sellerOwner?.avatar_url, sellerOwner?.avatar));
    const { data, setData, post, processing, recentlySuccessful, errors } = useForm({ bio: sellerOwner.bio || '', banner_image: null, avatar: null });
    const revokePreview = (url) => {
        if (typeof url === 'string' && url.startsWith('blob:')) { URL.revokeObjectURL(url); }
    };
    useEffect(() => () => {
        revokePreview(avatarPreview);
        revokePreview(bannerPreview);
    }, [avatarPreview, bannerPreview]);
    useEffect(() => {
        if (!data.avatar) { setAvatarPreview(getImageUrl(sellerOwner?.avatar_url, sellerOwner?.avatar)); }
    }, [sellerOwner?.avatar, sellerOwner?.avatar_url, data.avatar]);
    useEffect(() => {
        if (!data.banner_image) { setBannerPreview(getImageUrl(sellerOwner?.banner_image_url, sellerOwner?.banner_image)); }
    }, [sellerOwner?.banner_image, sellerOwner?.banner_image_url, data.banner_image]);
    const handleAvatarChange = async (e) => {
        if (!canEdit) return;
        const file = e.target.files[0];
        if (file) {
            if (file.size > 4 * 1024 * 1024 && !file.type.startsWith('image/')) {
                addToast('Files must be 4MB or smaller. Please choose a smaller file.', 'error');
                e.target.value = '';
                return;
            }
            const compressed = await compressImage(file, 800, 800, 0.85);
            setData('avatar', compressed);
            revokePreview(avatarPreview);
            setAvatarPreview(URL.createObjectURL(compressed));
        }
    };
    const handleBannerChange = async (e) => {
        if (!canEdit) return;
        const file = e.target.files[0];
        if (file) {
            if (file.size > 4 * 1024 * 1024 && !file.type.startsWith('image/')) {
                addToast('Files must be 4MB or smaller. Please choose a smaller file.', 'error');
                e.target.value = '';
                return;
            }
            const compressed = await compressImage(file, 1920, 1080, 0.85);
            setData('banner_image', compressed);
            revokePreview(bannerPreview);
            setBannerPreview(URL.createObjectURL(compressed));
        }
    };
    const handleSubmit = (e) => {
        e.preventDefault();
        if (!canEdit) return;
        post(route('shop.settings.update'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setData('avatar', null);
                setData('banner_image', null);
                if (avatarInputRef.current) avatarInputRef.current.value = '';
                if (bannerInputRef.current) bannerInputRef.current.value = '';
                if (addToast) addToast('Shop storefront settings updated.', 'success');
            },
            onError: (errs) => {
                const firstError = Object.values(errs || {})[0];
                if (addToast) addToast(firstError || 'Failed to update shop settings. Please check the fields.', 'error');
            }
        });
    };
    const shopName = sellerOwner.shop_name || sellerOwner.name || 'Your Shop';
    const location = sellerOwner.city || 'Philippines';
    const joinedAt = sellerOwner.created_at ? new Date(sellerOwner.created_at).toLocaleDateString('en-US', { month: 'long', year: 'numeric' }) : 'Recently';
    const bioLength = data.bio?.length || 0;
    return (
        <form onSubmit={handleSubmit} className="space-y-6">
            <div className="flex items-center gap-2 text-xs text-stone-400 font-medium"><Pencil className="w-3.5 h-3.5" /> Click the banner or avatar to edit your buyer-facing storefront.</div>
            <div className="bg-white rounded-2xl border border-stone-200/80 overflow-hidden shadow-sm">
                <div className="h-40 sm:h-52 relative overflow-hidden bg-stone-900 group cursor-pointer" onClick={() => canEdit && bannerInputRef.current?.click()}>
                    <img
                        src={bannerPreview || '/images/help-center-banner.jpg'}
                        alt="Shop Banner"
                        className="w-full h-full object-cover object-center"
                        onError={(e) => {
                            if (bannerPreview) {
                                setBannerPreview(null);
                            } else {
                                e.currentTarget.style.display = 'none';
                            }
                        }}
                    />
                    <div className="absolute inset-0 bg-gradient-to-t from-stone-950/55 via-stone-950/15 to-transparent" />
                    <div className="absolute inset-0 bg-black/0 group-hover:bg-black/40 transition-all duration-300 flex items-center justify-center">
                        <div className="opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex flex-col items-center gap-2 text-white">
                            <div className="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center border border-white/30">
                                <Camera className="w-6 h-6" />
                            </div>
                            <span className="text-sm font-semibold drop-shadow">Click to change banner</span>
                            <span className="text-xs text-white/80">1200 × 300 recommended • max 4 MB</span>
                        </div>
                    </div>
                    <input ref={bannerInputRef} type="file" className="hidden" accept="image/jpeg,image/png,image/jpg" onChange={handleBannerChange} />
                </div>
                {errors.banner_image && (<p className="px-5 sm:px-8 pt-2 text-xs text-rose-500 font-bold flex items-center gap-1"><AlertCircle className="w-3.5 h-3.5" /> {errors.banner_image}</p>)}

                <div className="px-5 sm:px-8 pb-6">
                    <div className="flex flex-col md:flex-row md:items-end justify-between gap-4 -mt-10 sm:-mt-12 relative z-10">
                        <div className="flex items-end gap-4 min-w-0">
                            <div className="flex flex-col items-center shrink-0">
                                <div className="w-20 h-20 sm:w-24 sm:h-24 aspect-square rounded-full border-4 border-white bg-white shadow-md flex items-center justify-center overflow-hidden relative z-20 group cursor-pointer" onClick={() => canEdit && avatarInputRef.current?.click()}>
                                    {avatarPreview ? (
                                        <img src={avatarPreview} alt={shopName} className="w-full h-full object-cover" onError={() => setAvatarPreview(null)} />
                                    ) : (
                                        <div className="w-full h-full bg-clay-600 text-white flex items-center justify-center text-2xl sm:text-3xl font-bold uppercase">{shopName.charAt(0)}</div>
                                    )}
                                    <div className="absolute inset-0 bg-black/0 group-hover:bg-black/40 transition-all duration-300 flex items-center justify-center"><Camera className="w-5 h-5 text-white opacity-0 group-hover:opacity-100 transition-opacity" /></div>
                                    <input ref={avatarInputRef} type="file" className="hidden" accept="image/jpeg,image/png,image/jpg" onChange={handleAvatarChange} />
                                </div>
                                {errors.avatar && (<p className="mt-1 text-xs text-rose-500 font-bold flex items-center gap-1 z-30"><AlertCircle className="w-3.5 h-3.5" /> {errors.avatar}</p>)}
                            </div>

                            <div className="pb-1 min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="font-serif text-xl sm:text-2xl font-bold tracking-tight text-stone-900 truncate">
                                        {shopName}
                                    </h1>
                                    {sellerOwner?.premium_tier === 'premium' && (<span title="Premium Artisan" className="inline-flex items-center justify-center rounded-full bg-amber-100 p-1 text-amber-600"><Crown size={14} strokeWidth={2.5} /></span>)}
                                    {sellerOwner?.premium_tier === 'super_premium' && (<span title="Elite Artisan" className="inline-flex items-center justify-center rounded-full bg-violet-100 p-1 text-violet-600"><Sparkles size={14} strokeWidth={2.5} /></span>)}
                                    <span className="inline-flex items-center gap-1 text-[11px] font-bold bg-clay-50 text-clay-700 border border-clay-200/80 px-2 py-0.5 rounded-full shrink-0">
                                        <BadgeCheck size={12} className="text-clay-600" />
                                        Verified Artisan
                                    </span>
                                </div>
                                <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-stone-500 font-medium">
                                    <span className="inline-flex items-center gap-1"><MapPin size={13} className="text-stone-400" /> {location}</span>
                                    <span className="inline-flex items-center gap-1"><Calendar size={13} className="text-stone-400" /> Joined {joinedAt}</span>
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0 pb-1">
                            <span className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-bold text-stone-600">
                                <Heart size={14} />
                                <span>Follow Shop</span>
                            </span>
                            <span className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-clay-600 text-white px-4 text-xs font-bold shadow-sm">
                                <MessageSquare size={14} />
                                <span>Chat</span>
                            </span>
                        </div>
                    </div>

                    <div className="mt-4 pt-4 border-t border-stone-100 flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                        <div className="flex-1 max-w-2xl">
                            <textarea
                                value={data.bio}
                                disabled={!canEdit}
                                onChange={(e) => setData('bio', e.target.value)}
                                placeholder="Write your artisan story - buyers love knowing the person behind the craft..."
                                maxLength={500}
                                rows={2}
                                className="w-full text-stone-700 text-sm leading-relaxed bg-stone-50/70 border border-stone-200 hover:border-stone-300 focus:border-clay-500 focus:bg-white focus:outline-none rounded-xl px-3.5 py-2 transition-all resize-none placeholder-stone-400"
                            />
                            <div className="flex items-center justify-between mt-1">
                                {errors.bio ? (<p className="text-xs text-red-500 flex items-center gap-1"><AlertCircle className="w-3 h-3" /> {errors.bio}</p>) : <span />}
                                <p className="text-[10px] text-stone-400"><span className={bioLength > 450 ? 'text-orange-500 font-semibold' : ''}>{bioLength}</span>/500</p>
                            </div>
                        </div>

                        <div className="inline-flex items-center divide-x divide-stone-200 bg-stone-50 border border-stone-200/80 rounded-xl shrink-0 self-start">
                            <div className="px-4 py-2 text-center">
                                <p className="text-base font-bold text-stone-900 leading-none tabular-nums">{stats?.products ?? '-'}</p>
                                <p className="text-[10px] text-stone-500 font-semibold uppercase tracking-wider mt-1">Products</p>
                            </div>
                            <div className="px-4 py-2 text-center">
                                <p className="text-base font-bold text-stone-900 leading-none tabular-nums">{stats?.sales ?? '-'}</p>
                                <p className="text-[10px] text-stone-500 font-semibold uppercase tracking-wider mt-1">Sales</p>
                            </div>
                            <div className="px-4 py-2 text-center">
                                <p className="text-base font-bold text-stone-900 leading-none inline-flex items-center gap-1 tabular-nums">
                                    {stats?.rating ?? '-'} <Star size={12} className="fill-amber-400 text-amber-400" />
                                </p>
                                <p className="text-[10px] text-stone-500 font-semibold uppercase tracking-wider mt-1">Rating</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div className="bg-white rounded-2xl border border-stone-200/80 p-6 shadow-xs space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div><h3 className="text-sm font-bold text-stone-900 flex items-center gap-2"><Package size={16} className="text-clay-600" /> Products Collection Preview</h3> <p className="text-xs text-stone-500 font-medium mt-0.5">How your active product catalog appears to buyers visiting your storefront.</p></div>
                    <a href={route('products.index')} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-bold transition self-start sm:self-auto">Manage Products</a>
                </div>
                {products && products.length > 0 ? (
                    <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3.5 pt-2">{products.map((product) => ( <ProductCard key={product.id} product={product} previewOnly={true} /> ))}</div>
                ) : (
                    <div className="py-8 bg-stone-50/50 rounded-xl border border-dashed border-stone-200 text-center space-y-2"><Package size={24} className="mx-auto text-stone-300" /> <p className="text-xs font-bold text-stone-700">No active products yet</p> <p className="text-[11px] text-stone-400">List your handcrafted products to showcase them on your storefront.</p></div>
                )}
            </div>
            {canEdit && (<div className="flex justify-end pt-2"><MorphingSubmitButton processing={processing} recentlySuccessful={recentlySuccessful} hasErrors={Object.keys(errors).length > 0} idleLabel="Save Changes" processingLabel="Saving..." savedLabel="Saved" icon={CheckCircle2} /></div>)}
        </form>
    );
}