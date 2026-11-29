<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebSearchService
{
    // Always returns ['results' => [...], 'error' => string|null].
    // Each result is ['title' => ..., 'url' => ..., 'snippet' => ...].
    public function search(string $query): array
    {
        $apiKey = config('research.tavily_api_key');

        if (! $apiKey) {
            return $this->failure('Web search is not set up. Add TAVILY_API_KEY to your .env file.');
        }

        try {
            // withToken() sends the header:  Authorization: Bearer <key>
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(10)
                ->post('https://api.tavily.com/search', [
                    'query' => $query,
                    'max_results' => 8,
                    'search_depth' => 'basic',   // "basic" costs 1 credit, "advanced" costs 2
                    'include_answer' => false,   // we do NOT want an AI-written answer, only sources
                ]);
        } catch (\Throwable $error) {
            Log::warning('Web search could not be reached', ['error' => $error->getMessage()]);

            return $this->failure('The search service could not be reached. Please try again later.');
        }

        if ($response->status() === 429) {
            return $this->failure('Too many searches right now. Please wait a moment and try again.');
        }

        if ($response->failed()) {
            // We log the status code only. We never log the API key.
            Log::warning('Web search returned an error', ['status' => $response->status()]);

            return $this->failure('The search service returned an error. Check your API key, and that your free monthly credits are not used up.');
        }

        $results = [];

        // json('results', []) reads response["results"], or an empty list if it is missing.
        foreach ($response->json('results', []) as $item) {
            if (empty($item['url']) || ! is_string($item['url'])) {
                continue;
            }

            $results[] = [
                'title' => $this->plainText($item['title'] ?? ''),
                'url' => $item['url'],
                // "content" is a short excerpt from the page, chosen by the search service.
                'snippet' => mb_substr($this->plainText($item['content'] ?? ''), 0, 1000),
            ];
        }

        return ['results' => $results, 'error' => null];
    }

    // Search results can contain bits of HTML. Turn them into plain text.
    private function plainText(string $text): string
    {
        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function failure(string $message): array
    {
        return ['results' => [], 'error' => $message];
    }
}