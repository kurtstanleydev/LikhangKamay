import React from 'react';
import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import { motion } from '@/lib/motion';
export default function GuestLayout({ children, image, quote, quoteAuthor, eyebrow, title }) {
    const bgImage = image || "https://images.unsplash.com/photo-1493106641515-6b5631de4bb9?q=80&w=1969&auto=format&fit=crop";
    return (
        <div className="fixed inset-0 z-50 flex items-stretch font-sans overflow-hidden bg-stone-950">
            <motion.div initial={{ opacity: 0, x: -30 }} className="hidden lg:flex lg:w-1/2 relative bg-stone-900 flex-col justify-between p-12 overflow-hidden border-r border-stone-800">
                <img src={bgImage} alt="Artisan Craft" className="absolute inset-0 w-full h-full object-cover opacity-35 mix-blend-luminosity scale-105 hover:scale-100 transition-transform duration-10000 ease-out" onError={(e) => { e.target.style.opacity = 0; }} />
                <div className="absolute inset-0 bg-gradient-to-t from-stone-950 via-stone-900/60 to-clay-950/20 z-10"></div>
                <div className="absolute inset-0 bg-[radial-gradient(circle_at_bottom_left,rgba(215,108,61,0.15),transparent_50%)] z-10"></div>
                <div className="relative z-20 flex items-center gap-3"><div className="bg-white/5 border border-white/10 p-2.5 rounded-xl shadow-inner"> <img src="/images/logo.png" alt="Logo" className="w-5 h-5 object-contain" onError={(e) => { e.currentTarget.style.display = 'none'; }} /></div>
                    <span className="font-serif font-bold text-xl tracking-wider text-amber-50">LikhangKamay</span>
                </div>
                <div className="relative z-20 my-auto max-w-lg">
                    <span className="text-[10px] font-sans tracking-[0.25em] uppercase text-clay-400 font-bold mb-3 block">{eyebrow || 'Artisan Craftsmanship'}</span>
                    <h2 className="font-serif text-5xl font-bold text-white leading-[1.15] mb-6 tracking-tight">
                        {title || (
                            <>
                                Earth shaped by hand, <br/>
                                fired by soul.
                            </>
                        )}
                    </h2>
                    <div className="h-px w-20 bg-clay-500/50 mb-6"></div>
                </div>
                <div className="relative z-20 bg-white/[0.03]-xl border border-white/[0.08] p-6 rounded-2xl max-w-md shadow-2xl">
                    <blockquote className="font-serif text-lg leading-relaxed italic text-stone-200 mb-4">"{quote || 'Crafting the future of local pottery.'}"</blockquote>
                    <div className="flex items-center gap-3"><div className="h-0.5 w-4 bg-clay-500"></div> <p className="text-[10px] uppercase tracking-[0.2em] text-clay-400 font-bold">{quoteAuthor || 'LikhangKamay'}</p></div>
                </div>
            </motion.div>
            <motion.div initial={{ opacity: 0 }} className="w-full lg:w-1/2 bg-[#FAF7F2] flex flex-col relative overflow-y-auto px-6 sm:px-12 lg:px-20 py-12 auth-scroll-container">
                <div className="absolute inset-0 overflow-hidden pointer-events-none"><div className="absolute top-[20%] right-[-10%] w-[35rem] h-[35rem] rounded-full bg-clay-500/[0.06] blur-[120px] mix-blend-multiply animate-pulse" style={{ animationDuration: '8s' }}></div> <div className="absolute bottom-[10%] left-[-10%] w-[30rem] h-[30rem] rounded-full bg-clay-100/30 blur-[100px] mix-blend-multiply"></div></div>
                <style dangerouslySetInnerHTML={{ __html: `
                    .auth-scroll-container::-webkit-scrollbar { display: none; }
                `}} />
                <Link href="/" className="absolute top-6 right-6 p-2.5 text-stone-400 hover:text-stone-900 hover:bg-stone-100/50 rounded-full transition-all duration-300 active:scale-95 z-30 border border-stone-200/40 shadow-sm bg-white/50" title="Close"><X size={18} /></Link>
                <div className="w-full max-w-md mx-auto relative z-10 my-auto">
                    <div className="lg:hidden flex flex-col items-center mb-8 justify-center text-center">
                        <div className="flex items-center gap-2.5 mb-2"><div className="bg-clay-50 border border-clay-100/50 p-2 rounded-xl shadow-sm"> <img src="/images/logo.png" alt="Logo" className="w-5 h-5 object-contain" onError={(e) => { e.currentTarget.style.display = 'none'; }} /></div>
                            <span className="font-serif font-bold text-xl tracking-wider text-stone-900">LikhangKamay</span>
                        </div>
                        <div className="h-0.5 w-10 bg-clay-500/30 rounded-full"></div>
                    </div>
                    {children}
                </div>
            </motion.div>
        </div>
    );
}