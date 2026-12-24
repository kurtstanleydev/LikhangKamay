import React from 'react';
import { Head, usePage } from '@inertiajs/react';
import SellerWorkspaceLayout, { useSellerWorkspaceShell } from '@/Layouts/SellerWorkspaceLayout';
import AdminLayout from '@/Layouts/AdminLayout';
import SupplierLayout from '@/Layouts/SupplierLayout';
import SellerHeader from '@/Layouts/SellerHeader';
import { User, Shield, MapPin, AlertTriangle } from 'lucide-react';
import DeleteUserForm from '@/Pages/Consumer/Profile/Partials/DeleteUserForm';
import UpdatePasswordForm from '@/Pages/Consumer/Profile/Partials/UpdatePasswordForm';
import UpdatePosVoidPinForm from './Partials/UpdatePosVoidPinForm';
import UpdateAddressForm from '@/Pages/Consumer/Profile/Partials/UpdateAddressForm';
import UpdateProfileInformationForm from '@/Pages/Consumer/Profile/Partials/UpdateProfileInformationForm';
import SellerUpdateProfileInformationForm from './Partials/SellerUpdateProfileInformationForm';
import { useToast } from '@/Components/ToastContext';
import useFlashToast from '@/hooks/useFlashToast';
export default function Edit({ mustVerifyEmail, status, addresses, profileMode = 'owner', workspaceShell = 'seller', canManagePosVoidPin = false, hasPosVoidPin = false, posVoidPinUpdatedAt = null }) {
    const { auth, flash } = usePage().props;
    const { addToast } = useToast();
    const { openSidebar } = useSellerWorkspaceShell();
    const isPersonalOnly = profileMode === 'personal';
    const isAdminShell = workspaceShell === 'admin';
    useFlashToast(flash, addToast);
    const profileContent = (
        <div className="space-y-6">
            <div className="bg-white rounded-2xl border border-stone-200 shadow-sm overflow-hidden">
                <div className="px-6 py-4 border-b border-stone-100 bg-stone-50/20"><div className="flex items-center gap-2.5"><User size={18} className="text-stone-400" /> <h3 className="text-base font-bold text-stone-900">{isPersonalOnly ? 'Personal Information' : 'Shop Information'}</h3></div></div>
                <div className="p-6">
                    {isPersonalOnly ? (
                        <UpdateProfileInformationForm mustVerifyEmail={mustVerifyEmail} status={status} className="max-w-2xl" />
                    ) : (
                        <SellerUpdateProfileInformationForm mustVerifyEmail={mustVerifyEmail} status={status} className="max-w-2xl" />
                    )}
                </div>
            </div>
            <div className="bg-white rounded-2xl border border-stone-200 shadow-sm overflow-hidden">
                <div className="px-6 py-4 border-b border-stone-100 bg-stone-50/20"><div className="flex items-center gap-2.5"><Shield size={18} className="text-stone-400" /> <h3 className="text-base font-bold text-stone-900">Security</h3></div></div>
                <div className="p-6 space-y-8"><UpdatePasswordForm className="max-w-2xl" /> {canManagePosVoidPin && (<div className="border-t border-stone-100 pt-8"><UpdatePosVoidPinForm hasPosVoidPin={hasPosVoidPin} posVoidPinUpdatedAt={posVoidPinUpdatedAt} className="max-w-2xl" /></div>)}</div>
            </div>
            {!isPersonalOnly && (
                <div className="bg-white rounded-2xl border border-stone-200 shadow-sm overflow-hidden"><div className="px-6 py-4 border-b border-stone-100 bg-stone-50/20"><div className="flex items-center gap-2.5"><MapPin size={18} className="text-stone-400" /> <h3 className="text-base font-bold text-stone-900">Addresses</h3></div></div> <div className="p-6"><UpdateAddressForm addresses={addresses} /></div></div>
            )}
            {auth?.user?.role !== 'staff' && !auth?.user?.is_staff && (
                <div className="bg-white rounded-2xl border border-stone-200 shadow-sm overflow-hidden"><div className="px-6 py-4 border-b border-red-50 bg-red-50/10"><div className="flex items-center gap-2.5"><AlertTriangle size={18} className="text-red-500" /> <h3 className="text-base font-bold text-red-600">Delete Account</h3></div></div> <div className="p-6"><DeleteUserForm className="max-w-2xl" /></div></div>
            )}
        </div>
    );
    if (isAdminShell) {
        return (
            <>
                <Head title="Profile Settings" />
                <AdminLayout title="Profile Settings"><div className="max-w-4xl px-4 sm:px-0">{profileContent}</div></AdminLayout>
            </>
        );
    }
    if (workspaceShell === 'supplier') {
        return (<SupplierLayout active="profile" title="Warehouse Profile" subtitle="Update facility details, address, and credentials"><Head title="Warehouse Profile" /> <div className="max-w-4xl">{profileContent}</div></SupplierLayout>);
    }
    return (
        <>
            <Head title="My Profile" />
            <SellerHeader title="Profile Settings" subtitle="Update account settings, password, and security preferences." auth={auth} onMenuClick={openSidebar} />
            <main className="flex-1 overflow-y-auto"><div className="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">{profileContent}</div></main>
        </>
    );
}
Edit.layout = (page) => {
    const { workspaceShell } = page.props;
    if (workspaceShell === 'admin' || workspaceShell === 'supplier') {
        return <>{page}</>;
    }
    return <SellerWorkspaceLayout active="">{page}</SellerWorkspaceLayout>;
};