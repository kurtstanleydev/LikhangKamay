/* global route */
import React, { useState } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import { ShoppingBag, Search, ShoppingCart, User, Heart, Home, LogOut, Settings, Package, Clock, Edit2, Store, Shield, ShieldAlert, MapPin, Bell } from 'lucide-react';
import SlideOverDrawer from '@/Components/SlideOverDrawer';
import UserAvatar from '@/Components/UserAvatar';
export default function MobileDock() {
    const { url } = usePage();
    const { auth, cartCount, sellerSidebar, unreadNotificationCount } = usePage().props;
    const user = auth?.user;
    const [isAccountOpen, setIsAccountOpen] = useState(false);
    const [localCartCount, setLocalCartCount] = useState(() => {
        const cached = localStorage.getItem('lk_cart_count');
        return cached !== null ? parseInt(cached, 10) : (cartCount || 0);
    });
    const [localUnreadNotificationCount, setLocalUnreadNotificationCount] = useState(() => {
        const cached = localStorage.getItem('lk_unread_notifications');
        return cached !== null ? parseInt(cached, 10) : (unreadNotificationCount || 0);
    });
    React.useEffect(() => {
        if (typeof cartCount === 'number') {
            setLocalCartCount(cartCount);
            localStorage.setItem('lk_cart_count', cartCount);
        }
    }, [cartCount]);
    React.useEffect(() => {
        if (typeof unreadNotificationCount === 'number') {
            setLocalUnreadNotificationCount(unreadNotificationCount);
            localStorage.setItem('lk_unread_notifications', unreadNotificationCount);
        }
    }, [unreadNotificationCount]);
    const handleSearchClick = (e) => {
        e.preventDefault();
        window.dispatchEvent(new CustomEvent('toggle-mobile-search'));
    };
    const sellerWorkspaceHref = sellerSidebar?.canAccessWorkspace && sellerSidebar?.defaultRouteName ? route(sellerSidebar.defaultRouteName) : null;
    const workspaceLabel = sellerSidebar?.actorType === 'staff' ? 'Staff Hub' : 'Seller Dashboard';
    const isActive = (path) => url === path || (url?.startsWith(path + '/'));
    React.useEffect(() => {
        const handleOpenAccount = () => { setIsAccountOpen(true); };
        const handleCartAnimate = (e) => {
            const delta = Number(e.detail?.quantity ?? 1);
            setLocalCartCount((prev) => Math.max(0, prev + delta));
        };
        const handleCartCountSync = (e) => {
            if (typeof e.detail?.count === 'number') { setLocalCartCount(Math.max(0, e.detail.count)); }
        };
        const handleNotificationSync = (e) => {
            if (typeof e.detail?.count === 'number') { setLocalUnreadNotificationCount(Math.max(0, e.detail.count)); }
        };
        window.addEventListener('toggle-mobile-account', handleOpenAccount);
        window.addEventListener('cart-add-animate', handleCartAnimate);
        window.addEventListener('cart-count-sync', handleCartCountSync);
        window.addEventListener('notifications-count-sync', handleNotificationSync);
        return () => {
            window.removeEventListener('toggle-mobile-account', handleOpenAccount);
            window.removeEventListener('cart-add-animate', handleCartAnimate);
            window.removeEventListener('cart-count-sync', handleCartCountSync);
            window.removeEventListener('notifications-count-sync', handleNotificationSync);
        };
    }, []);
    return (
        <>
            <div className="mobile-dock fixed bottom-[calc(1.5rem+env(safe-area-inset-bottom,0px))] left-1/2 -translate-x-1/2 z-[60] w-[calc(100%-2rem)] max-w-md md:hidden pointer-events-none transition-all duration-500 ease-in-out">
                <nav className="bg-stone-950/95-xl border border-stone-800/80 rounded-3xl shadow-[0_-8px_30px_rgba(212,163,115,0.15),0_15px_35px_rgba(0,0,0,0.5)] px-4 py-3.5 flex items-center justify-between pointer-events-auto transition-all duration-500">
                    <Link href="/" className={`flex flex-col items-center gap-0.5 transition-all active:scale-90 duration-300 relative pb-1 ${ url === '/' ? 'text-[#D4A373]' : 'text-stone-400 hover:text-white' }`}>
                        <Home size={21} strokeWidth={url === '/' ? 2.5 : 2} />
                        <span className="text-[8px] font-black uppercase tracking-wider">Home</span>
                        {url === '/' && <span className="absolute bottom-0 w-1 h-1 rounded-full bg-[#D4A373] shadow-[0_0_8px_#D4A373]"></span>}
                    </Link>
                    <Link href={route('shop.index')} className={`flex flex-col items-center gap-0.5 transition-all active:scale-90 duration-300 relative pb-1 ${ isActive('/shop') ? 'text-[#D4A373]' : 'text-stone-400 hover:text-white' }`}>
                        <ShoppingBag size={21} strokeWidth={isActive('/shop') ? 2.5 : 2} />
                        <span className="text-[8px] font-black uppercase tracking-wider">Shop</span>
                        {isActive('/shop') && <span className="absolute bottom-0 w-1 h-1 rounded-full bg-[#D4A373] shadow-[0_0_8px_#D4A373]"></span>}
                    </Link>
                    <button onClick={handleSearchClick} className="flex flex-col items-center gap-0.5 transition-all active:scale-90 duration-300 relative pb-1 text-stone-400 hover:text-white"><Search size={21} strokeWidth={2} /> <span className="text-[8px] font-black uppercase tracking-wider">Search</span></button>
                    <Link href={route('cart.index')} className={`flex flex-col items-center gap-0.5 transition-all active:scale-90 duration-300 relative pb-1 ${ isActive('/cart') ? 'text-[#D4A373]' : 'text-stone-400 hover:text-white' }`}>
                        <div className="relative"><ShoppingCart size={21} strokeWidth={isActive('/cart') ? 2.5 : 2} /> {localCartCount > 0 && (<span className="absolute -top-1.5 -right-2.5 flex h-3.5 min-w-[0.875rem] items-center justify-center rounded-full bg-[#D4A373] px-1 text-[7px] font-black leading-none text-stone-950 shadow-sm ring-1 ring-stone-950">{localCartCount}</span>)}</div>
                        <span className="text-[8px] font-black uppercase tracking-wider">Cart</span>
                        {isActive('/cart') && <span className="absolute bottom-0 w-1 h-1 rounded-full bg-[#D4A373] shadow-[0_0_8px_#D4A373]"></span>}
                    </Link>
                    {user ? (
                        <button onClick={() => setIsAccountOpen(true)} className={`flex flex-col items-center gap-0.5 transition-all active:scale-90 duration-300 relative pb-1 ${ isAccountOpen ? 'text-[#D4A373]' : 'text-stone-400 hover:text-white' }`}>
                            <User size={21} strokeWidth={isAccountOpen ? 2.5 : 2} />
                            <span className="text-[8px] font-black uppercase tracking-wider">Account</span>
                            {isAccountOpen && <span className="absolute bottom-0 w-1 h-1 rounded-full bg-[#D4A373] shadow-[0_0_8px_#D4A373]"></span>}
                        </button>
                    ) : (
                        <Link href={route('login')} className={`flex flex-col items-center gap-0.5 transition-all active:scale-90 duration-300 relative pb-1 ${ isActive('/login') ? 'text-[#D4A373]' : 'text-stone-400 hover:text-white' }`}>
                            <User size={21} strokeWidth={isActive('/login') ? 2.5 : 2} />
                            <span className="text-[8px] font-black uppercase tracking-wider">Login</span>
                            {isActive('/login') && <span className="absolute bottom-0 w-1 h-1 rounded-full bg-[#D4A373] shadow-[0_0_8px_#D4A373]"></span>}
                        </Link>
                    )}
                </nav>
            </div>
            {user && (
                <SlideOverDrawer show={isAccountOpen} onClose={() => setIsAccountOpen(false)} title="Account" widthClass="max-w-[260px]" position="right">
                    <div className="flex flex-col -m-6 divide-y divide-stone-200/50 bg-[#FAF7F2] h-full min-h-screen">
                        <div className="flex items-center gap-3 px-5 py-6 bg-stone-900/5 border-b border-stone-250/20">
                            <UserAvatar user={user} className="h-10 w-10 border border-stone-300 shadow-sm" />
                            <div className="min-w-0"><p className="text-xs font-black text-stone-900 truncate leading-tight">{user.name || 'Artisan'}</p> <p className="text-[10px] font-semibold text-stone-500 truncate leading-tight mt-1">{user.email}</p></div>
                        </div>
                        <div className="p-3 space-y-4">
                            <div className="space-y-0.5">
                                <p className="px-3 mb-1.5 text-[9px] font-black uppercase tracking-widest text-stone-400">Shopping</p>
                                <MenuLink href={route('notifications.index')} icon={Bell} label="Notifications" onClick={() => setIsAccountOpen(false)} badge={localUnreadNotificationCount > 0 ? ( <span className="flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-clay-500 px-1 text-[9px] font-bold text-white shadow-sm">{localUnreadNotificationCount > 99 ? '99+' : localUnreadNotificationCount}</span> ) : null} />
                                <MenuLink href={route('my-orders.index')} icon={Package} label="Purchases" onClick={() => setIsAccountOpen(false)} />
                                <MenuLink href={route('saved.index')} icon={Heart} label="Saved Items" onClick={() => setIsAccountOpen(false)} />
                                <MenuLink href={route('buyer.reviews')} icon={Edit2} label="My Reviews" onClick={() => setIsAccountOpen(false)} />
                            </div>
                            <div className="space-y-0.5"><p className="px-3 mb-1.5 text-[9px] font-black uppercase tracking-widest text-stone-400">Settings</p> <MenuLink href={route('profile.edit')} icon={Settings} label="Profile Details" onClick={() => setIsAccountOpen(false)} /> <MenuLink href={route('profile.edit') + '?tab=addresses'} icon={MapPin} label="Addresses" onClick={() => setIsAccountOpen(false)} /></div>
                            {(user.role === 'super_admin' || user.role === 'admin') && (
                                <div className="space-y-0.5 pt-1">
                                    <p className="px-3 mb-1.5 text-[9px] font-black uppercase tracking-widest text-stone-400">Admin</p>
                                    <Link href={route('admin.dashboard')} className="flex items-center gap-3 px-3 py-2.5 text-xs font-black text-stone-700 bg-stone-100/80 hover:bg-stone-200/80 rounded-xl transition-all border border-stone-200/55 shadow-sm" onClick={() => setIsAccountOpen(false)}>
                                        <Shield size={14} className="text-stone-600" />
                                        Admin Dashboard
                                    </Link>
                                    <Link href={route('admin.compliance')} className="flex items-center gap-3 px-3 py-2.5 text-xs font-black text-stone-700 hover:bg-stone-200/80 rounded-xl transition-all border border-transparent hover:border-stone-200/50" onClick={() => setIsAccountOpen(false)}>
                                        <ShieldAlert size={14} className="text-stone-400" />
                                        Content Safety
                                    </Link>
                                </div>
                            )}
                            {(sellerWorkspaceHref || (user.role === 'artisan' && user.artisan_status === 'pending')) && (
                                <div className="space-y-0.5 pt-1">
                                    <p className="px-3 mb-1.5 text-[9px] font-black uppercase tracking-widest text-stone-400">Workspace</p>
                                    {sellerWorkspaceHref && (
                                        <Link href={sellerWorkspaceHref} className="flex items-center gap-3 px-3 py-2.5 text-xs font-black text-clay-700 bg-clay-50/80 hover:bg-clay-100/80 rounded-xl transition-all border border-clay-100/50 shadow-sm" onClick={() => setIsAccountOpen(false)}>
                                            <ShoppingBag size={14} className="text-clay-600" />
                                            {workspaceLabel}
                                        </Link>
                                    )}
                                    {user.role === 'artisan' && user.artisan_status === 'pending' && (<MenuLink href={route('artisan.pending')} icon={Clock} label="Application Status" onClick={() => setIsAccountOpen(false)} className="text-amber-700 font-bold bg-amber-50/50 border border-amber-100" />)}
                                </div>
                            )}
                            <div className="pt-2"><Link href={route('logout')} method="post" as="button" className="flex w-full items-center gap-3 px-3 py-2.5 text-xs font-black text-rose-600 hover:bg-rose-50 rounded-xl transition-colors border border-transparent active:border-rose-100"><LogOut size={14} /> Sign Out</Link></div>
                        </div>
                    </div>
                </SlideOverDrawer>
            )}
        </>
    );
}
const MenuLink = ({ href, icon: Icon, label, onClick, className = "", badge = null }) => (
    <Link href={href} className={`flex items-center justify-between px-3 py-2.5 text-xs font-black text-stone-600 hover:text-stone-950 hover:bg-white hover:shadow-sm rounded-xl transition-all border border-transparent hover:border-stone-200/50 ${className}`} onClick={onClick}>
        <div className="flex items-center gap-3 min-w-0"><Icon size={14} className="text-stone-400 shrink-0" /> <span className="truncate">{label}</span></div>
        {badge}
    </Link>
);