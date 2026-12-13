<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FaceDescriptorService;
use App\Support\PersonName;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        $legalPolicies = app(\App\Services\PolicyService::class)->getSerializedActivePolicies([
            \App\Models\PlatformPolicy::TYPE_TERMS_OF_SERVICE,
            \App\Models\PlatformPolicy::TYPE_PRIVACY_POLICY,
        ]);

        return Inertia::render('Auth/Register', [
            'legalPolicies' => $legalPolicies,
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $email = strtolower(trim((string) $request->email));
        $existingUser = User::where('email', $email)->first();

        if ($existingUser && !is_null($existingUser->email_verified_at)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        $role = $request->filled('shop_name') ? 'artisan' : 'buyer';

        $request->validate([
            'first_name' => 'required_without:name|string|min:2|max:50',
            'last_name' => 'nullable|string|min:2|max:50',
            'name' => 'required_without:first_name|string|min:2|max:50',
            'email' => 'required|string|lowercase|email|max:255',
            'password' => ['required', 'confirmed', \App\Support\PasswordRules::forRole($role)],
            'shop_name' => 'nullable|string|min:3|max:30',
            'terms' => 'accepted', // <--- CRITICAL: Enforces terms acceptance on server
        ]);

        $faceService = app(FaceDescriptorService::class);
        $faceDescriptor = $faceService->normalizeDescriptor($request->input('face_descriptor'));
        $selfieDataUrl = $request->input('selfie_data_url');

        if ($faceDescriptor) {
            $bannedCheck = $faceService->checkBannedDuplicate($faceDescriptor, $existingUser?->id);
            if (!empty($bannedCheck['matched_banned'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'face_verification' => 'Registration cannot be completed because this identity matches a restricted account.',
                ]);
            }
        }

        $kycSelfiePath = is_string($selfieDataUrl) && $selfieDataUrl !== ''
            ? $faceService->storeSelfieDataUrl($selfieDataUrl, 'reg_' . time())
            : null;
        $livenessVerifiedAt = ($kycSelfiePath && $faceDescriptor) ? now() : null;
        $requiresCheckoutFaceCheck = $livenessVerifiedAt === null;

        $name = PersonName::normalize(
            $request->input('first_name'),
            $request->input('last_name'),
            $request->input('name'),
        );

        $user = \Illuminate\Support\Facades\DB::transaction(function () use (
            $name,
            $request,
            $role,
            $existingUser,
            $kycSelfiePath,
            $faceDescriptor,
            $livenessVerifiedAt,
            $requiresCheckoutFaceCheck
        ) {
            $hasSelfieCol = \App\Support\SchemaCapabilities::hasColumn('users', 'kyc_selfie_path');
            $hasLivenessCol = \App\Support\SchemaCapabilities::hasColumn('users', 'kyc_liveness_verified_at');
            $hasFaceCheckCol = \App\Support\SchemaCapabilities::hasColumn('users', 'requires_checkout_face_check');
            $hasFaceDescriptorCol = \App\Support\SchemaCapabilities::hasColumn('users', 'face_descriptor');

            $biometricAttributes = [];
            if ($hasSelfieCol && $kycSelfiePath !== null) {
                $biometricAttributes['kyc_selfie_path'] = $kycSelfiePath;
            }
            if ($hasLivenessCol) {
                $biometricAttributes['kyc_liveness_verified_at'] = $livenessVerifiedAt;
            }
            if ($hasFaceCheckCol) {
                $biometricAttributes['requires_checkout_face_check'] = $livenessVerifiedAt ? false : $requiresCheckoutFaceCheck;
            }
            if ($hasFaceDescriptorCol && $faceDescriptor !== null) {
                $biometricAttributes['face_descriptor'] = $faceDescriptor;
            }

            if ($existingUser && is_null($existingUser->email_verified_at)) {
                $existingUser->update([
                    ...User::persistableNameAttributes($name),
                    'password' => Hash::make($request->password),
                    'role' => $role,
                    'shop_name' => $request->shop_name,
                    ...($hasSelfieCol ? ['kyc_selfie_path' => $kycSelfiePath ?? $existingUser->kyc_selfie_path] : []),
                    ...($hasLivenessCol ? ['kyc_liveness_verified_at' => $livenessVerifiedAt ?? $existingUser->kyc_liveness_verified_at] : []),
                    ...($hasFaceCheckCol ? ['requires_checkout_face_check' => $livenessVerifiedAt ? false : $requiresCheckoutFaceCheck] : []),
                    ...($hasFaceDescriptorCol ? ['face_descriptor' => $faceDescriptor ?? $existingUser->face_descriptor] : []),
                ]);

                if ($role === 'artisan') {
                    $existingUser->complianceAgreements()->updateOrCreate(
                        ['document_type' => 'seller_terms'],
                        [
                            'accepted_at' => now(),
                            'ip_address' => $request->ip(),
                            'user_agent' => $request->userAgent(),
                        ]
                    );
                }

                return $existingUser;
            }

            $user = User::create([
                ...User::persistableNameAttributes($name),
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => $role,
                'shop_name' => $request->shop_name,
                ...$biometricAttributes,
            ]);

            if ($role === 'artisan') {
                $user->complianceAgreements()->create([
                    'document_type' => 'seller_terms',
                    'accepted_at' => now(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            return $user;
        });

        $policyService = app(\App\Services\PolicyService::class);
        $policyTypes = $role === 'artisan'
            ? [\App\Models\PlatformPolicy::TYPE_SELLER_AGREEMENT, \App\Models\PlatformPolicy::TYPE_SELLER_PRIVACY]
            : [\App\Models\PlatformPolicy::TYPE_TERMS_OF_SERVICE, \App\Models\PlatformPolicy::TYPE_PRIVACY_POLICY];
        foreach ($policyTypes as $policyType) {
            $policyService->recordUserConsent($user, $policyType, 'registration', $request);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->update([
            'current_session_id' => $request->session()->getId(),
        ]);

        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            Log::error('Registration verification code email failed to send.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->route('verification.notice')
                ->with('error', 'Account created, but we could not send the verification code right now. Please try resending it from the verification page.');
        }

        return redirect()->route('verification.notice')->with('status', 'verification-code-sent');
    }
}
