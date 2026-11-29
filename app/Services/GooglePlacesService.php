<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GooglePlacesService
{
    // Always returns ['places' => [...], 'error' => string|null].
    // Each place is ['name' => ..., 'url' => ..., 'details' => "Name: ...\nAddress: ..."].
    public function findPlaces(string $query): array
    {
        $apiKey = config('research.google_places_api_key');

        if (! $apiKey) {
            return $this->failure('Google Places is not set up. Add GOOGLE_PLACES_API_KEY to your .env file.');
        }

        try {
            $response = Http::withHeaders([
                'X-Goog-Api-Key' => $apiKey,
                // Google only returns the fields we ask for (and bills by the fields we ask for).
                'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress,places.nationalPhoneNumber,places.websiteUri,places.googleMapsUri',
            ])
                ->timeout(10)
                ->post('https://places.googleapis.com/v1/places:searchText', [
                    'textQuery' => $query,
                    'pageSize' => 5,
                ]);
        } catch (\Throwable $error) {
            Log::warning('Google Places could not be reached', ['error' => $error->getMessage()]);

            return $this->failure('Google Places could not be reached. Please try again later.');
        }

        if ($response->failed()) {
            Log::warning('Google Places returned an error', ['status' => $response->status()]);

            return $this->failure('Google Places refused the request. Check the API key, that "Places API (New)" is enabled, and that billing is on.');
        }

        $places = [];

        foreach ($response->json('places', []) as $place) {
            $name = $place['displayName']['text'] ?? null;

            if (! $name) {
                continue;
            }

            // We save the facts as simple "Label: value" lines. Phase 7 will read them.
            $lines = ['Name: ' . $name];

            if (! empty($place['formattedAddress'])) {
                $lines[] = 'Address: ' . $place['formattedAddress'];
            }

            if (! empty($place['nationalPhoneNumber'])) {
                $lines[] = 'Phone: ' . $place['nationalPhoneNumber'];
            }

            if (! empty($place['websiteUri'])) {
                $lines[] = 'Website: ' . $place['websiteUri'];
            }

            $places[] = [
                'name' => $name,
                'url' => $place['googleMapsUri'] ?? null,
                'details' => implode("\n", $lines),
            ];
        }

        return ['places' => $places, 'error' => null];
    }

    private function failure(string $message): array
    {
        return ['places' => [], 'error' => $message];
    }
}