import React, { useEffect, useState, useRef } from 'react';
import { Head, useForm } from '@inertiajs/react';
import SellerHeader from '@/Layouts/SellerHeader';
import ReadOnlyCapabilityNotice from '@/Components/Seller/Shared/ReadOnlyCapabilityNotice';
import { useToast } from '@/Components/ToastContext';
import { Camera, Save, Star, Package, MapPin, Calendar, Filter, CheckCircle, Pencil, AlertCircle, Heart, Crown, Sparkles, Search, ArrowUpDown, Flame, MessageSquare } from 'lucide-react';
import { hasRating, formatRating } from '@/utils/rating';
import SellerWorkspaceLayout, { useSellerWorkspaceShell } from '@/Layouts/SellerWorkspaceLayout';
import useSellerModuleAccess from '@/hooks/useSellerModuleAccess';
import { compressImage } from '@/utils/imageCompressor';
import WorkplaceLocationsManager from '@/Components/Seller/Settings/WorkplaceLocationsManager';
import PickupScheduleSettings from '@/Components/Seller/Settings/PickupScheduleSettings';
import FilterToolbarHeader from '@/Components/Seller/Shared/FilterToolbarHeader';
import TaxProfileCard from '@/Components/Seller/Settings/Tabs/TaxProfileCard';
import MorphingSubmitButton from '@/Components/MorphingSubmitButton';
import { resolveImageUrl } from '@/lib/media';
export default function ShopSettings({ auth, user, stats, locations = [], pickupSchedule }) {
    const bannerInputRef = useRef(null);
    const { openSidebar } = useSellerWorkspaceShell();
    const { addToast } = useToast();
    const { canEdit: canEditShopSettings, isReadOnly: isShopSettingsReadOnly } = useSellerModuleAccess('shop_settings');
    const [activeTab, setActiveTab] = useState(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            const requestedTab = params.get('tab');
            if (requestedTab && ['storefront', 'pickup', 'locations'].includes(requestedTab)) { return requestedTab; }
        }
        return 'storefront';
    });
    const tabs = [{ id: 'storefront', label: 'Shop Storefront' }, { id: 'pickup', label: 'Store Pickup & Hours' }, { id: 'locations', label: 'Workplace Locations' }];
    const [bannerPreview, setBannerPreview] = useState(
        () => user?.banner_image_url || (user?.banner_image ? resolveImageUrl(user.banner_image, null) : null)
    );
    const [avatarPreview, setAvatarPreview] = useState(
        () => user?.avatar_url || (user?.avatar ? resolveImageUrl(user.avatar, null) : null)
    );
    const avatarInputRef = useRef(null);
    const { data, setData, post, processing, recentlySuccessful, errors } = useForm({ bio: user?.bio || '', banner_image: null, avatar: null, auto_reply_on_completion: user?.auto_reply_on_completion ?? true, auto_reply_completion_message: user?.auto_reply_completion_message || '' });
    const revokePreview = (url) => {
        if (typeof url === 'string' && url.startsWith('blob:')) { URL.revokeObjectURL(url); }
    };
    useEffect(() => () => {
        revokePreview(avatarPreview);
        revokePreview(bannerPreview);
    }, [avatarPreview, bannerPreview]);
    useEffect(() => {
        if (!data.avatar) {
            setAvatarPreview(
                user?.avatar_url || (user?.avatar ? resolveImageUrl(user.avatar, null) : null)
            );
        }
    }, [user?.avatar, user?.avatar_url, data.avatar]);
    useEffect(() => {
        if (!data.banner_image) {
            setBannerPreview(
                user?.banner_image_url || (user?.banner_image ? resolveImageUrl(user.banner_image, null) : null)
            );
        }
    }, [user?.banner_image, user?.banner_image_url, data.banner_image]);
    const handleAvatarChange = async (e) => {
        if (!canEditShopSettings) return;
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
        if (!canEditShopSettings) return;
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
    const submit = (e) => {
        e.preventDefault();
        if (!canEditShopSettings) return;
        post(route('shop.settings.update'), { 
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setData('avatar', null);
                setData('banner_image', null);
                if (avatarInputRef.current) avatarInputRef.current.value = '';
                if (bannerInputRef.current) bannerInputRef.current.value = '';
                addToast('Shop settings updated.', 'success');
            },
            onError: (errs) => {
                const firstError = Object.values(errs || {})[0];
                addToast(firstError || 'Failed to update shop settings.', 'error');
            }
        });
    };
    const shopName = user?.shop_name || user?.name || 'Your Shop';
    const location = user?.city || 'Philippines';
    const joinedAt = user?.created_at ? new Date(user.created_at).toLocaleDateString('en-US', { month: 'long', year: 'numeric' }) : 'Recently';
    const bioLength = data.bio?.length || 0;
    return (
        <>
            <Head title="Shop Settings - Artisan Dashboard" />
            <SellerHeader title="Shop Settings" subtitle="Configure shop branding, contact info, and customization." auth={auth} onMenuClick={openSidebar} />
            <div className="w-full px-4 pt-4 sm:px-6 sm:pt-6 lg:px-8"><FilterToolbarHeader tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab} /></div>
            {activeTab === 'storefront' && (
                <form onSubmit={submit} className="flex-1">
                    <div className="flex-1 w-full px-4 py-4 sm:px-6 sm:py-6 lg:px-8">
                        {isShopSettingsReadOnly && (<ReadOnlyCapabilityNotice label="Shop settings are read only for your account. Profile updates and media changes are disabled." />)}
                        <div className="flex items-center gap-2 mb-4 text-xs text-stone-400 font-medium"><Pencil className="w-3.5 h-3.5" /> Click the banner, avatar, or bio to edit this buyer-facing view.</div>
                        <div className="bg-white rounded-[24px] border border-stone-100 overflow-hidden shadow-sm mb-10">
                            <div className="h-36 md:h-48 relative overflow-hidden bg-stone-100 group cursor-pointer" onClick={() => canEditShopSettings && bannerInputRef.current?.click()}>
                                {bannerPreview ? (
                                    <img src={bannerPreview} alt="Shop Banner" className="w-full h-full object-cover" onError={() => setBannerPreview(null)} />
                                ) : (
                                    <div className="absolute inset-0 bg-stone-800">
                                        <div className="absolute inset-0 opacity-20 bg-[radial-gradient(circle_at_2px_2px,#fff_1px,transparent_0)] bg-[length:32px_32px]" />
                                        <div className="absolute top-0 right-0 w-96 h-96 bg-orange-500/20 rounded-full blur-3xl -translate-y-1/2 translate-x-1/3" />
                                        <div className="absolute bottom-0 left-0 w-72 h-72 bg-orange-500/10 rounded-full blur-3xl translate-y-1/2 -translate-x-1/4" />
                                    </div>
                                )}
                                <div className="absolute inset-0 bg-gradient-to-t from-black/20 to-transparent" />
                                <div className="absolute inset-0 bg-black/0 group-hover:bg-black/40 transition-all duration-300 flex items-center justify-center">
                                    <div className="opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex flex-col items-center gap-2 text-white">
                                        <div className="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center border border-white/30"><Camera className="w-6 h-6" /></div>
                                        <span className="text-sm font-semibold drop-shadow">Click to change banner</span>
                                        <span className="text-xs text-white/70">1200 x 300 recommended • max 5 MB</span>
                                    </div>
                                </div>
                                <input ref={bannerInputRef} type="file" className="hidden" accept="image/jpeg,image/png,image/jpg" onChange={handleBannerChange} />
                            </div>
                            <div className="px-5 md:px-8 pb-6 flex flex-col md:flex-row items-center md:items-start gap-4 relative z-10 -mt-12">
                                <div className="w-24 h-24 min-w-[6rem] min-h-[6rem] aspect-square rounded-full border-4 border-white bg-white shadow-lg flex items-center justify-center overflow-hidden flex-none self-start relative z-20 group cursor-pointer" style={{ width: '6rem', height: '6rem' }} onClick={() => canEditShopSettings && avatarInputRef.current?.click()}>
                                    {avatarPreview ? (
                                        <img src={avatarPreview} alt={shopName} className="w-full h-full object-cover" onError={() => setAvatarPreview(null)} />
                                    ) : (
                                        <div className="w-full h-full bg-stone-100 text-stone-600 flex items-center justify-center text-3xl font-bold uppercase">{shopName.charAt(0)}</div>
                                    )}
                                    <div className="absolute inset-0 bg-black/0 group-hover:bg-black/40 transition-all duration-300 flex items-center justify-center"><Camera className="w-6 h-6 text-white opacity-0 group-hover:opacity-100 transition-opacity" /></div>
                                    <input ref={avatarInputRef} type="file" className="hidden" accept="image/jpeg,image/png,image/jpg" onChange={handleAvatarChange} />
                                </div>
                                <div className="flex-1 flex flex-col md:flex-row justify-between w-full md:mt-12 gap-6">
                                    <div className="text-center md:text-left flex-1">
                                        <div className="mb-1.5 flex flex-col items-center gap-3 md:flex-row md:items-baseline">
                                            <h1 className="flex items-center gap-2 px-2 py-1 text-xl font-bold tracking-tight text-stone-900 md:text-2xl -ml-2">
                                                {shopName}
                                                {user?.premium_tier === 'premium' && (<div title="Premium Artisan" className="flex items-center justify-center rounded-full bg-amber-100 p-1.5 text-amber-500 shadow-sm"><Crown size={16} strokeWidth={3} /></div>)}
                                                {user?.premium_tier === 'super_premium' && (<div title="Elite Artisan" className="flex items-center justify-center rounded-full bg-violet-100 p-1.5 text-violet-500 shadow-sm"><Sparkles size={16} strokeWidth={3} /></div>)}
                                            </h1>
                                            <span className="text-[10px] uppercase font-bold tracking-widest bg-orange-100 text-orange-700 px-2.5 py-0.5 rounded-full shrink-0">Verified Artisan</span>
                                            <span className="inline-flex items-center gap-1.5 rounded-full border border-stone-200 bg-white px-3 py-1 text-[11px] font-bold text-stone-600 shadow-sm"><Heart size={12} /> Follow Shop</span>
                                        </div>
                                        <div className="flex flex-wrap items-center justify-center md:justify-start gap-3 md:gap-4 text-[12px] text-stone-500 font-medium mb-3"><span className="flex items-center gap-1.5"><MapPin size={15} className="text-stone-400" /> {location}</span> <span className="flex items-center gap-1.5"><Calendar size={15} className="text-stone-400" /> Joined {joinedAt}</span></div>
                                        <div className="relative group/bio max-w-xl">
                                            <textarea
                                                value={data.bio}
                                                disabled={!canEditShopSettings}
                                                onChange={(e) => setData('bio', e.target.value)}
                                                placeholder="Write your artisan story - buyers love knowing the person behind the craft..."
                                                maxLength={500}
                                                rows={3}
                                                className="w-full text-stone-600 text-[13px] leading-relaxed bg-transparent border border-transparent hover:border-stone-200 focus:border-orange-300 focus:bg-white focus:outline-none rounded-xl px-2 pt-2 pb-1 -mx-2 transition-all resize-none placeholder-stone-300"
                                            />
                                            <p className="text-right text-[10px] text-stone-400 mt-0.5 pr-0.5"><span className={bioLength > 450 ? 'text-orange-500 font-semibold' : ''}>{bioLength}</span>/500</p>
                                        </div>
                                        {errors.bio && (<p className="mt-1 text-xs text-red-500 flex items-center gap-1"><AlertCircle className="w-3 h-3" /> {errors.bio}</p>)}
                                    </div>
                                    <div className="flex bg-stone-50 rounded-2xl border border-stone-100 p-1.5 self-center md:self-start overflow-hidden shrink-0">
                                        <div className="px-5 py-2 text-center border-r border-stone-200"><p className="text-[10px] text-stone-500 uppercase tracking-widest font-bold mb-0.5">Products</p> <p className="text-xl font-bold text-stone-900">{stats?.products ?? '-'}</p></div>
                                        <div className="px-5 py-2 text-center border-r border-stone-200"><p className="text-[10px] text-stone-500 uppercase tracking-widest font-bold mb-0.5">Sales</p> <p className="text-xl font-bold text-stone-900">{stats?.sales ?? '-'}</p></div>
                                        <div className="px-5 py-2 text-center"><p className="text-[10px] text-stone-500 uppercase tracking-widest font-bold mb-0.5">Rating</p> <div className="flex items-center justify-center gap-1 text-xl font-bold text-stone-900">{stats?.rating ?? '-'} <Star size={14} className="fill-amber-400 text-amber-400 -mt-0.5" /></div></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div className="mb-8"><TaxProfileCard seller={user} canEdit={canEditShopSettings} /></div>
                        <div className="mb-4 mt-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <h2 className="text-lg font-bold text-stone-900 flex items-center gap-2"><Package size={18} className="text-orange-600" /> Products Collection</h2>
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="relative w-full sm:w-auto"><Search size={14} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-stone-400" /> <input type="text" value="" readOnly placeholder="Search..." className="w-full sm:w-48 rounded-lg border border-stone-200 bg-white py-1.5 pl-8 pr-3 text-xs font-medium text-stone-700 shadow-sm outline-none" /></div>
                                <div className="flex items-center gap-2 rounded-lg border border-stone-200 bg-white px-2.5 py-1.5 shadow-sm"><Filter size={14} className="text-stone-400" /> <span className="text-xs font-semibold text-stone-700">All Categories</span></div>
                                <div className="flex items-center gap-2 rounded-lg border border-stone-200 bg-white px-2.5 py-1.5 shadow-sm"><ArrowUpDown size={14} className="text-stone-400" /> <span className="text-xs font-semibold text-stone-700">Featured</span></div>
                                <a href={route('products.index')} className="ml-0 inline-flex flex-1 sm:flex-none items-center justify-center rounded-lg bg-clay-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-clay-700 md:ml-2 min-h-[44px] sm:min-h-[36px]">Manage</a>
                            </div>
                        </div>
                        {user?.products?.length > 0 ? (
                            <div className="mb-10 grid grid-cols-2 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3">
                                {user.products.map((product) => (
                                    <div key={product.id} className="group bg-white rounded-xl border border-stone-200/70 shadow-sm hover:border-clay-300 hover:shadow-md transition-all duration-200 flex flex-col overflow-hidden">
                                        <div className="aspect-square relative bg-stone-50 border-b border-stone-100 overflow-hidden flex items-center justify-center p-2">
                                            <img src={resolveImageUrl(product.img || product.image)} alt={product.name} className="w-full h-full object-contain mix-blend-multiply transition duration-500 group-hover:scale-105" onError={(e) => { e.target.onerror = null; e.target.src = '/images/placeholder.svg'; }} />
                                            {hasRating(product.rating) && (<div className="absolute top-1.5 right-1.5 bg-white/95 shadow-sm text-[10px] font-bold px-1.5 py-0.5 rounded flex items-center gap-0.5 text-stone-700 border border-stone-200/50">{formatRating(product.rating)} <Star size={9} className="fill-amber-400 text-amber-400 -mt-[1px]" /></div>)}
                                        </div>
                                        <div className="p-3 flex flex-col flex-1 bg-white">
                                            <h3 className="text-xs font-semibold text-stone-800 line-clamp-2 group-hover:text-clay-600 transition-colors leading-tight mb-2">{product.name}</h3>
                                            <div className="flex items-end justify-between mt-auto pt-1"><div className="font-bold text-[13px] text-stone-900 tracking-tight"> ₱ {Number(product.price).toLocaleString('en-PH')}</div>
                                                {product.sold > 0 && (<span className="text-[10px] text-stone-500 font-medium flex items-center gap-0.5"><Flame size={10} className="text-orange-500" /> {product.sold}</span>)}
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="bg-white rounded-xl border border-stone-100 py-10 text-center mb-10 shadow-sm flex flex-col items-center justify-center"><div className="w-14 h-14 bg-stone-50 rounded-full flex items-center justify-center mb-3 text-stone-300"> <Package size={28} /></div>
                                <p className="text-sm font-medium text-stone-500">Your products appear here to buyers</p>
                                <p className="text-xs text-stone-400 mt-1 mb-4">You haven't listed any products yet.</p>
                                <a href={route('products.index')} className="text-xs font-semibold text-white bg-orange-600 hover:bg-orange-700 transition px-4 py-2 rounded-full shadow-sm">Add Your First Product</a>
                            </div>
                        )}
                    </div>
                    <div className="sticky bottom-0 z-30 border-t border-stone-100 bg-white/80 shadow-lg backdrop-blur-xl pb-[env(safe-area-inset-bottom,0px)]">
                        <div className="w-full px-4 sm:px-6 lg:px-8 py-4 flex items-center justify-between gap-4">
                            <p className="text-xs text-stone-400 hidden sm:block">{errors.banner_image && (<span className="text-red-500 flex items-center gap-1"><AlertCircle className="w-3.5 h-3.5" /> {errors.banner_image}</span>)} {!errors.banner_image && 'Changes stay local until you save.'}</p>
                            <MorphingSubmitButton processing={processing} recentlySuccessful={recentlySuccessful} hasErrors={Object.keys(errors).length > 0} disabled={!canEditShopSettings} idleLabel="Save Changes" processingLabel="Saving..." savedLabel="Saved" icon={Save} className="ml-auto px-6" />
                        </div>
                    </div>
                </form>
            )}
            {activeTab === 'pickup' && (<div className="flex-1 w-full px-4 py-4 sm:px-6 sm:py-6 lg:px-8"><PickupScheduleSettings schedule={pickupSchedule} locations={locations} canEdit={canEditShopSettings} /></div>)}
            {activeTab === 'locations' && (<div className="flex-1 w-full px-4 py-4 sm:px-6 sm:py-6 lg:px-8"><WorkplaceLocationsManager locations={locations} canEdit={canEditShopSettings} /></div>)}
        </>
    );
}
ShopSettings.layout = (page) => <SellerWorkspaceLayout active="settings">{page}</SellerWorkspaceLayout>;