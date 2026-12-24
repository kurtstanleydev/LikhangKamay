import { useState, createContext, useContext, useEffect, Fragment } from 'react';
import { Link, router } from '@inertiajs/react';
import { Transition } from '@headlessui/react';
export const DropDownContext = createContext(null);
const Dropdown = ({ children }) => {
    const [open, setOpen] = useState(false);
    const toggleOpen = () => { setOpen((previousState) => !previousState); };
    useEffect(() => {
        const unbind = router.on('navigate', () => { setOpen(false); });
        return () => unbind();
    }, []);
    useEffect(() => {
        const handleKeyDown = (e) => {
            if (e.key === 'Escape') { setOpen(false); }
        };
        if (open) { window.addEventListener('keydown', handleKeyDown); }
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [open]);
    return (<DropDownContext.Provider value={{ open, setOpen, toggleOpen }}><div className="relative">{children}</div></DropDownContext.Provider>);
};
const Trigger = ({ children }) => {
    const { open, setOpen, toggleOpen } = useContext(DropDownContext);
    return (
        <>
            <div onClick={toggleOpen}>{children}</div>
            {open && <div className="fixed inset-0 z-40" onClick={() => setOpen(false)}></div>}
        </>
    );
};
const Content = ({ align = 'right', width = '48', contentClasses = 'py-1 bg-white', children }) => {
    const { open, setOpen } = useContext(DropDownContext);
    let alignmentClasses = 'origin-top mt-2';
    if (align === 'left') alignmentClasses = 'origin-top-left left-0 mt-2';
    else if (align === 'right') alignmentClasses = 'origin-top-right right-0 mt-2';
    else if (align === 'top-left') alignmentClasses = 'origin-bottom-left bottom-full mb-2 left-0';
    else if (align === 'top-right') alignmentClasses = 'origin-bottom-right bottom-full mb-2 right-0';
    else if (align === 'top') alignmentClasses = 'origin-bottom bottom-full mb-2';
    let widthClasses = '';
    if (width === '48') widthClasses = 'w-48';
    else if (width === '56') widthClasses = 'w-56';
    else if (width === '60') widthClasses = 'w-60';
    else if (width === '64') widthClasses = 'w-64';
    else if (width === '80') widthClasses = 'w-80';
    else if (width !== 'custom') widthClasses = width;
    return (
        <Transition as={Fragment} show={open} enter="transition-[opacity,transform] ease-snappy duration-[180ms]" enterFrom="opacity-0 scale-[0.96] translate-y-1" enterTo="opacity-100 scale-100 translate-y-0" leave="transition-[opacity,transform] ease-snappy duration-[120ms]" leaveFrom="opacity-100 scale-100 translate-y-0" leaveTo="opacity-0 scale-[0.96] translate-y-1">
            <div className={`absolute z-50 rounded-2xl shadow-xl border border-gray-100 bg-white overflow-hidden ${alignmentClasses} ${widthClasses}`} onClick={() => setOpen(false)}>
                <div className={`rounded-2xl ` + contentClasses}>{children}</div>
            </div>
        </Transition>
    );
};
const DropdownLink = ({ className = '', children, onClick, ...props }) => {
    const context = useContext(DropDownContext);
    const handleClick = (e) => {
        if (context?.setOpen) { context.setOpen(false); }
        if (onClick) { onClick(e); }
    };
    return (<Link {...props} onClick={handleClick} className={ 'block w-full px-4 py-2 text-left text-sm leading-5 text-gray-700 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 transition duration-150 ease-in-out ' + className }>{children}</Link>);
};
Dropdown.Trigger = Trigger;
Dropdown.Content = Content;
Dropdown.Link = DropdownLink;
export default Dropdown;