/* global route */
import React, { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ShoppingCart } from 'lucide-react';
import useNetworkStatus from '@/hooks/useNetworkStatus';
import MiniCartDrawer from '@/Components/Buyer/MiniCartDrawer';
export default function BuyerCartDropdown({ localCartCount = 0, isMobile = false }) {
    const { canPrefetch } = useNetworkStatus();
    const { url, props } = usePage();
    const [drawerOpen, setDrawerOpen] = useState(false);
    const isAuthenticated = Boolean(props?.auth?.user);
    const isOnCartPage = typeof url === 'string' && url.startsWith('/cart');
    if (isMobile) {
        if (!isAuthenticated || isOnCartPage) {
            return (
                <Link href={isAuthenticated ? route('cart.index') : route('login')} className={`min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full relative transition-transform duration-150 active:scale-90 ${ isOnCartPage ? 'text-clay-600 bg-clay-50/70' : 'text-stone-500 hover:text-clay-600 hover:bg-stone-50' }`} id="mobile-cart-icon-nav" aria-label={isAuthenticated ? 'View Cart' : 'Log in to view cart'}>
                    <ShoppingCart size={20} strokeWidth={2} className="cart-icon-svg" />
                    {isAuthenticated && localCartCount > 0 && (<span className="absolute top-1.5 right-1.5 flex h-3.5 min-w-[14px] items-center justify-center rounded-full bg-clay-600 text-[8px] font-black text-white shadow-sm ring-2 ring-white cart-badge">{localCartCount}</span>)}
                </Link>
            );
        }
        return (
            <>
                <button type="button" onClick={() => setDrawerOpen(true)} className="min-w-[44px] min-h-[44px] flex items-center justify-center text-stone-500 hover:text-clay-600 active:scale-90 transition-transform duration-150 rounded-full hover:bg-stone-50 relative" id="mobile-cart-icon-nav" aria-label="Open Mini Cart">
                    <ShoppingCart size={20} strokeWidth={2} className="cart-icon-svg" />
                    {localCartCount > 0 && (<span className="absolute top-1.5 right-1.5 flex h-3.5 min-w-[14px] items-center justify-center rounded-full bg-clay-600 text-[8px] font-black text-white shadow-sm ring-2 ring-white cart-badge">{localCartCount}</span>)}
                </button>
                <MiniCartDrawer show={drawerOpen} onClose={() => setDrawerOpen(false)} />
            </>
        );
    }
    if (!isAuthenticated || isOnCartPage) {
        return (
            <Link
                id="navbar-cart-icon"
                href={isAuthenticated ? route('cart.index') : route('login')}
                prefetch={canPrefetch ? 'hover' : false}
                className={`inline-flex items-center justify-center p-2 rounded-full transition-[color,background-color,transform] duration-150 active:scale-[0.95] group relative ${ isOnCartPage ? 'text-clay-600 bg-clay-50' : 'text-gray-400 hover:text-clay-600 hover:bg-clay-50' }`}
                aria-label={isAuthenticated ? 'View Shopping Cart' : 'Log in to view shopping cart'}
            >
                <div className="relative inline-flex">
                    <ShoppingCart size={20} className="group-hover:scale-110 transition-transform duration-150 cart-icon-svg" />
                    {isAuthenticated && localCartCount > 0 && (<span className="absolute -top-1 -right-1.5 flex h-[15px] min-w-[15px] items-center justify-center rounded-full border-2 border-white bg-red-500 px-1 text-[8px] font-bold leading-none text-white shadow-sm transition-transform duration-200 cart-badge">{localCartCount}</span>)}
                </div>
            </Link>
        );
    }
    return (
        <>
            <button type="button" id="navbar-cart-icon" onClick={() => setDrawerOpen(true)} className="inline-flex items-center justify-center p-2 text-gray-400 hover:text-clay-600 hover:bg-clay-50 rounded-full transition-[color,background-color,transform] duration-150 active:scale-[0.95] group relative" aria-label="Open Mini Cart">
                <div className="relative inline-flex">
                    <ShoppingCart size={20} className="group-hover:scale-110 transition-transform duration-150 cart-icon-svg" />
                    {localCartCount > 0 && (<span className="absolute -top-1 -right-1.5 flex h-[15px] min-w-[15px] items-center justify-center rounded-full border-2 border-white bg-red-500 px-1 text-[8px] font-bold leading-none text-white shadow-sm transition-transform duration-200 cart-badge">{localCartCount}</span>)}
                </div>
            </button>
            <MiniCartDrawer show={drawerOpen} onClose={() => setDrawerOpen(false)} />
        </>
    );
}