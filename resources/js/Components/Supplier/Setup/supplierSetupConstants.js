// Fast client-side selfie downscaler to ensure lightweight base64 payload (<80KB)
export const compressSelfieDataUrl = (dataUrl, maxDim = 640, quality = 0.82) => {
    if (!dataUrl || typeof window === 'undefined' || typeof document === 'undefined') {
        return Promise.resolve(dataUrl);
    }
    return new Promise((resolve) => {
        const img = new Image();
        img.onload = () => {
            let width = img.width;
            let height = img.height;
            if (width > maxDim || height > maxDim) {
                if (width > height) {
                    height = Math.round((height * maxDim) / width);
                    width = maxDim;
                } else {
                    width = Math.round((width * maxDim) / height);
                    height = maxDim;
                }
            }
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, width);
            canvas.height = Math.max(1, height);
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                resolve(dataUrl);
                return;
            }
            ctx.drawImage(img, 0, 0, width, height);
            resolve(canvas.toDataURL('image/jpeg', quality));
        };
        img.onerror = () => resolve(dataUrl);
        img.src = dataUrl;
    });
};

export const formatFileSize = (bytes) => {
    if (!bytes) return '';
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

// Bounding box for Cavite and Greater Manila Area (NCR, Laguna, Rizal, Bulacan, Batangas)
export const REGIONAL_SUPPLIER_BOUNDS = [
    [13.50, 120.45], // South-West (Batangas / Coast)
    [15.30, 121.65], // North-East (Bulacan / Rizal border)
];

export const MAX_UPLOAD_BYTES = 4 * 1024 * 1024; // 4MB Client-side Vercel serverless limit guard

export const DOCUMENT_DEFINITIONS = [
    {
        id: 'business_permit',
        label: "Mayor's / Business Permit",
        badge: 'Required',
        badgeColor: 'text-rose-700 bg-rose-50 border-rose-200',
        description: 'Official LGU business permit or operating license for commercial wholesale operations.',
        required: true,
        existingKey: 'has_permit',
        urlKey: 'business_permit_url',
    },
    {
        id: 'dti_registration',
        label: 'DTI or SEC Certificate',
        badge: 'Required',
        badgeColor: 'text-rose-700 bg-rose-50 border-rose-200',
        description: 'DTI Certificate of Business Name (Sole Prop) or SEC Registration (Corporation/Partnership).',
        required: true,
        existingKey: 'has_dti',
        urlKey: 'dti_registration_url',
    },
    {
        id: 'valid_id',
        label: 'Owner / Representative Valid ID',
        badge: 'Required',
        badgeColor: 'text-rose-700 bg-rose-50 border-rose-200',
        description: "Government-issued ID of authorized company officer (Passport, UMID, Driver's License, PhilSys).",
        required: true,
        existingKey: 'has_valid_id',
        urlKey: 'valid_id_url',
    },
    {
        id: 'tin_id',
        label: 'BIR Certificate of Registration (Form 2303)',
        badge: 'Recommended',
        badgeColor: 'text-stone-700 bg-stone-100 border-stone-200',
        description: 'BIR Form 2303 certificate for official wholesale tax receipts and studio bulk invoicing.',
        required: false,
        existingKey: 'has_tin_id',
        urlKey: 'tin_id_url',
    },
];
