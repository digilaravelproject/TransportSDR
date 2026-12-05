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
        $tollDataAvailable = $tollResult['available'];
        $knownPrice = collect($tolls)->sum(fn ($t) => $t['price'] ?? 0);
        $unknownPrices = collect($tolls)->whereNull('price')->count();

        return [
            'distance_meters' => (int) round($route['distance']),
            'distance_km' => round($route['distance'] / 1000, 2),
            'duration_seconds' => (int) round($route['duration']),
            'duration_minutes' => (int) ceil($route['duration'] / 60),
            'toll_count' => count($tolls),
            'known_toll_price_total' => round($knownPrice, 2),
            'total_toll_price' => $tollDataAvailable && $unknownPrices === 0 ? round($knownPrice, 2) : null,
            'currency' => 'INR',
            'toll_data_available' => $tollDataAvailable,
            'pricing_complete' => $tollDataAvailable && $unknownPrices === 0,
            'unknown_price_count' => $unknownPrices,
            'tolls' => $tolls,
            'provider' => 'OpenStreetMap / OSRM / Overpass (free)',
            'pricing_note' => !$tollDataAvailable
                ? 'Toll metadata service is temporarily unavailable; distance and duration are still valid.'
                : ($unknownPrices ? 'OpenStreetMap does not publish a price for every toll plaza; unknown prices are returned as null and excluded from the known total.' : null),
        ];
    }

    private function findTolls(array $geometry): array
    {
        if (!$geometry) return ['available' => false, 'items' => []];
        $lats = array_column($geometry, 1); $lngs = array_column($geometry, 0);
        $bbox = implode(',', [min($lats) - .02, min($lngs) - .02, max($lats) + .02, max($lngs) + .02]);
        $query = "[out:json][timeout:20];(node[barrier=toll_booth]({$bbox});node[amenity=toll_booth]({$bbox});way[barrier=toll_booth]({$bbox}););out center tags;";

        try {
            $response = Http::asForm()->timeout(25)->retry(1, 300)
                ->post(config('services.overpass.url'), ['data' => $query]);
            if (!$response->successful()) return ['available' => false, 'items' => []];
        } catch (\Throwable) { return ['available' => false, 'items' => []]; }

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
