<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class RouteEstimateService
{
    public function estimate(array $points): array
    {
        $coordinates = collect($points)->map(fn ($p) => $p['lng'] . ',' . $p['lat'])->implode(';');
        $response = Http::acceptJson()->timeout(25)->retry(2, 300)
            ->get(rtrim(config('services.osrm.url'), '/') . "/route/v1/driving/{$coordinates}", [
                'overview' => 'full', 'geometries' => 'geojson', 'steps' => 'false',
            ]);

        if (!$response->successful() || $response->json('code') !== 'Ok' || !$response->json('routes.0')) {
            throw new RuntimeException('A drivable route could not be calculated for the supplied points.');
        }

        $route = $response->json('routes.0');
        $geometry = $route['geometry']['coordinates'] ?? [];
        $tollResult = $this->findTolls($geometry);
        $tolls = $tollResult['items'];
        $pricedTolls = $this->googleTollEstimate($points);
        $tollDataAvailable = ($pricedTolls['available'] ?? false) || $tollResult['available'];
        $knownPrice = $pricedTolls['price'] ?? collect($tolls)->sum(fn ($t) => $t['price'] ?? 0);
        $unknownPrices = isset($pricedTolls['price']) ? 0 : collect($tolls)->whereNull('price')->count();
        $pricingComplete = ($pricedTolls['available'] ?? false) && $pricedTolls['price'] !== null;
        if (!($pricedTolls['available'] ?? false)) $pricingComplete = $tollResult['available'] && $unknownPrices === 0;

        return [
            'distance_meters' => (int) round($route['distance']),
            'distance_km' => round($route['distance'] / 1000, 2),
            'duration_seconds' => (int) round($route['duration']),
            'duration_minutes' => (int) ceil($route['duration'] / 60),
            'toll_count' => count($tolls),
            'known_toll_price_total' => round($knownPrice, 2),
            'total_toll_price' => $pricingComplete ? round($knownPrice, 2) : null,
            'currency' => 'INR',
            'toll_data_available' => $tollDataAvailable,
            'pricing_complete' => $pricingComplete,
            'unknown_price_count' => $unknownPrices,
            'tolls' => $tolls,
            'provider' => ($pricedTolls['available'] ?? false) ? 'Google Routes (toll price) + OpenStreetMap (toll plazas)' : 'OpenStreetMap / OSRM / Overpass (free)',
            'toll_price_source' => ($pricedTolls['available'] ?? false) ? 'google_routes' : 'openstreetmap',
            'pricing_note' => !$tollDataAvailable
                ? 'Toll metadata service is temporarily unavailable; distance and duration are still valid.'
                : (!$pricingComplete
                    ? 'The route contains tolls, but a complete official price was not returned. Unknown prices are not included in the known total.'
                    : null),
        ];
    }

    private function googleTollEstimate(array $points): array
    {
        $key = config('services.google_routes.api_key');
        if (!$key) return ['available' => false, 'price' => null];
        $location = fn ($point) => ['location' => ['latLng' => ['latitude' => (float) $point['lat'], 'longitude' => (float) $point['lng']]]];
        try {
            $response = Http::withHeaders([
                'X-Goog-Api-Key' => $key,
                'X-Goog-FieldMask' => 'routes.distanceMeters,routes.travelAdvisory.tollInfo',
            ])->acceptJson()->timeout(25)->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                'origin' => $location($points[0]),
                'destination' => $location($points[count($points) - 1]),
                'intermediates' => collect(array_slice($points, 1, -1))->map($location)->values()->all(),
                'travelMode' => 'DRIVE',
                'extraComputations' => ['TOLLS'],
            ]);
            if (!$response->successful() || !$response->json('routes.0')) return ['available' => false, 'price' => null];
            $prices = $response->json('routes.0.travelAdvisory.tollInfo.estimatedPrice');
            if ($prices === null) {
                $hasTollInfo = $response->json('routes.0.travelAdvisory.tollInfo') !== null;
                return ['available' => true, 'price' => $hasTollInfo ? null : 0.0];
            }
            $inr = collect($prices)->first(fn ($money) => ($money['currencyCode'] ?? '') === 'INR') ?? $prices[0] ?? null;
            if (!$inr) return ['available' => true, 'price' => null];
            return ['available' => true, 'price' => round((float) ($inr['units'] ?? 0) + ((float) ($inr['nanos'] ?? 0) / 1000000000), 2)];
        } catch (\Throwable) {
            return ['available' => false, 'price' => null];
        }
    }

    private function findTolls(array $geometry): array
    {
        if (!$geometry) return ['available' => false, 'items' => []];
        $step = max(1, (int) ceil(count($geometry) / 80));
        $sampled = [];
        for ($i = 0; $i < count($geometry); $i += $step) {
            $sampled[] = round((float) $geometry[$i][1], 6) . ',' . round((float) $geometry[$i][0], 6);
        }
        $last = end($geometry);
        $sampled[] = round((float) $last[1], 6) . ',' . round((float) $last[0], 6);
        $corridor = implode(',', array_unique($sampled));
        $query = "[out:json][timeout:35];(node[barrier=toll_booth](around:3000,{$corridor});node[amenity=toll_booth](around:3000,{$corridor});node[highway=toll_gantry](around:3000,{$corridor}););out body;";

        $urls = array_values(array_unique(array_filter(array_merge(
            [config('services.overpass.url')],
            array_map('trim', explode(',', (string) config('services.overpass.fallback_urls')))
        ))));
        $response = null;
        foreach ($urls as $url) {
            try {
                $candidate = Http::asForm()->timeout(42)->post($url, ['data' => $query]);
                if ($candidate->successful() && is_array($candidate->json('elements'))) { $response = $candidate; break; }
            } catch (\Throwable) { }
        }
        if (!$response) return ['available' => false, 'items' => []];

        $items = collect($response->json('elements', []))->map(function ($element) use ($geometry) {
            $lat = $element['lat'] ?? data_get($element, 'center.lat');
            $lng = $element['lon'] ?? data_get($element, 'center.lon');
            if ($lat === null || $lng === null || !$this->nearRoute((float)$lat, (float)$lng, $geometry)) return null;
            $tags = $element['tags'] ?? [];
            return [
                'osm_id' => $element['id'],
                'name' => $tags['name'] ?? $tags['operator'] ?? 'Unnamed toll plaza',
                'latitude' => (float) $lat,
                'longitude' => (float) $lng,
                'price' => $this->parsePrice($tags['charge'] ?? null),
                'currency' => 'INR',
                'operator' => $tags['operator'] ?? null,
                'reference' => $tags['ref'] ?? null,
            ];
        })->filter()->unique('osm_id')->values()->all();

        return ['available' => true, 'items' => $items];
    }

    private function nearRoute(float $lat, float $lng, array $geometry): bool
    {
        $sample = max(1, (int) floor(count($geometry) / 500));
        for ($i = 0; $i < count($geometry); $i += $sample) {
            [$routeLng, $routeLat] = $geometry[$i];
            $x = deg2rad($lng - $routeLng) * cos(deg2rad(($lat + $routeLat) / 2));
            $y = deg2rad($lat - $routeLat);
            if (6371 * sqrt($x * $x + $y * $y) <= 1.5) return true;
        }
        return false;
    }

    private function parsePrice(?string $charge): ?float
    {
        if (!$charge || !preg_match('/(?:INR|₹)?\s*([0-9]+(?:\.[0-9]+)?)/i', $charge, $m)) return null;
        return round((float) $m[1], 2);
    }
}
