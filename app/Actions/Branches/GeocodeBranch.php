<?php

declare(strict_types=1);

namespace App\Actions\Branches;

use App\Models\Branch;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Puts a branch on the map. The owner types an address, not coordinates, so the address is looked
 * up once (OpenStreetMap's Nominatim, no key needed) and the result is stored on the branch; the
 * website then shows a real map instead of a "get directions" card.
 *
 * Only the branch's own postal address is sent, never anything about the restaurant's people, and
 * the request identifies itself as a generic client. A failure is not an error the owner needs to
 * see: the branch simply stays without coordinates and the card stays.
 */
final class GeocodeBranch
{
    public const string ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    /** True when the branch now has coordinates. */
    public function handle(Branch $branch, bool $force = false): bool
    {
        if (! $force && $this->placed($branch)) {
            return true;
        }

        $query = $this->address($branch);
        if ($query === null || config('dinein.geocoding', true) === false) {
            return false;
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders(['User-Agent' => 'DineInRestaurantSites/1.0', 'Accept-Language' => 'en'])
                ->get(self::ENDPOINT, ['q' => $query, 'format' => 'jsonv2', 'limit' => 1, 'addressdetails' => 0]);

            $hit = $response->successful() ? ($response->json()[0] ?? null) : null;
            if (! is_array($hit) || ! isset($hit['lat'], $hit['lon'])) {
                return false;
            }

            $lat = (float) $hit['lat'];
            $lng = (float) $hit['lon'];
            if (abs($lat) > 90 || abs($lng) > 180 || ($lat === 0.0 && $lng === 0.0)) {
                return false;
            }

            $branch->forceFill(['latitude' => round($lat, 7), 'longitude' => round($lng, 7)])->saveQuietly();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public function placed(Branch $branch): bool
    {
        return $branch->latitude !== null && $branch->longitude !== null
            && ((float) $branch->latitude !== 0.0 || (float) $branch->longitude !== 0.0);
    }

    /** The one-line address to look up, or null when there is too little to go on. */
    public function address(Branch $branch): ?string
    {
        $line = trim(implode(', ', array_filter([
            $branch->address_line1,
            $branch->city,
            $branch->region,
            $branch->postal_code,
            $branch->country_code,
        ])));

        // A city on its own would drop a pin in the middle of town; a street is the least we need.
        return trim((string) $branch->address_line1) !== '' && $line !== '' ? $line : null;
    }
}
