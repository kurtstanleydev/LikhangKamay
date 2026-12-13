import { useState, useEffect, useRef } from 'react';
import axios from 'axios';
import GuestLayout from '@/Layouts/GuestLayout';
import InputError from '@/Components/InputError';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import Checkbox from '@/Components/Checkbox';
import LegalModal from '@/Components/LegalModal';
import SellerTermsModal from '@/Components/SellerTermsModal';
import PasswordStrengthIndicator from '@/Components/PasswordStrengthIndicator';
import RegisterFaceCheckCard from '@/Components/Auth/RegisterFaceCheckCard';
import useLegalAcceptanceFlow from '@/Components/Auth/hooks/useLegalAcceptanceFlow';
import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff, Loader2, CheckCircle, Store, Mail, Lock, User, Briefcase, Building2, XCircle, AlertCircle, CheckCircle2 } from 'lucide-react';
import { motion } from 'framer-motion';

export default function CompleteProfile({ email, suggestedName, suggestedFirstName, suggestedLastName, provider, isArtisan = false, isSupplier = false, legalPolicies = null }) {
    const suggestedNameParts = typeof suggestedName === 'string'
        ? suggestedName.trim().split(/\s+/).filter(Boolean)
        : [];

    const isBusiness = isArtisan || isSupplier;

    const { data, setData, post, processing, errors, setError, clearErrors } = useForm({
        first_name: suggestedFirstName || suggestedNameParts[0] || '',
        last_name: suggestedLastName || suggestedNameParts.slice(1).join(' ') || '',
        shop_name: '',
        company_name: '',
        password: '',
        password_confirmation: '',
        selfie_data_url: '',
        face_descriptor: null,
        face_check_skipped: false,
        terms: false,
    });

    const primaryLegalType = isSupplier ? 'supplier' : (isArtisan ? 'seller' : 'terms');
    const secondaryLegalType = isSupplier ? 'supplierPrivacy' : (isArtisan ? 'sellerPrivacy' : 'privacy');
    const {
        legalModal,
        openLegalModal,
        handleLegalModalClose,
        handleLegalAccept,
        handleLegalBack,
        handleTermsCheckboxChange,
        modalStep,
        modalTotalSteps,
        modalHasNextStep,
    } = useLegalAcceptanceFlow((accepted) => setData('terms', accepted), [primaryLegalType, secondaryLegalType]);

    const firstNameRef = useRef(null);
    const lastNameRef = useRef(null);
    const shopNameRef = useRef(null);
    const passwordRef = useRef(null);
    const confirmPasswordRef = useRef(null);

    const handleKeyDown = (nextRef) => (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            nextRef.current?.focus();
        }
    };

    // Real-time Shop Validation
    const [isShopNameTaken, setIsShopNameTaken] = useState(false);
    const [isValidatingShop, setIsValidatingShop] = useState(false);

    useEffect(() => {
        if (!isArtisan) return;
        
        const timeoutId = setTimeout(async () => {
            if (data.shop_name.trim().length > 2) {
                setIsValidatingShop(true);
                try {
                    const response = await axios.post(route('api.validate-constraint'), {
                        type: 'shop_name_availability',
                        value: data.shop_name.trim()
                    });
                    setIsShopNameTaken(response.data.valid === false);
                } catch (e) {
                    console.error("Shop validation failed", e);
                } finally {
                    setIsValidatingShop(false);
                }
            } else {
                setIsShopNameTaken(false);
            }
        }, 500);

        return () => clearTimeout(timeoutId);
    }, [data.shop_name, isArtisan]);

    const submit = (e) => {
        e.preventDefault();
        
        // Client-side validation intercept
        const localErrors = {};
        let firstInvalidRef = null;

        if (!data.first_name || data.first_name.trim() === '') {
            localErrors.first_name = 'First name is required';
            if (!firstInvalidRef) firstInvalidRef = firstNameRef;
        }

        if (isBusiness) {
            const businessName = isSupplier ? (data.company_name || data.shop_name) : data.shop_name;
            if (!businessName || businessName.trim() === '') {
                const errorKey = isSupplier ? 'company_name' : 'shop_name';
                localErrors[errorKey] = isSupplier ? 'Company name is required' : 'Shop name is required';
                if (!firstInvalidRef) firstInvalidRef = shopNameRef;
            } else if (isArtisan && isShopNameTaken) {
                localErrors.shop_name = 'This shop name is already taken';
                if (!firstInvalidRef) firstInvalidRef = shopNameRef;
            }
        }

        const minPassLength = isBusiness ? (isSupplier ? 8 : 12) : 8;
        if (!data.password) {
            localErrors.password = 'Password is required';
            if (!firstInvalidRef) firstInvalidRef = passwordRef;
        } else if (data.password.length < minPassLength) {
            localErrors.password = `The password field must be at least ${minPassLength} characters.`;
            if (!firstInvalidRef) firstInvalidRef = passwordRef;
        }

        if (data.password !== data.password_confirmation) {
            localErrors.password_confirmation = 'Passwords do not match';
            if (!firstInvalidRef) firstInvalidRef = confirmPasswordRef;
        }

        if (!data.terms) {
            localErrors.terms = 'You must accept the terms and conditions';
        }

        if (Object.keys(localErrors).length > 0) {
            setError(localErrors);
            firstInvalidRef?.current?.focus();
            return;
        }

        clearErrors();
        post(route('auth.complete-profile.store'));
    };

    const providerLabel = provider === 'google' ? 'Google' : 'Facebook';
    const primaryLegalLabel = isSupplier ? 'Wholesale Supplier Agreement' : (isArtisan ? 'Seller Agreement' : 'Terms of Service');
    const secondaryLegalLabel = isSupplier ? 'Supplier Data Privacy Policy' : (isArtisan ? 'Data Privacy Policy' : 'Privacy Policy');

    // Staggered animation configurations
    const containerVariants = {
        hidden: { opacity: 0 },
        show: {
            opacity: 1,
            transition: {
                staggerChildren: 0.05
            }
        }
    };

    const itemVariants = {
        hidden: { opacity: 0, y: 15 },
        show: { 
            opacity: 1, 
            y: 0, 
            transition: { type: "spring", stiffness: 260, damping: 22 } 
        }
    };

    return (
        <GuestLayout 
            quote={isArtisan 
                ? "Almost there! Complete your profile to start selling." 
                : "Almost there! Complete your profile to start shopping."
            }
        >
            <Head title="Complete Your Profile" />

            <motion.div 
                variants={containerVariants}
                initial="hidden"
                animate="show"
                className="space-y-5 pt-2"
            >
                {/* Header Section */}
                <motion.div variants={itemVariants} className="mb-8 text-left">
                    <div className="flex items-center gap-2 mb-3.5">
                        <div className="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-50 border border-emerald-100">
                            <CheckCircle className="text-emerald-600 shrink-0" size={12} />
                        </div>
                        <span className="text-[10px] font-sans font-bold text-emerald-700 uppercase tracking-wider">
                            Connected via {providerLabel}
                        </span>
                    </div>

                    <span className="text-[9px] font-sans tracking-[0.25em] uppercase text-clay-600 font-bold mb-2 block">
                        {isArtisan ? 'Artisan Profile' : 'Buyer Profile'}
                    </span>
                    <h2 className="text-2xl sm:text-3xl font-serif font-bold text-stone-900 tracking-tight mb-1.5">
                        Complete Your Profile
                    </h2>
                    <p className="text-stone-400 text-xs font-medium">
                        {isArtisan 
                            ? "Set your details and password to create your seller account."
                            : "Set your name and password to secure your account."
                        }
                    </p>
                </motion.div>

                {/* Form */}
                <motion.form 
                    variants={containerVariants}
                    onSubmit={submit} 
                    className="space-y-5"
                >
                    {/* Name Fields Grid */}
                    <motion.div variants={itemVariants} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <TextInput
                                ref={firstNameRef}
                                id="first_name"
                                name="first_name"
                                value={data.first_name}
                                className="block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white border-stone-200/80"
                                autoComplete="given-name"
                                isFocused={true}
                                onChange={(e) => setData('first_name', e.target.value)}
                                onKeyDown={handleKeyDown(lastNameRef)}
                                hasError={!!errors.first_name}
                                required
                                floatingLabel="First Name"
                                icon={User}
                            />
                            <InputError message={errors.first_name} className="mt-2" />
                        </div>

                        <div>
                            <TextInput
                                ref={lastNameRef}
                                id="last_name"
                                name="last_name"
                                value={data.last_name}
                                className="block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white border-stone-200/80"
                                autoComplete="family-name"
                                onChange={(e) => setData('last_name', e.target.value)}
                                onKeyDown={isBusiness ? handleKeyDown(shopNameRef) : handleKeyDown(passwordRef)}
                                hasError={!!errors.last_name}
                                required
                                floatingLabel="Last Name"
                                icon={User}
                            />
                            <InputError message={errors.last_name} className="mt-2" />
                        </div>
                    </motion.div>

                    {/* Shop / Enterprise Name Field (for Artisans & Suppliers) */}
                    {isBusiness && (
                        <motion.div variants={itemVariants}>
                            <TextInput
                                ref={shopNameRef}
                                id="shop_name"
                                name="shop_name"
                                value={data.shop_name}
                                className={`block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white ${
                                    isShopNameTaken || errors.shop_name || errors.company_name ? 'border-rose-350 focus:border-rose-500' : 'border-stone-200/80'
                                }`}
                                autoComplete="organization"
                                onChange={(e) => {
                                    setData('shop_name', e.target.value);
                                    if (isSupplier) setData('company_name', e.target.value);
                                }}
                                onKeyDown={handleKeyDown(passwordRef)}
                                hasError={!!errors.shop_name || !!errors.company_name}
                                required
                                floatingLabel={isSupplier ? "Company / Enterprise Name" : "Shop Name"}
                                icon={isSupplier ? Building2 : Briefcase}
                            />
                            
                            {isArtisan && isValidatingShop && (
                                <div className="mt-1.5 flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1.5 rounded-lg border border-stone-100 bg-stone-50 text-stone-500 animate-in fade-in slide-in-from-top-1 duration-300">
                                    <Loader2 size={14} className="shrink-0 animate-spin text-stone-400" />
                                    <span>Checking shop availability...</span>
                                </div>
                            )}

                            {isArtisan && !isValidatingShop && data.shop_name.trim().length > 2 && (
                                <div className={`mt-1.5 flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1.5 rounded-lg border animate-in fade-in slide-in-from-top-1 duration-300 ${
                                    !isShopNameTaken 
                                        ? 'text-emerald-700 bg-emerald-50 border-emerald-100/60' 
                                        : 'text-rose-700 bg-rose-50 border-rose-100/60'
                                }`}>
                                    {!isShopNameTaken ? (
                                        <>
                                            <CheckCircle size={14} className="shrink-0 text-emerald-600" />
                                            <span>Shop name is available.</span>
                                        </>
                                    ) : (
                                        <>
                                            <XCircle size={14} className="shrink-0 text-rose-500" />
                                            <span>This shop name is already taken.</span>
                                        </>
                                    )}
                                </div>
                            )}
                            <InputError message={errors.shop_name || errors.company_name} className="mt-2" />
                        </motion.div>
                    )}

                    {/* Email Field (Read-only, pre-verified) */}
                    <motion.div variants={itemVariants}>
                        <TextInput
                            id="email"
                            type="email"
                            value={email}
                            className="block w-full bg-stone-100 hover:bg-stone-100 text-stone-500 border-stone-200/80 cursor-not-allowed"
                            disabled
                            floatingLabel="Verified Email Address"
                            icon={Mail}
                        />
                        <p className="text-[10px] text-stone-400 mt-1.5 px-1 font-semibold uppercase tracking-wider">
                            Verified securely via {providerLabel}
                        </p>
                    </motion.div>

                    {/* Password Fields */}
                    <motion.div variants={itemVariants} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <TextInput
                                ref={passwordRef}
                                id="password"
                                type="password"
                                name="password"
                                value={data.password}
                                className="block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white border-stone-200/80"
                                autoComplete="new-password"
                                onChange={(e) => {
                                    setData('password', e.target.value);
                                    if (errors.password) clearErrors('password');
                                }}
                                onKeyDown={handleKeyDown(confirmPasswordRef)}
                                hasError={!!errors.password}
                                required
                                floatingLabel="Password"
                                icon={Lock}
                            />
                        </div>
                        <div>
                            <TextInput
                                ref={confirmPasswordRef}
                                id="password_confirmation"
                                type="password"
                                name="password_confirmation"
                                value={data.password_confirmation}
                                className="block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white border-stone-200/80"
                                autoComplete="new-password"
                                onChange={(e) => {
                                    setData('password_confirmation', e.target.value);
                                    if (errors.password_confirmation) clearErrors('password_confirmation');
                                }}
                                hasError={!!errors.password_confirmation}
                                required
                                floatingLabel="Confirm Password"
                                icon={Lock}
                            />
                        </div>
                    </motion.div>
                    <InputError message={errors.password} className="mt-2" />

                    {/* Real-time Password Matching status indicator */}
                    {data.password && data.password_confirmation && (
                        <motion.div 
                            variants={itemVariants}
                            className={`flex items-center gap-2 text-xs font-semibold px-3 py-2.5 rounded-xl border transition-all duration-300 ${
                                data.password === data.password_confirmation
                                    ? 'text-emerald-700 bg-emerald-50/80 border-emerald-100/60 shadow-sm shadow-emerald-500/5'
                                    : 'text-amber-700 bg-amber-50/80 border-amber-100/60 shadow-sm shadow-amber-500/5'
                            }`}
                        >
                            {data.password === data.password_confirmation ? (
                                <>
                                    <CheckCircle2 size={15} className="shrink-0 text-emerald-600 animate-pulse" />
                                    <span>Passwords match successfully.</span>
                                </>
                            ) : (
                                <>
                                    <AlertCircle size={15} className="shrink-0 text-amber-600 animate-pulse" />
                                    <span>Passwords do not match yet.</span>
                                </>
                            )}
                        </motion.div>
                    )}

                    {/* Password Strength Indicator */}
                    {data.password && (
                        <motion.div variants={itemVariants}>
                            <PasswordStrengthIndicator password={data.password} minLength={isArtisan ? 12 : 8} />
                        </motion.div>
                    )}

                    {/* Quick Live Face Check (Anti-Bot Shield with Camera-less Checkout Fallback) */}
                    {!isBusiness && (
                        <motion.div variants={itemVariants}>
                            <RegisterFaceCheckCard
                                selfieDataUrl={data.selfie_data_url}
                                faceCheckSkipped={data.face_check_skipped}
                                error={errors.face_verification}
                                onVerified={({ photoData, descriptor }) => {
                                    setData((prev) => ({
                                        ...prev,
                                        selfie_data_url: photoData || '',
                                        face_descriptor: descriptor || null,
                                        face_check_skipped: false,
                                    }));
                                    if (errors.face_verification) clearErrors('face_verification');
                                }}
                                onSkipped={() => {
                                    setData((prev) => ({
                                        ...prev,
                                        selfie_data_url: '',
                                        face_descriptor: null,
                                        face_check_skipped: true,
                                    }));
                                }}
                                onResetSkip={() => setData('face_check_skipped', false)}
                            />
                        </motion.div>
                    )}

                    {/* Terms Checkbox Row */}
                    <motion.div 
                        variants={itemVariants}
                        className="block"
                    >
                        <div className="flex items-start bg-stone-50/60 p-4 rounded-xl border border-stone-100/80">
                            <Checkbox
                                name="terms"
                                checked={data.terms}
                                onChange={handleTermsCheckboxChange}
                                className="mt-0.5 text-clay-600 focus:ring-clay-500 rounded border-stone-300 hover:border-clay-400 transition cursor-pointer"
                            />
                            <span className="ms-3 text-xs text-stone-500 leading-relaxed select-none">
                                I agree to the{' '}
                                <button
                                    type="button"
                                    onClick={() => openLegalModal(primaryLegalType)}
                                    className="font-bold text-clay-600 hover:text-clay-700 hover:underline transition-colors uppercase tracking-wider text-[10px]"
                                >
                                    {primaryLegalLabel}
                                </button>
                                {' '}and{' '}
                                <button
                                    type="button"
                                    onClick={() => openLegalModal(secondaryLegalType)}
                                    className="font-bold text-clay-600 hover:text-clay-700 hover:underline transition-colors uppercase tracking-wider text-[10px]"
                                >
                                    {secondaryLegalLabel}
                                </button>.
                            </span>
                        </div>
                        <InputError message={errors.terms} className="mt-2" />
                    </motion.div>

                    {/* Complete Submit Button */}
                    <motion.div variants={itemVariants}>
                        <PrimaryButton 
                            className="relative w-full justify-center py-3 bg-stone-900 hover:bg-stone-850 border-stone-900 rounded-xl text-xs font-bold uppercase tracking-widest shadow-md transition-all duration-300 hover:-translate-y-0.5 hover:shadow-lg active:translate-y-0 active:shadow-md overflow-hidden group" 
                            disabled={processing || (isArtisan && isShopNameTaken)}
                        >
                            <span className="relative flex items-center gap-2">
                                {processing ? (
                                    <>
                                        <Loader2 size={14} className="animate-spin" />
                                        <span>Processing...</span>
                                    </>
                                ) : isSupplier ? (
                                    'Continue to Supplier Setup'
                                ) : isArtisan ? (
                                    'Continue to Shop Setup'
                                ) : (
                                    'Complete Registration'
                                )}
                            </span>
                        </PrimaryButton>
                    </motion.div>
                </motion.form>
            </motion.div>

            {/* Legal Modal */}
            {isBusiness ? (
                <SellerTermsModal
                    show={legalModal.isOpen}
                    type={legalModal.type}
                    step={modalStep}
                    totalSteps={modalTotalSteps}
                    hasNextStep={modalHasNextStep}
                    onClose={() => handleLegalModalClose({ accepted: false })}
                    onAccept={handleLegalAccept}
                    onBack={modalStep === 2 ? handleLegalBack : undefined}
                    policies={legalPolicies}
                />
            ) : (
                <LegalModal 
                    isOpen={legalModal.isOpen} 
                    onClose={handleLegalModalClose} 
                    onAccept={handleLegalAccept}
                    onBack={modalStep === 2 ? handleLegalBack : undefined}
                    type={legalModal.type} 
                    step={modalStep}
                    totalSteps={modalTotalSteps}
                    hasNextStep={modalHasNextStep}
                    policies={legalPolicies}
                />
            )}
        </GuestLayout>
    );
}
