<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\GooglePlacesService;
use App\Services\UrlFetchService;
use App\Services\WebSearchService;
use Illuminate\Http\Request;

class ResearchController extends Controller
{
    // Read the page behind a saved link (or a web search result).
    public function readLink(Request $request, $id, $sourceId, UrlFetchService $fetcher)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $source = $business->sources()->findOrFail($sourceId);

        // Only real web links can be read. Google Places data is already saved, not fetched.
        $readableTypes = ['website', 'social', 'google_business', 'web_search'];

        if ($source->url === null || ! in_array($source->type, $readableTypes, true)) {
            abort(404);
        }

        $result = $fetcher->fetchPageText($source->url);

        $source->update([
            'status' => $result['status'],           // done, blocked or failed
            'extracted_text' => $result['text'],
            'error_message' => $result['message'],
        ]);

        return back()->with('status', 'We tried to read the link. Check the result below.');
    }

    // Search the web for this business and save the results as SUGGESTIONS.
    public function searchWeb(Request $request, $id, WebSearchService $search)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        // Brave allows queries up to 400 characters, so we keep ours shorter.
        $query = mb_substr(trim($business->name . ' ' . $business->city), 0, 300);

        $found = $search->search($query);

        if ($found['error'] !== null) {
            return back()->withErrors(['research' => $found['error']]);
        }

        $added = 0;

        foreach ($found['results'] as $result) {
            if (! $this->isWebUrl($result['url']) || $this->urlAlreadyAdded($business, $result['url'])) {
                continue;
            }

            $business->sources()->create([
                'type' => 'web_search',
                'url' => $result['url'],
                'original_name' => mb_substr($result['title'], 0, 255),
                'extracted_text' => $result['snippet'],   // only the short search snippet for now
                'status' => 'suggested',                  // NOT used until the user reads it
            ]);

            $added++;
        }

        $message = $added > 0
            ? "Added {$added} suggested result(s). They are not verified, so only read a page if it is really your business."
            : 'No new results were found.';

        return back()->with('status', $message);
    }

    // Look the business up on Google Places and save the candidates as SUGGESTIONS.
    public function searchPlaces(Request $request, $id, GooglePlacesService $places)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        $query = mb_substr(trim($business->name . ' ' . $business->city), 0, 300);

        $found = $places->findPlaces($query);

        if ($found['error'] !== null) {
            return back()->withErrors(['research' => $found['error']]);
        }

        $added = 0;

        foreach ($found['places'] as $place) {
            // Skip a listing we already saved.
            $alreadySaved = $business->sources()
                ->where('type', 'google_places')
                ->where('extracted_text', $place['details'])
                ->exists();

            if ($alreadySaved) {
                continue;
            }

            $business->sources()->create([
                'type' => 'google_places',
                // Only keep the Google Maps link if it really is a web address.
                'url' => ($place['url'] !== null && $this->isWebUrl($place['url'])) ? $place['url'] : null,
                'original_name' => mb_substr($place['name'], 0, 255),
                'extracted_text' => $place['details'],
                'status' => 'suggested',
            ]);

            $added++;
        }

        $message = $added > 0
            ? "Added {$added} Google listing(s). Click \"This is my business\" on the correct one and remove the others."
            : 'No new listings were found.';

        return back()->with('status', $message);
    }

    // The owner says "this Google listing is my business".
    public function confirmPlace(Request $request, $id, $sourceId)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $source = $business->sources()->findOrFail($sourceId);

        if ($source->type !== 'google_places' || $source->status !== 'suggested') {
            abort(404);
        }

        $source->update(['status' => 'done']);

        return back()->with('status', 'Marked as your business listing.');
    }

    // Is this a normal http or https address that fits in our database column?
    private function isWebUrl(string $url): bool
    {
        return strlen($url) <= 2048 && preg_match('#^https?://#i', $url) === 1;
    }

    // Have we already saved this URL for the business? (with or without a trailing slash)
    private function urlAlreadyAdded(Business $business, string $url): bool
    {
        $clean = rtrim($url, '/');

        return $business->sources()->whereIn('url', [$clean, $clean . '/'])->exists();
    }
}