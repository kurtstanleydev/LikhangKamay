import { Fragment } from 'react';
import { Dialog, DialogPanel, Transition, TransitionChild } from '@headlessui/react';
import { X } from 'lucide-react';
export default function SlideOverDrawer({
    show = false,
    isOpen,
    onClose,
    title,
    subtitle,
    children,
    footer = null,
    widthClass = 'max-w-md', // Default to medium width, can be overridden with 'max-w-2xl', etc.
    bodyClassName = 'relative flex-1 overflow-y-auto custom-scrollbar p-6',
    heightClass = 'max-h-[85vh]', // Default bottom sheet height on mobile/tablet
    position = 'bottom' // 'bottom' (bottom sheet on mobile, right on desktop) or 'right' (right drawer on all screens)
}) {
    const isVisible = Boolean(show || isOpen);
    const isRight = position === 'right';
    const panelClass = isRight ? `h-full w-screen ${widthClass}` : `w-full lg:h-full lg:w-screen lg:max-h-none ${heightClass} ${widthClass}`;
    const innerClass = isRight ? 'rounded-l-2xl h-full' : 'rounded-t-2xl lg:rounded-t-none lg:h-full';
    return (
        <Transition show={isVisible} as={Fragment}>
            <Dialog as="div" className="relative z-[120]" onClose={onClose}>
                <TransitionChild as={Fragment} enter="transition-opacity ease-snappy duration-[240ms]" enterFrom="opacity-0" enterTo="opacity-100" leave="transition-opacity ease-snappy duration-[180ms]" leaveFrom="opacity-100" leaveTo="opacity-0"><div className="fixed inset-0 bg-stone-900/40 backdrop-blur-[2px]" /></TransitionChild>
                <div className="fixed inset-0 overflow-hidden">
                    <div className="absolute inset-0 overflow-hidden">
                        <div className={`pointer-events-none fixed ${
                            isRight 
                                ? 'inset-y-0 right-0 left-auto flex max-w-full pl-10 items-stretch justify-end' 
                                : 'inset-0 flex items-end justify-center lg:inset-y-0 lg:right-0 lg:left-auto lg:max-w-full lg:pl-10 lg:sm:pl-16 lg:items-stretch lg:justify-end'
                        }`}>
                            <TransitionChild
                                as={Fragment}
                                enter="transform transition-transform duration-[280ms] ease-drawer"
                                enterFrom={isRight ? 'translate-x-full' : 'translate-y-full lg:translate-y-0 lg:translate-x-full'}
                                enterTo={isRight ? 'translate-x-0' : 'translate-y-0 lg:translate-x-0'}
                                leave="transform transition-transform duration-200 ease-drawer"
                                leaveFrom={isRight ? 'translate-x-0' : 'translate-y-0 lg:translate-x-0'}
                                leaveTo={isRight ? 'translate-x-full' : 'translate-y-full lg:translate-y-0 lg:translate-x-full'}
                            >
                                <DialogPanel className={`pointer-events-auto flex flex-col ${panelClass}`}>
                                    <div className={`flex flex-col flex-1 min-h-0 bg-white shadow-2xl ${innerClass}`}>
                                        {title && (
                                            <div className="flex items-center justify-between border-b border-stone-100 px-6 py-5 shrink-0">
                                                <div><h2 className="text-lg font-bold text-stone-900 tracking-tight">{title}</h2> {subtitle && (<p className="mt-0.5 text-xs text-stone-500 font-medium">{subtitle}</p>)}</div>
                                                <button type="button" className="rounded-full p-2 text-stone-400 hover:bg-stone-100 hover:text-stone-600 transition-colors focus:outline-none focus:ring-2 focus:ring-clay-500/50 min-h-[44px] min-w-[44px] flex items-center justify-center" onClick={onClose}><span className="sr-only">Close panel</span> <X size={20} aria-hidden="true" /></button>
                                            </div>
                                        )}
                                        <div className={bodyClassName}>{children}</div>
                                        {footer && (<div className={`border-t border-stone-100 bg-stone-50/50 px-6 shrink-0 ${isRight ? 'py-4' : 'py-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] lg:pb-4'}`}>{footer}</div>)}
                                    </div>
                                </DialogPanel>
                            </TransitionChild>
                        </div>
                    </div>
                </div>
            </Dialog>
        </Transition>
    );
}