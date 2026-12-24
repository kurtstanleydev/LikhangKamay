import React, { useEffect, useRef, useState } from 'react';
/**
 * ProgressiveImage
 * Displays a subtle warm-stone shimmer placeholder until the image finishes loading,
 * then fades in cleanly (180ms ease-snappy) without layout shift or pop-in flash.
 */
export default function ProgressiveImage({ src, alt = '', className = '', wrapperClassName = '', fallbackSrc = '/images/placeholder.svg', loading = 'lazy', decoding = 'async', onError, ...props }) {
    const imgRef = useRef(null);
    const [loadedSrc, setLoadedSrc] = useState(null);
    const [erroredSrc, setErroredSrc] = useState(null);
    const activeSrc = erroredSrc === src ? fallbackSrc : (src || fallbackSrc);
    const isLoaded = loadedSrc === activeSrc;
    useEffect(() => {
        if (imgRef.current && imgRef.current.complete && imgRef.current.naturalWidth > 0) { setLoadedSrc(activeSrc); }
    }, [activeSrc]);
    return (
        <div className={`relative h-full w-full overflow-hidden bg-stone-100 ${wrapperClassName}`.trim()}>
            {!isLoaded && (<div aria-hidden="true" className="absolute inset-0 bg-gradient-to-r from-stone-100 via-stone-200/60 to-stone-100 animate-pulse" />)}
            <img ref={imgRef} src={activeSrc} alt={alt} loading={loading} decoding={decoding} onLoad={() => setLoadedSrc(activeSrc)} onError={(e) => { if (erroredSrc !== src) { setErroredSrc(src); setLoadedSrc(fallbackSrc); } else { setLoadedSrc(activeSrc); } if (onError) onError(e); }} className={`${className} transition-opacity duration-200 ease-snappy ${isLoaded ? 'opacity-100' : 'opacity-0'}`.trim()} {...props} />
        </div>
    );
}