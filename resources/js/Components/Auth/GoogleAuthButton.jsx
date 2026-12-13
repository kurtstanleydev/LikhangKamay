import React, { useState } from 'react';
import { motion } from 'framer-motion';
import { Loader2 } from 'lucide-react';

export default function GoogleAuthButton({
    href,
    dividerLabel = 'Or continue with',
    dividerBgClass = 'bg-[#FAF7F2]',
    itemVariants,
    className = 'mt-8 flex flex-col items-center',
    dividerSpacingClass = 'mb-6',
}) {
    const [isGoogleSigningIn, setIsGoogleSigningIn] = useState(false);

    return (
        <motion.div variants={itemVariants} className={className}>
            <div className={`relative w-full ${dividerSpacingClass}`}>
                <div className="absolute inset-0 flex items-center">
                    <div className="w-full h-px bg-stone-200/60" />
                </div>
                <div className="relative flex justify-center text-xs">
                    <span className={`px-4 ${dividerBgClass} text-stone-400 font-bold uppercase tracking-widest text-[9px]`}>
                        {dividerLabel}
                    </span>
                </div>
            </div>

            <a
                href={href}
                onClick={() => setIsGoogleSigningIn(true)}
                className="group flex items-center justify-center gap-3 px-6 py-2.5 border border-stone-200/80 rounded-full bg-white hover:bg-stone-50 hover:border-stone-400 transition-all duration-300 active:scale-[0.98] shadow-sm hover:shadow"
            >
                {isGoogleSigningIn ? (
                    <>
                        <Loader2 size={14} className="animate-spin text-stone-500" />
                        <span className="text-[10px] font-bold uppercase tracking-widest text-stone-500">Connecting...</span>
                    </>
                ) : (
                    <>
                        <img
                            src="/images/google-icon.svg"
                            className="w-4 h-4 group-hover:scale-110 transition-transform duration-300"
                            alt="Google"
                            onError={(e) => {
                                e.currentTarget.style.display = 'none';
                            }}
                        />
                        <span className="text-[10px] font-bold uppercase tracking-widest text-stone-600 group-hover:text-stone-900 transition-colors">
                            Google Account
                        </span>
                    </>
                )}
            </a>
        </motion.div>
    );
}
