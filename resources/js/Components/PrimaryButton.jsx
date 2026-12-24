export default function PrimaryButton({ className = '', disabled, children, type = 'submit', ...props }) {
    return (
        <button
            type={type}
            {...props}
            className={
                `inline-flex items-center rounded-xl border border-transparent bg-clay-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition-[background-color,box-shadow,transform] duration-150 ease-snappy hover:bg-clay-700 hover:shadow-md focus:bg-clay-700 focus:outline-none focus:ring-2 focus:ring-clay-500 focus:ring-offset-2 active:bg-clay-800 active:shadow-sm active:scale-[0.97] disabled:active:scale-100 ${
                    disabled ? 'opacity-40 cursor-not-allowed' : ''
                } ` + className
            }
            disabled={disabled}
        >
            {children}
        </button>
    );
}