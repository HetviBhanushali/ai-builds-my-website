<?php

return [
    // Which AI to use: "groq" or "gemini". Change it in .env, no code edits needed.
    'provider' => env('AI_PROVIDER', 'groq'),

    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-20b'),
        'base_url' => 'https://api.groq.com/openai/v1',
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta/models',
    ],

    'timeout_seconds' => 30,       // give up on one request after 30 seconds
    'max_attempts' => 3,           // try up to 3 times when the service is busy or down
    'max_output_tokens' => 8192,   // the longest answer we accept
];