<?php
namespace App\Http\Controllers\Consumer;
use App\Http\Controllers\Controller;
use App\Support\StructuredAddress;
use Illuminate\Http\Request;
use App\Models\UserAddress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
class UserAddressController extends Controller {
    public function store(Request $request) {
        $validated = $this->validateAddress($request);
        $user = Auth::user();
        $validated = $this->normalizeAddressPayload($validated);
        $address = $user->addresses()->create($validated);
        if ($user->addresses()->count() === 1) { $address->update(['is_default' => \Illuminate\Support\Facades\DB::raw('true')]); }
        return redirect()->back()->with('success', 'Address added.');
    }
    public function update(Request $request, $id) {
        $validated = $this->validateAddress($request);
        $user = Auth::user();
        $address = $user->addresses()->findOrFail($id);
        $address->update($this->normalizeAddressPayload($validated));
        return redirect()->back()->with('success', 'Address updated.');
    }
    public function setDefault($id) {
        $user = Auth::user();
        $address = $user->addresses()->findOrFail($id);
        $user->addresses()->update(['is_default' => \Illuminate\Support\Facades\DB::raw('false')]);
        $address->update(['is_default' => \Illuminate\Support\Facades\DB::raw('true')]);
        return redirect()->back();
    }
    public function destroy($id) {
        $user = Auth::user();
        $address = $user->addresses()->findOrFail($id);
        $address->delete();
        $lastAddress = $user->addresses()->latest()->first();
        if ($lastAddress) { $lastAddress->update(['is_default' => \Illuminate\Support\Facades\DB::raw('true')]); }
        return redirect()->back()->with('success', 'Address deleted.');
    }
    private function validateAddress(Request $request): array {
        return $request->validate([
            'label' => 'required|string|max:50',
            'address_type' => 'required|string|in:home,office,other',
            'recipient_name' => 'required|string|max:100',
            'phone_number' => 'required|string|max:20',
            'street_address' => 'nullable|string|max:255',
            'barangay' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'region' => 'nullable|string|max:255',
            'postal_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric|between:4.5,21.5|required_with:longitude',
            'longitude' => 'nullable|numeric|between:116.0,127.0|required_with:latitude',
            'full_address' => 'nullable|string',
        ], [
            'latitude.between' => 'Coordinates must be within the Philippines.',
            'longitude.between' => 'Coordinates must be within the Philippines.',
            'latitude.required_with' => 'Both latitude and longitude coordinates must be provided together.',
            'longitude.required_with' => 'Both latitude and longitude coordinates must be provided together.',
        ]);
    }
    private function normalizeAddressPayload(array $validated): array {
        $validated['label'] = trim((string) ($validated['label'] ?? '')) !== ''
            ? $validated['label']
            : ucfirst((string) ($validated['address_type'] ?? 'home'));
        $streetAddress = StructuredAddress::clean($validated['street_address'] ?? null);
        $barangay = StructuredAddress::clean($validated['barangay'] ?? null);
        $city = StructuredAddress::clean($validated['city'] ?? null);
        $region = StructuredAddress::clean($validated['region'] ?? null);
        $postalCode = StructuredAddress::clean($validated['postal_code'] ?? null);
        $legacyFullAddress = trim((string) ($validated['full_address'] ?? ''));
        if ($region !== null) {
            if (\App\Support\CaviteAddress::isCaviteRegion($region)) {
                if ($city !== null && !\App\Support\CaviteAddress::isValidCity($city)) { throw ValidationException::withMessages(['city' => 'Please select a valid city or municipality within Cavite.']); }
                $region = \App\Support\CaviteAddress::PROVINCE;
                if ($city !== null) { $city = \App\Support\CaviteAddress::resolveCanonicalCity($city) ?? $city; }
            } elseif (\App\Support\RegionalDeliveryAddress::isSupportedDeliveryProvince($region)) {
                $region = \App\Support\RegionalDeliveryAddress::canonicalizeProvince($region);
            } else { throw ValidationException::withMessages(['region' => 'LikhangKamay courier delivery is currently available within Cavite and Greater Luzon.']); }
        }
        $structuredAddress = StructuredAddress::formatPhilippineAddress(['street_address' => $streetAddress, 'barangay' => $barangay, 'city' => $city, 'region' => $region, 'postal_code' => $postalCode]);
        if ($streetAddress === null && $legacyFullAddress !== '') { $structuredAddress = $legacyFullAddress; }
        if ($structuredAddress === '') { $structuredAddress = $legacyFullAddress; }
        if ($structuredAddress === '') { throw ValidationException::withMessages(['street_address' => 'A complete address is required.']); }
        $lat = isset($validated['latitude']) && is_numeric($validated['latitude']) ? (float) $validated['latitude'] : null;
        $lng = isset($validated['longitude']) && is_numeric($validated['longitude']) ? (float) $validated['longitude'] : null;
        if (($lat !== null || $lng !== null) && ($lat === null || $lng === null)) { throw ValidationException::withMessages(['latitude' => 'Both latitude and longitude coordinates must be provided together.']); }
        if ($lat !== null && $lng !== null && !\App\Support\CaviteAddress::isWithinPhilippinesBounds($lat, $lng)) {
            throw ValidationException::withMessages(['latitude' => 'Pinned location coordinates must be within the Philippines.']);
        }
        $validated['street_address'] = $streetAddress;
        $validated['barangay'] = $barangay;
        $validated['city'] = $city;
        $validated['region'] = $region;
        $validated['postal_code'] = $postalCode;
        $validated['full_address'] = $structuredAddress;
        $validated['latitude'] = $lat;
        $validated['longitude'] = $lng;
        return $validated;
    }
}
