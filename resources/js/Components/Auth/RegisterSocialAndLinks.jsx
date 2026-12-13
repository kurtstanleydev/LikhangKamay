/* global route */
import React from 'react';
import { motion } from 'framer-motion';
import { Link } from '@inertiajs/react';
import { User, Store, Truck, ArrowRight } from 'lucide-react';
import GoogleAuthButton from '@/Components/Auth/GoogleAuthButton';

export default function RegisterSocialAndLinks({ itemVariants }) {
    return (
        <>
            {/* Social Signup Section */}
            <GoogleAuthButton
                href="/auth/google"
                dividerLabel="Or sign up with"
                dividerBgClass="bg-white"
                itemVariants={itemVariants}
            />

            {/* Footer Navigation */}
            <motion.div 
                variants={itemVariants}
                className="mt-10 pt-6 border-t border-stone-100 space-y-3"
            >
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full">
                    <Link 
                        href={route('login')}
                        className="group flex items-center justify-center gap-2 text-xs font-bold text-stone-600 bg-stone-50 border border-stone-200 px-5 py-3 rounded-xl hover:bg-stone-100 hover:border-stone-300 transition-all duration-300 shadow-sm hover:shadow uppercase tracking-wider whitespace-nowrap"
                    >
                        <User size={14} className="text-stone-400 group-hover:text-stone-600 transition-colors group-hover:scale-110" />
                        <span>Log in</span>
                    </Link>
                    
                    <Link 
                        href="/artisan/register" 
                        className="group flex items-center justify-center gap-2 text-xs font-bold text-clay-700 bg-clay-50 border border-clay-200 px-5 py-3 rounded-xl hover:bg-clay-100 hover:border-clay-300 transition-all duration-300 shadow-sm hover:shadow uppercase tracking-wider whitespace-nowrap"
                    >
                        <Store size={14} className="text-clay-500 group-hover:text-clay-700 transition-colors group-hover:scale-110" />
                        <span>Become an Artisan</span>
                    </Link>
                </div>

                {/* Supplier Registration Link Card */}
                <Link
                    href={route('supplier.register')}
                    className="group flex items-center justify-between gap-3 text-xs font-semibold text-stone-700 bg-stone-50 border border-stone-200/80 p-3.5 rounded-xl hover:bg-stone-100 hover:border-stone-300 transition-all duration-300 shadow-sm"
                >
                    <div className="flex items-center gap-2.5 min-w-0">
                        <div className="p-2 rounded-lg bg-amber-100/70 text-amber-800 shrink-0">
                            <Truck size={15} />
                        </div>
                        <div className="text-left min-w-0">
                            <div className="font-bold text-stone-900 text-xs truncate">Sell Raw Materials or Equipment?</div>
                        </div>
                    </div>
                    <span className="flex items-center gap-1 text-amber-800 font-bold text-xs shrink-0 group-hover:translate-x-0.5 transition-transform">
                        <span>Register as Supplier</span>
                        <ArrowRight size={13} />
                    </span>
                </Link>
            </motion.div>
        </>
    );
}
