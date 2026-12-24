import { useEffect, useRef } from 'react';
import GuestLayout from '@/Layouts/GuestLayout';
import InputError from '@/Components/InputError';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import Checkbox from '@/Components/Checkbox';
import LegalModal from '@/Components/LegalModal';
import PasswordStrengthIndicator from '@/Components/PasswordStrengthIndicator';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Loader2, Mail, Lock, User, CheckCircle2, AlertCircle } from 'lucide-react';
import { motion } from '@/lib/motion';
import useEmailAvailability from '@/Components/Auth/hooks/useEmailAvailability';
import useLegalAcceptanceFlow from '@/Components/Auth/hooks/useLegalAcceptanceFlow';
import RegisterSocialAndLinks from '@/Components/Auth/RegisterSocialAndLinks';
import RegisterFaceCheckCard from '@/Components/Auth/RegisterFaceCheckCard';
export default function Register({ legalPolicies = null }) {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors, reset, setError, clearErrors } = useForm({ first_name: '', last_name: '', email: '', password: '', password_confirmation: '', selfie_data_url: '', face_descriptor: null, face_check_skipped: false, terms: false });
    const firstNameRef = useRef(null);
    const lastNameRef = useRef(null);
    const emailRef = useRef(null);
    const passwordRef = useRef(null);
    const confirmPasswordRef = useRef(null);
    const { legalModal, openLegalModal, handleLegalModalClose, handleLegalAccept, handleLegalBack, handleTermsCheckboxChange, modalStep, modalTotalSteps, modalHasNextStep } = useLegalAcceptanceFlow((accepted) => setData('terms', accepted));
    useEffect(() => {
        return () => { reset('password', 'password_confirmation'); };
    }, []);
    const emailValidation = useEmailAvailability(data.email);
    const submit = (e) => {
        e.preventDefault();
        const localErrors = {};
        let firstInvalidRef = null;
        if (!data.first_name || data.first_name.trim() === '') {
            localErrors.first_name = 'First name is required';
            if (!firstInvalidRef) firstInvalidRef = firstNameRef;
        } else if (data.first_name.trim().length < 2) { localErrors.first_name = 'First name must be at least 2 characters'; if (!firstInvalidRef) firstInvalidRef = firstNameRef; }
        if (data.last_name && data.last_name.trim() !== '' && data.last_name.trim().length < 2) {
            localErrors.last_name = 'Last name must be at least 2 characters';
            if (!firstInvalidRef) firstInvalidRef = lastNameRef;
        }
        if (!data.email || data.email.trim() === '') {
            localErrors.email = 'Email address is required';
            if (!firstInvalidRef) firstInvalidRef = emailRef;
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email)) {
            localErrors.email = 'Please enter a valid email address';
            if (!firstInvalidRef) firstInvalidRef = emailRef;
        } else if (emailValidation.isValid === false) { localErrors.email = 'This email is already registered'; if (!firstInvalidRef) firstInvalidRef = emailRef; }
        if (!data.password) {
            localErrors.password = 'Password is required';
            if (!firstInvalidRef) firstInvalidRef = passwordRef;
        } else if (data.password.length < 8) { localErrors.password = 'The password field must be at least 8 characters.'; if (!firstInvalidRef) firstInvalidRef = passwordRef; }
        if (data.password !== data.password_confirmation) {
            localErrors.password_confirmation = 'Passwords do not match';
            if (!firstInvalidRef) firstInvalidRef = confirmPasswordRef;
        }
        if (!data.terms) { localErrors.terms = 'You must accept the terms and conditions'; }
        if (Object.keys(localErrors).length > 0) {
            setError(localErrors);
            firstInvalidRef?.current?.focus();
            return;
        }
        clearErrors();
        post(route('register'));
    };
    const handleKeyDown = (e, nextRef) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            nextRef.current?.focus();
        }
    };
    const containerVariants = {
        hidden: { opacity: 0 },
        show: {
            opacity: 1,
            transition: { staggerChildren: 0.05 }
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
        <GuestLayout quote="Join the community of art lovers and clay enthusiasts.">
            <Head title="Create Account" />
            <motion.div variants={containerVariants} initial="hidden" animate="show" className="space-y-5 pt-2">
                <motion.div variants={itemVariants} className="mb-8 text-left">
                    <span className="text-[9px] font-sans tracking-[0.25em] uppercase text-clay-600 font-bold mb-2 block">Registration Hub</span>
                    <h1 className="text-2xl sm:text-3xl font-serif font-bold text-stone-900 tracking-tight mb-1.5">Create Account</h1>
                    <p className="text-stone-400 text-xs font-medium">Sign up to discover unique local pottery.</p>
                </motion.div>
                {flash?.error && (<motion.div variants={itemVariants} className="mb-6 font-medium text-xs text-rose-700 bg-rose-50/80 p-3.5 rounded-xl border border-rose-200/60 flex items-center justify-center gap-2 shadow-sm text-center"><AlertCircle size={15} className="shrink-0 text-rose-600" /> <span>{flash.error}</span></motion.div>)}
                <motion.form variants={containerVariants} onSubmit={submit} className="space-y-5">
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
                                onKeyDown={(e) => handleKeyDown(e, lastNameRef)}
                                hasError={!!errors.first_name}
                                maxLength={50}
                                required
                                floatingLabel="First Name"
                                icon={User}
                            />
                            <InputError message={errors.first_name} className="mt-2" />
                        </div>
                        <div>
                            <TextInput ref={lastNameRef} id="last_name" name="last_name" value={data.last_name} className="block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white border-stone-200/80" autoComplete="family-name" onChange={(e) => setData('last_name', e.target.value)} onKeyDown={(e) => handleKeyDown(e, emailRef)} hasError={!!errors.last_name} maxLength={50} floatingLabel="Last Name" icon={User} />
                            <InputError message={errors.last_name} className="mt-2" />
                        </div>
                    </motion.div>
                    <motion.div variants={itemVariants}>
                        <TextInput ref={emailRef} id="email" type="email" name="email" value={data.email} className="block w-full bg-stone-50/40 hover:bg-white/80 focus:bg-white border-stone-200/80" autoComplete="username" onChange={(e) => setData('email', e.target.value)} onKeyDown={(e) => handleKeyDown(e, passwordRef)} hasError={!!errors.email} required floatingLabel="Email Address" icon={Mail} />
                        {emailValidation.isValid !== null && (
                            <div className={`mt-1.5 flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1.5 rounded-lg border animate-in fade-in slide-in-from-top-1 duration-300 ${
                                emailValidation.isValid 
                                    ? 'text-emerald-700 bg-emerald-50 border-emerald-100/60' 
                                    : 'text-rose-700 bg-rose-50 border-rose-100/60'
                            }`}>
                                {emailValidation.isValid ? (
                                    <CheckCircle2 size={14} className="shrink-0 text-emerald-600" />
                                ) : (
                                    <AlertCircle size={14} className="shrink-0 text-rose-500" />
                                )}
                                <span>{emailValidation.message}</span>
                            </div>
                        )}
                        <InputError message={errors.email} className="mt-2" />
                    </motion.div>
                    <motion.div variants={itemVariants} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <TextInput ref={passwordRef} id="password" type="password" name="password" value={data.password} className="block w-full" autoComplete="new-password" onChange={(e) => { setData('password', e.target.value); if (errors.password) clearErrors('password'); }} onKeyDown={(e) => handleKeyDown(e, confirmPasswordRef)} hasError={!!errors.password} required floatingLabel="Password" icon={Lock} />
                        </div>
                        <div>
                            <TextInput
                                ref={confirmPasswordRef}
                                id="password_confirmation"
                                type="password"
                                name="password_confirmation"
                                value={data.password_confirmation}
                                className="block w-full"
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
                    {data.password && (<motion.div variants={itemVariants}><PasswordStrengthIndicator password={data.password} minLength={8} /></motion.div>)}
                    <motion.div variants={itemVariants}>
                        <RegisterFaceCheckCard
                            selfieDataUrl={data.selfie_data_url}
                            faceCheckSkipped={data.face_check_skipped}
                            error={errors.face_verification}
                            onVerified={({ photoData, descriptor }) => {
                                setData((prev) => ({ ...prev, selfie_data_url: photoData || '', face_descriptor: descriptor || null, face_check_skipped: false }));
                                if (errors.face_verification) clearErrors('face_verification');
                            }}
                            onSkipped={() => {
                                setData((prev) => ({ ...prev, selfie_data_url: '', face_descriptor: null, face_check_skipped: true }));
                            }}
                            onResetSkip={() => setData('face_check_skipped', false)}
                        />
                    </motion.div>
                    <motion.div variants={itemVariants} className="block">
                        <div className="flex items-start bg-stone-50/60 p-4 rounded-xl border border-stone-100/80">
                            <Checkbox name="terms" checked={data.terms} onChange={handleTermsCheckboxChange} className="mt-0.5 text-clay-600 focus:ring-clay-500 rounded border-stone-300 hover:border-clay-400 transition cursor-pointer" />
                            <span className="ms-3 text-xs text-stone-500 leading-relaxed select-none">
                                I agree to the{' '}
                                <button type="button" onClick={() => openLegalModal('terms')} className="font-bold text-clay-600 hover:text-clay-700 hover:underline transition-colors uppercase tracking-wider text-[10px]">
                                    Terms of Service
                                </button>
                                {' '}and{' '}
                                <button type="button" onClick={() => openLegalModal('privacy')} className="font-bold text-clay-600 hover:text-clay-700 hover:underline transition-colors uppercase tracking-wider text-[10px]">
                                    Privacy Policy
                                </button>.
                            </span>
                        </div>
                        <InputError message={errors.terms} className="mt-2" />
                    </motion.div>
                    <motion.div variants={itemVariants}>
                        <PrimaryButton className="relative w-full justify-center py-3 bg-stone-900 hover:bg-stone-850 border-stone-900 rounded-xl text-xs font-bold uppercase tracking-widest shadow-md transition-all duration-300 hover:-translate-y-0.5 hover:shadow-lg active:translate-y-0 active:shadow-md overflow-hidden group" disabled={processing}>
                            <span className="relative flex items-center gap-2">
                                {processing ? (
                                    <>
                                        <Loader2 size={14} className="animate-spin" />
                                        <span>Processing...</span>
                                    </>
                                ) : ('Create Account')}
                            </span>
                        </PrimaryButton>
                    </motion.div>
                </motion.form>
                <RegisterSocialAndLinks itemVariants={itemVariants} />
            </motion.div>
            <LegalModal isOpen={legalModal.isOpen} onClose={handleLegalModalClose} onAccept={handleLegalAccept} onBack={modalStep === 2 ? handleLegalBack : undefined} type={legalModal.type} step={modalStep} totalSteps={modalTotalSteps} hasNextStep={modalHasNextStep} policies={legalPolicies} />
        </GuestLayout>
    );
}