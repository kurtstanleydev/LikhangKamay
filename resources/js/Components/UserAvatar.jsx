import React, { useState } from 'react';
import { Crown, Sparkles } from 'lucide-react';
import { resolveImageUrl } from '@/lib/media';
export default function UserAvatar({ user, className = 'w-9 h-9' }) {
    const [hasError, setHasError] = useState(false);
    if (!user) return null;
    const plan = user.effective_premium_tier || user.premium_tier || user.subscription_plan || 'free';
    const isSellerOwner = user.role === 'artisan';
    const isPremium = isSellerOwner && plan === 'premium';
    const isElite = isSellerOwner && plan === 'super_premium';
    const isOnTrial = Boolean(user.is_on_trial);
    const avatarBaseSrc = resolveImageUrl(user.avatar_url || user.avatar, null);
    const avatarVersion = user.avatar_updated_at || null;
    const avatarSrc = avatarBaseSrc && avatarVersion ? `${avatarBaseSrc}${avatarBaseSrc.includes('?') ? '&' : '?'}v=${encodeURIComponent(avatarVersion)}` : avatarBaseSrc;
    const tooltipTitle = isElite ? 'Elite Subscription Plan' : isPremium ? (isOnTrial ? 'Premium Introductory Trial' : 'Premium Subscription Plan') : undefined;
    return (
        <div className="relative inline-flex shrink-0" title={tooltipTitle}>
            {isPremium && (<div className="absolute -top-2 -right-1.5 z-10 rotate-[15deg] text-amber-500"><Crown size={16} strokeWidth={2.5} className="fill-amber-400" /></div>)}
            {isElite && (<div className="absolute -top-2 -right-1.5 z-10 rotate-[15deg] text-violet-500"><Sparkles size={14} strokeWidth={2.5} className="fill-violet-400" /></div>)}
            <div className={`rounded-full bg-stone-100 flex items-center justify-center text-stone-700 font-bold uppercase overflow-hidden aspect-square shrink-0 ${isElite || isPremium ? 'ring-2 ring-offset-2' : ''} ${isElite ? 'ring-violet-500' : isPremium ? 'ring-amber-500' : ''} ${className}`}>
                {avatarSrc && !hasError ? (
                    <img src={avatarSrc} alt={user.shop_name || user.name} className="w-full h-full object-cover rounded-full aspect-square block" loading="lazy" decoding="async" onError={() => setHasError(true)} />
                ) : (
                    (user.shop_name || user.name || 'A').charAt(0)
                )}
            </div>
        </div>
    );
}