import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
export default function DeleteUserForm({ className = '' }) {
    const [confirmingUserDeletion, setConfirmingUserDeletion] = useState(false);
    const passwordInput = useRef();
    const { data, setData, delete: destroy, processing, reset, errors, clearErrors } = useForm({ password: '' });
    const confirmUserDeletion = () => { setConfirmingUserDeletion(true); };
    const deleteUser = (e) => {
        e.preventDefault();
        destroy(route('profile.destroy'), { preserveScroll: true, onSuccess: () => closeModal(), onError: () => passwordInput.current.focus(), onFinish: () => reset() });
    };
    const closeModal = () => {
        setConfirmingUserDeletion(false);
        clearErrors();
        reset();
    };
    return (
        <section className={`space-y-6 ${className}`}>
            <header><h3 className="text-lg font-bold text-stone-900">Deactivate Account</h3> <p className="mt-1 text-sm text-stone-500">Deactivating your account will disable your login and hide your profile. Your past orders, purchase receipts, and audit history will be securely archived for accounting and financial compliance.</p></header>
            <div className="mt-5"><DangerButton onClick={confirmUserDeletion}>Deactivate Account</DangerButton></div>
            <Modal show={confirmingUserDeletion} onClose={closeModal}>
                <form onSubmit={deleteUser} className="p-6">
                    <h2 className="text-lg font-bold text-stone-900">Are you sure you want to deactivate your account?</h2>
                    <p className="mt-1 text-sm text-stone-500">Once deactivated, your session will end immediately. Your historical transaction logs will remain protected. Please enter your password to confirm deactivation.</p>
                    <div className="mt-6">
                        <InputLabel htmlFor="password" value="Password" className="sr-only" />
                        <TextInput id="password" type="password" name="password" ref={passwordInput} value={data.password} onChange={(e) => setData('password', e.target.value)} className="mt-1 block w-3/4 border-stone-200 bg-stone-50/30" isFocused placeholder="Password" />
                        <InputError message={errors.password} className="mt-2" />
                    </div>
                    <div className="mt-6 flex justify-end"><SecondaryButton onClick={closeModal}>Cancel</SecondaryButton> <DangerButton className="ms-3" disabled={processing}>Deactivate Account</DangerButton></div>
                </form>
            </Modal>
        </section>
    );
}