<?php

namespace Tests\Concerns;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\Source;
use App\Models\User;
use App\Models\Website;
use App\Services\FactService;
use App\Services\WebsiteEditor;
use Illuminate\Support\Facades\Http;

trait MakesTestData
{
    // A business owned by $user (a new user if none is given).
    protected function makeBusiness(?User $user = null, string $name = 'Sharma Bakery', ?string $city = 'Mumbai'): Business
    {
        $user = $user ?? User::factory()->create();

        return $user->businesses()->create([
            'name' => $name,
            'name_normalized' => Business::normalizeName($name),
            'city' => $city,
        ]);
    }

    // A fact. By default it is already confirmed by the user.
    protected function addFact(Business $business, string $field, string $value, string $status = 'user_confirmed'): BusinessFact
    {
        return $business->facts()->create([
            'field_name' => $field,
            'value' => $value,
            'value_key' => (new FactService())->makeKey($field, $value),
            'status' => $status,
        ]);
    }

    // A source we have "read", with the given text.
    protected function makeSource(Business $business, string $text, string $status = 'done'): Source
    {
        return $business->sources()->create([
            'type' => 'website',
            'url' => 'https://example.test/' . uniqid(),
            'status' => $status,
            'extracted_text' => $text,
        ]);
    }

    // A generated website. $overrides replaces parts of the sample content.
    protected function makeWebsite(Business $business, array $overrides = [], string $status = 'draft'): Website
    {
        $content = array_replace_recursive([
            'header' => [
                'business_name' => $business->name,
                'nav' => [
                    ['label' => 'About', 'anchor' => 'about'],
                    ['label' => 'Services', 'anchor' => 'services'],
                    ['label' => 'Gallery', 'anchor' => 'gallery'],
                    ['label' => 'Contact', 'anchor' => 'contact'],
                ],
            ],
            'hero' => ['headline' => 'Fresh bread daily', 'subheadline' => 'Baked every morning.', 'button_text' => 'Contact us'],
            'about' => ['title' => 'About us', 'body' => 'A neighbourhood bakery.'],
            'services' => ['title' => 'What we bake', 'intro' => 'Our favourites.', 'items' => []],
            'gallery' => ['title' => 'Gallery', 'image_ids' => []],
            'contact' => ['title' => 'Contact', 'intro' => 'Say hello.', 'phone' => '', 'email' => '', 'address' => '', 'opening_hours' => ''],
            'footer' => ['tagline' => 'Thank you', 'business_name' => $business->name, 'year' => 2026],
            'style' => ['template' => 'classic', 'accent' => 'blue'],
        ], $overrides);

        // Fill the fact fields from the confirmed facts, so the website is not "out of date".
        $content = (new WebsiteEditor())->refreshFacts($business, $content);

        return $business->website()->create([
            'slug' => Website::makeUniqueSlug($business->name),
            'template' => 'classic',
            'status' => $status,
            'content' => $content,
            'published_content' => $status === 'published' ? $content : null,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    // Makes every AI call return $answer (an array becomes JSON). No real internet call happens.
    protected function fakeAi(array|string $answer, int $status = 200): void
    {
        config([
            'ai.provider' => 'groq',
            'ai.groq.api_key' => 'test-key-123',
            'ai.groq.model' => 'test-model',
            'ai.max_attempts' => 1,
        ]);

        $content = is_array($answer) ? json_encode($answer) : $answer;

        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
            ], $status),
        ]);
    }
}