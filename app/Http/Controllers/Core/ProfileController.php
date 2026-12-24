<?php
namespace App\Http\Controllers\Core;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\PosCheckoutService;
use App\Support\PersonName;
use App\Support\StructuredAddress;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use App\Facades\Settings;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;
class ProfileController extends Controller {
    public function edit(Request $request) {
        try {
            $user = $request->user();
            if ($user->role === 'artisan' && $user->artisan_status === 'pending') { return redirect()->route('artisan.pending'); }
            if ($user->role === 'supplier') {
                if (is_null($user->setup_completed_at)) { return redirect()->route('supplier.setup'); }
                if (!$user->isApproved()) { return redirect()->route('supplier.pending'); }
            }
            if (in_array($user->role, ['artisan', 'staff', 'supplier', 'super_admin'], true)) {
                $canManagePosVoidPin = in_array($user->role, ['artisan', 'staff'], true)
                    && app(PosCheckoutService::class)->canActorVoidPos($user);
                $shell = match ($user->role) {
                    'super_admin' => 'admin',
                    'supplier' => 'supplier',
                    default => 'seller',
                };
                return Inertia::render('Seller/Profile/Edit', [
                    'mustVerifyEmail' => $user instanceof MustVerifyEmail,
                    'status' => session('status'),
                    'addresses' => $user->addresses()->orderBy('is_default', 'desc')->get(),
                    'profileMode' => in_array($user->role, ['artisan', 'supplier'], true) ? 'owner' : 'personal',
                    'workspaceShell' => $shell,
                    'canManagePosVoidPin' => $canManagePosVoidPin,
                    'hasPosVoidPin' => $canManagePosVoidPin && $user->hasPosVoidPin(),
                    'posVoidPinUpdatedAt' => $canManagePosVoidPin
                        ? $user->pos_void_pin_updated_at?->timezone('Asia/Manila')->format('M d, Y h:i A')
                        : null,
                ]);
            }
            return Inertia::render('Consumer/Profile/Edit', ['mustVerifyEmail' => $user instanceof MustVerifyEmail, 'status' => session('status'), 'addresses' => $user->addresses()->orderBy('is_default', 'desc')->get()]);
        } catch (Throwable $e) {
            Log::error("Profile edit error: " . $e->getMessage());
            return Inertia::render('Consumer/Profile/Edit', [
                'mustVerifyEmail' => false,
                'status' => 'error',
                'addresses' => [],
            ]);
        }
    }
    public function update(ProfileUpdateRequest $request): RedirectResponse {
        $user = $request->user();
        if ($user->role === 'artisan' && $user->artisan_status === 'pending') { return redirect()->route('artisan.pending'); }
        if ($user->role === 'supplier') {
            if (is_null($user->setup_completed_at)) { return redirect()->route('supplier.setup'); }
            if (!$user->isApproved()) { return redirect()->route('supplier.pending'); }
        }
        $data = $request->validated();
        $emailChanged = false;
        $name = PersonName::normalize($data['first_name'] ?? null, $data['last_name'] ?? null, $data['name'] ?? $user->name);
        $persistableName = \App\Models\User::persistableNameAttributes($name);
        $data['name'] = $persistableName['name'];
        if (\App\Models\User::supportsSplitNameColumns()) {
            $data['first_name'] = $persistableName['first_name'] ?? null;
            $data['last_name'] = $persistableName['last_name'] ?? null;
        } else { unset($data['first_name'], $data['last_name']); }
        foreach (['phone_number', 'street_address', 'barangay', 'city', 'region', 'zip_code'] as $field) {
            if (array_key_exists($field, $data)) { $data[$field] = StructuredAddress::clean($data[$field]); }
        }
        if (!$request->hasFile('avatar')) { unset($data['avatar']); }
        if ($request->hasFile('avatar')) {
            try {
                if ($user->avatar) { \Illuminate\Support\Facades\Storage::disk('public')->delete($user->avatar); }
                $path = \App\Services\ImageOptimizer::storeAvatar($request->file('avatar'));
                $data['avatar'] = $path;
            } catch (\Exception $e) {
                Log::error('Profile avatar upload failed: ' . $e->getMessage());
                Session::flash('error', 'Profile details updated, but your avatar could not be saved due to storage restrictions.');
            }
        }
        if ($user->isStaff() && isset($data['email']) && $data['email'] !== $user->email) {
            unset($data['email']);
            Session::flash('error', 'Staff email addresses are managed by the Shop Owner and cannot be modified directly.');
        }
        $user->fill($data);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
            $emailChanged = true;
        }
        $user->save();
        if ($user->role === 'super_admin') {
            if ($request->has('platform_name')) { Settings::set('platform_name', $request->platform_name); }
            if ($request->hasFile('platform_logo')) {
                $logoPath = $request->file('platform_logo')->store('branding', 'public');
                Settings::set('platform_logo', $logoPath);
            }
        }
        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                Log::error('Profile verification code email failed to send.', ['user_id' => $user->id, 'email' => $user->email, 'message' => $exception->getMessage()]);
                return Redirect::route('profile.edit')->with('error', 'Profile updated, but the verification code could not be sent right now.');
            }
            return Redirect::route('profile.edit')->with('status', 'verification-code-sent');
        }
        return Redirect::route('profile.edit');
    }
    public function destroy(Request $request): RedirectResponse {
        $user = $request->user();
        if ($user->isStaff()) { return back()->with('error', 'Staff accounts cannot be self-deactivated. Access permissions are managed by your Shop Owner.'); }
        if ($user->role === 'artisan' && $user->artisan_status === 'pending') { return redirect()->route('artisan.pending'); }
        if ($user->role === 'supplier') {
            if (is_null($user->setup_completed_at)) { return redirect()->route('supplier.setup'); }
            if (!$user->isApproved()) { return redirect()->route('supplier.pending'); }
        }
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);
        Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return Redirect::to('/')->with('status', 'Your account has been deactivated.');
    }
    public function updatePosVoidPin(Request $request, PosCheckoutService $posCheckoutService): RedirectResponse {
        $user = $request->user();
        abort_unless($posCheckoutService->canActorVoidPos($user), 403, 'Only Shop Owners, Shop Managers, or Accounting staff can set a POS Void PIN.');
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'current_password.required' => 'Enter your account password to confirm.',
            'current_password.current_password' => 'Your current account password does not match.',
            'pin.required' => 'Enter a 6-digit POS Void PIN.',
            'pin.digits' => 'The POS Void PIN must be exactly 6 numeric digits.',
            'pin.confirmed' => 'PIN confirmation does not match.',
        ]);
        $posCheckoutService->updateUserVoidPin($user, $validated['pin'], ['ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);
        return Redirect::route('profile.edit')->with('success', 'POS Void PIN saved.');
    }
}
