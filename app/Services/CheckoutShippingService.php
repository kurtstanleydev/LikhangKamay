<?php
namespace App\Services;
use App\Models\User;
use App\Support\StructuredAddress;
use Illuminate\Support\Facades\Cache;
class CheckoutShippingService {
    public function estimateForSeller(User $seller, array $destination, array|\Illuminate\Support\Collection $items = []): array {
        $currency = 'PHP';
        $itemsArray = $items instanceof \Illuminate\Support\Collection ? $items->values()->all() : array_values($items);
        $vehicleInfo = $this->vehicleTypeResolver()->resolveForItems($itemsArray);
        if (($destination['shipping_method'] ?? 'Delivery') !== 'Delivery') { return ['amount' => 0.0, 'currency' => $currency, 'source' => 'pickup', 'vehicle_info' => $vehicleInfo]; }
        $cacheKey = 'shipping_estimate:' . $seller->id . ':' . md5(serialize($destination) . serialize($itemsArray));
        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($seller, $destination, $currency, $vehicleInfo) {
            $serviceType = $vehicleInfo['service_type'];
            $pickupCandidates = $seller->getCourierPickupAddressCandidates();
            $preferredPickupAddress = trim((string) ($seller->getPreferredCourierPickupAddress() ?? ($pickupCandidates[0] ?? '')));
            $structuredDropoffAddress = StructuredAddress::formatPhilippineAddress([
                'street_address' => $destination['shipping_street_address'] ?? null,
                'barangay' => $destination['shipping_barangay'] ?? null,
                'city' => $destination['shipping_city'] ?? null,
                'region' => $destination['shipping_region'] ?? null,
                'postal_code' => $destination['shipping_postal_code'] ?? null,
            ]);
            $dropoffCandidates = array_values(array_filter([
                $structuredDropoffAddress !== '' ? $structuredDropoffAddress : trim((string) ($destination['shipping_address'] ?? '')),
            ]));
            if (empty($pickupCandidates) || empty($dropoffCandidates)) {
                return ['amount' => $this->flatFallbackAmount($serviceType), 'currency' => $currency, 'source' => 'fallback_flat', 'vehicle_info' => $vehicleInfo];
            }
            $pickupCoordinates = null;
            $dropoffCoordinates = null;
            try {
                $sellerDefaultAddress = $seller->getDefaultAddress();
                $sellerLat = $sellerDefaultAddress?->latitude ?? ($seller->latitude ?? null);
                $sellerLng = $sellerDefaultAddress?->longitude ?? ($seller->longitude ?? null);
                if (!empty($sellerLat) && !empty($sellerLng)) {
                    $pickupCoordinates = ['lat' => (string) $sellerLat, 'lng' => (string) $sellerLng, 'matched_query' => $preferredPickupAddress];
                } else { $pickupCoordinates = $this->geocodingService()->geocode($pickupCandidates, 'seller pickup'); }
                $destLat = $destination['shipping_latitude'] ?? ($destination['latitude'] ?? null);
                $destLng = $destination['shipping_longitude'] ?? ($destination['longitude'] ?? null);
                if (!empty($destLat) && !empty($destLng)) {
                    $dropoffCoordinates = [
                        'lat' => (string) $destLat,
                        'lng' => (string) $destLng,
                        'matched_query' => $structuredDropoffAddress !== '' ? $structuredDropoffAddress : ($dropoffCandidates[0] ?? ''),
                    ];
                } else {
                    $dropoffCoordinates = $this->geocodingService()->geocode(
                        count($dropoffCandidates) === 1 ? $dropoffCandidates[0] : $dropoffCandidates,
                        'buyer drop-off'
                    );
                }
                $pickupAddress = $this->resolveCourierStopAddress($preferredPickupAddress, $pickupCoordinates, $pickupCandidates);
                $dropoffAddress = $this->resolveCourierStopAddress(
                    trim((string) ($structuredDropoffAddress !== '' ? $structuredDropoffAddress : ($dropoffCandidates[0] ?? ''))),
                    $dropoffCoordinates,
                    $dropoffCandidates
                );
                if (\App\Support\CourierAddressResolver::isSameCourierLocation($pickupAddress, $dropoffAddress, $pickupCoordinates, $dropoffCoordinates)) {
                    return ['amount' => 0.0, 'currency' => $currency, 'source' => 'pickup', 'vehicle_info' => $vehicleInfo];
                }
                if (!$this->shouldUseFlatFallback()) {
                    $quotation = $this->lalamoveService()->createQuotation([
                        'serviceType' => $serviceType,
                        'language' => 'en_PH',
                        'stops' => [
                            [
                                'coordinates' => [
                                    'lat' => $pickupCoordinates['lat'],
                                    'lng' => $pickupCoordinates['lng'],
                                ],
                                'address' => $pickupAddress,
                            ],
                            [
                                'coordinates' => [
                                    'lat' => $dropoffCoordinates['lat'],
                                    'lng' => $dropoffCoordinates['lng'],
                                ],
                                'address' => $dropoffAddress,
                            ],
                        ],
                    ]);
                    $quotedTotal = round((float) data_get($quotation, 'priceBreakdown.total', 0), 2);
                    if ($quotedTotal > 0) {
                        return ['amount' => $quotedTotal, 'currency' => (string) (data_get($quotation, 'priceBreakdown.currency', $currency) ?: $currency), 'source' => 'lalamove_quote', 'vehicle_info' => $vehicleInfo];
                    }
                }
            } catch (\Throwable) {
            }
            try {
                if (!$pickupCoordinates) { $pickupCoordinates = $this->geocodingService()->geocode($pickupCandidates, 'seller pickup'); }
                if (!$dropoffCoordinates) {
                    $dropoffCoordinates = $this->geocodingService()->geocode(
                        count($dropoffCandidates) === 1 ? $dropoffCandidates[0] : $dropoffCandidates,
                        'buyer drop-off'
                    );
                }
                return ['amount' => $this->distanceFallbackAmount($pickupCoordinates, $dropoffCoordinates, $serviceType), 'currency' => $currency, 'source' => 'fallback_distance', 'vehicle_info' => $vehicleInfo];
            } catch (\Throwable) {
                return ['amount' => $this->flatFallbackAmount($serviceType), 'currency' => $currency, 'source' => 'fallback_flat', 'vehicle_info' => $vehicleInfo];
            }
        });
    }
    private function shouldUseFlatFallback(): bool {
        return app()->environment('testing')
            || blank(config('services.lalamove.api_key'))
            || blank(config('services.lalamove.api_secret'));
    }
    private function flatFallbackAmount(string $serviceType = 'MOTORCYCLE'): float {
        $base = (float) config('services.checkout_shipping.fallback_flat_fee', 69);
        return match ($serviceType) {
            'SEDAN' => round($base * 2.3, 2),
            'MPV_300' => round($base * 4.0, 2),
            'VAN_1000' => round($base * 6.5, 2),
            default => round($base, 2),
        };
    }
    private function distanceFallbackAmount(array $pickupCoordinates, array $dropoffCoordinates, string $serviceType = 'MOTORCYCLE'): float {
        $distanceMeters = $this->distanceBetweenCoordinates(
            (float) ($pickupCoordinates['lat'] ?? 0),
            (float) ($pickupCoordinates['lng'] ?? 0),
            (float) ($dropoffCoordinates['lat'] ?? 0),
            (float) ($dropoffCoordinates['lng'] ?? 0),
        );
        $flatFallback = $this->flatFallbackAmount($serviceType);
        if ($distanceMeters === null) { return $flatFallback; }
        $distanceKm = $distanceMeters / 1000;
        [$baseFee, $includedKm, $perKm] = match ($serviceType) {
            'SEDAN' => [160.0, 5.0, 20.0],
            'MPV_300' => [280.0, 5.0, 30.0],
            'VAN_1000' => [450.0, 5.0, 45.0],
            default => [
                (float) config('services.checkout_shipping.fallback_base_fee', 69),
                max(0.0, (float) config('services.checkout_shipping.fallback_included_km', 3)),
                max(0.0, (float) config('services.checkout_shipping.fallback_per_km', 10)),
            ],
        };
        $extraKm = max(0.0, ceil(max(0.0, $distanceKm - $includedKm)));
        return round(max($flatFallback, $baseFee + ($extraKm * $perKm)), 2);
    }
    private function resolveCourierStopAddress(string $preferredAddress, array $coordinates, array $fallbackCandidates): string {
        $preferredAddress = trim($preferredAddress);
        $matchedQuery = trim((string) ($coordinates['matched_query'] ?? ''));
        $fallbackAddress = trim((string) ($fallbackCandidates[0] ?? ''));
        if ($preferredAddress === '') { return $matchedQuery !== '' ? $matchedQuery : $fallbackAddress; }
        return $matchedQuery !== '' ? $matchedQuery : $preferredAddress;
    }
    private function distanceBetweenCoordinates(float $latA, float $lngA, float $latB, float $lngB): ?float {
        if ($latA === 0.0 || $lngA === 0.0 || $latB === 0.0 || $lngB === 0.0) { return null; }
        $earthRadius = 6371000;
        $latDelta = deg2rad($latB - $latA);
        $lngDelta = deg2rad($lngB - $lngA);
        $latA = deg2rad($latA);
        $latB = deg2rad($latB);
        $haversine = sin($latDelta / 2) ** 2
            + cos($latA) * cos($latB) * sin($lngDelta / 2) ** 2;
        $arc = 2 * atan2(sqrt($haversine), sqrt(1 - $haversine));
        return $earthRadius * $arc;
    }
    private function vehicleTypeResolver(): VehicleTypeResolver { return app(VehicleTypeResolver::class); }
    private function geocodingService(): AddressGeocodingService { return app(AddressGeocodingService::class); }
    private function lalamoveService(): LalamoveService { return app(LalamoveService::class); }
}
