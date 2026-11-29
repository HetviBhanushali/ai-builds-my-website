<?php

return [
    // The keys come from .env. We read them here, and the rest of our code
    // uses config('research.tavily_api_key') instead of calling env() directly.
    'tavily_api_key' => env('TAVILY_API_KEY'),
    'google_places_api_key' => env('GOOGLE_PLACES_API_KEY'),

    // Safety limits for reading web pages.
    'max_page_bytes' => 2 * 1024 * 1024,   // never read more than 2 MB of a page
    'max_redirects' => 3,                  // follow at most 3 redirects
    'timeout_seconds' => 8,                // give up on a slow website after 8 seconds

    // We tell websites who we are.
    'user_agent' => 'AIBuildsMyWebsiteBot/1.0 (internship project)',
];