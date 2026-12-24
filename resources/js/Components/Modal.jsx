import React from 'react';
import { Dialog, DialogPanel, Transition, TransitionChild } from '@headlessui/react';
import { useMediaQuery } from '@/hooks/useMediaQuery';
export default function Modal({ children, show = false, maxWidth = '2xl', closeable = true, bottomSheet = true, panelClassName = 'bg-white', onClose = () => {}, afterLeave = () => {} }) {
    const close = () => {
        if (closeable) { onClose(); }
    };
    const isMobile = useMediaQuery('(max-width: 639px)');
    const effectiveBottomSheet = bottomSheet || isMobile;
    const maxWidthClass = {
        sm: 'sm:max-w-sm',
        md: 'sm:max-w-md',
        lg: 'sm:max-w-lg',
        xl: 'sm:max-w-xl',
        '2xl': 'sm:max-w-2xl',
        '3xl': 'sm:max-w-3xl',
        '4xl': 'sm:max-w-4xl',
        '5xl': 'sm:max-w-5xl',
        '6xl': 'sm:max-w-6xl',
        '7xl': 'sm:max-w-7xl',
    }[maxWidth] || 'sm:max-w-2xl';
    return (
        <Transition show={show} leave="duration-150 ease-snappy" afterLeave={afterLeave}>
            <Dialog as="div" id="modal" className={`fixed inset-0 z-[150] flex transform p-0 sm:px-4 sm:py-4 justify-center ${effectiveBottomSheet ? 'items-end sm:items-center' : 'items-center overflow-y-auto px-3 py-3'}`} onClose={close}>
                <TransitionChild as={React.Fragment} enter="transition-opacity ease-snappy duration-200" enterFrom="opacity-0" enterTo="opacity-100" leave="transition-opacity ease-snappy duration-150" leaveFrom="opacity-100" leaveTo="opacity-0"><div onClick={close} className="fixed inset-0 bg-stone-900/60 backdrop-blur-sm" /></TransitionChild>
                <TransitionChild
                    as={React.Fragment}
                    enter={`transition-[opacity,transform] ${effectiveBottomSheet ? 'ease-drawer duration-[240ms]' : 'ease-snappy duration-200'}`}
                    enterFrom={`opacity-0 ${effectiveBottomSheet ? 'translate-y-8 sm:translate-y-0 sm:scale-[0.96]' : 'translate-y-3 sm:translate-y-0 sm:scale-[0.96]'}`}
                    enterTo="opacity-100 translate-y-0 sm:scale-100"
                    leave={`transition-[opacity,transform] ${effectiveBottomSheet ? 'ease-drawer duration-150' : 'ease-snappy duration-[140ms]'}`}
                    leaveFrom="opacity-100 translate-y-0 sm:scale-100"
                    leaveTo={`opacity-0 ${effectiveBottomSheet ? 'translate-y-8 sm:translate-y-0 sm:scale-[0.96]' : 'translate-y-3 sm:translate-y-0 sm:scale-[0.96]'}`}
                >
                    <DialogPanel className={`relative transform overflow-y-auto ${panelClassName} shadow-2xl max-h-[92vh] sm:rounded-2xl sm:mx-auto sm:w-full ${maxWidthClass} ${effectiveBottomSheet ? 'rounded-t-[2.5rem] sm:rounded-2xl w-full pb-[calc(env(safe-area-inset-bottom,0px)+0.75rem)] sm:pb-0' : 'w-full mx-4 sm:mx-auto rounded-2xl'}`}>
                        {effectiveBottomSheet && (<div className="sm:hidden w-full flex justify-center pt-3 pb-1"><div className="w-12 h-1.5 bg-stone-400/40 rounded-full" /></div>)}
                        {children}
                    </DialogPanel>
                </TransitionChild>
            </Dialog>
        </Transition>
    );
}