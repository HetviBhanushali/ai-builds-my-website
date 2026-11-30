<?php

namespace Tests\Feature;

use App\Models\AiGenerationLog;
use App\Models\User;
use App\Services\FactService;
use App\Services\WebsiteBuilderService;
use App\Services\WebsiteEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesTestData;
use Tests\TestCase;

class WebsiteEditingTest extends TestCase
{
    use MakesTestData, RefreshDatabase;

    // Checks that at least one flagged detail contains $needle.
    private function assertFlagged(array $flagged, string $needle): void
    {
        foreach ($flagged as $item) {
            if (str_contains($item, $needle)) {
                $this->assertTrue(true);

                return;
            }
        }

        $this->fail("The fact guard did not flag \"{$needle}\". It flagged: " . implode(' | ', $flagged));
    }

    public function test_the_fact_guard_flags_invented_details(): void
    {
        $business = $this->makeBusiness();
        $this->addFact($business, 'phone', '+91 98765 43210');

        $flagged = (new WebsiteBuilderService())->findInventedDetails($business, [
            'hero' => [
                'headline' => 'Call us on 99999 00000 or write to fake@nowhere.com',
                'subheadline' => 'Open 9am to 6pm, serving you since 1990 with over 10 years of experience. Cakes from ₹500.',
                'button_text' => 'Visit www.fake-site.com',
            ],
        ]);

        foreach (['99999 00000', 'fake@nowhere.com', '9am', 'since 1990', '10 years', '₹500', 'www.fake-site.com'] as $needle) {
            $this->assertFlagged($flagged, $needle);
        }
    }

    public function test_the_fact_guard_allows_confirmed_facts(): void
    {
        $business = $this->makeBusiness();
        $this->addFact($business, 'phone', '+91 98765 43210');
        $this->addFact($business, 'opening_hours', 'Open 9am to 6pm');

        $flagged = (new WebsiteBuilderService())->findInventedDetails($business, [
            'hero' => ['headline' => 'Welcome to Sharma Bakery in Mumbai', 'subheadline' => 'Call 98765 43210. Open 9am to 6pm.'],
        ]);

        $this->assertSame([], $flagged);
    }

    public function test_facts_on_the_website_come_from_confirmed_facts_not_from_the_ai(): void
    {
        $business = $this->makeBusiness();
        $this->addFact($business, 'phone', '+91 98765 43210');
        $this->addFact($business, 'service', 'Birthday cakes');
        $this->addFact($business, 'email', 'maybe@unconfirmed.example', 'unverified');

        $copy = [
            'hero' => ['headline' => 'H', 'subheadline' => 'S', 'button_text' => 'B'],
            'about' => ['title' => 'A', 'body' => ''],
            'services' => ['title' => 'T', 'intro' => 'I'],
            'gallery' => ['title' => 'G'],
            'contact' => ['title' => 'C', 'intro' => 'I'],
            'footer' => ['tagline' => 'F'],
            'style' => ['accent' => 'green'],
        ];

        $content = (new WebsiteBuilderService())->assembleContent($business, $copy);

        $this->assertSame('+91 98765 43210', $content['contact']['phone']);
        $this->assertSame(['Birthday cakes'], $content['services']['items']);
        $this->assertSame('', $content['contact']['email']);     // only a suggestion, so it stays empty
        $this->assertSame('', $content['contact']['address']);   // never confirmed, so it stays missing
    }

    public function test_regenerating_one_section_changes_only_that_section(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $this->addFact($business, 'service', 'Birthday cakes');
        $website = $this->makeWebsite($business);
        $before = $website->content;

        $this->fakeAi(['headline' => 'A brand new headline', 'subheadline' => 'A new subheadline', 'button_text' => 'Call now']);

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/sections/hero/regenerate")
            ->assertSessionHasNoErrors();

        $after = $website->fresh()->content;

        $this->assertSame('A brand new headline', $after['hero']['headline']);

        foreach ($before as $section => $value) {
            if ($section !== 'hero') {
                $this->assertSame($value, $after[$section], "The {$section} section must not change");
            }
        }

        $this->assertSame(1, $website->revisions()->where('change_type', 'ai_regenerated')->count());
    }

    public function test_a_regeneration_with_invented_details_changes_nothing(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);
        $before = $website->content;

        $this->fakeAi(['headline' => 'Call 99999 00000 now', 'subheadline' => 'S', 'button_text' => 'B']);

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/sections/hero/regenerate")
            ->assertSessionHasErrors('website');

        $this->assertSame($before, $website->fresh()->content);
        $this->assertSame(1, AiGenerationLog::where('error_message', 'like', 'Fact guard rejected%')->count());
    }

    public function test_regeneration_is_blocked_while_facts_conflict(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210', 'unverified');
        $this->addFact($business, 'phone', '+91 98123 45678', 'unverified');
        $website = $this->makeWebsite($business);

        Http::fake();

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/sections/hero/regenerate")
            ->assertSessionHasErrors('website');

        Http::assertNothingSent();   // the AI was never even asked
    }

    public function test_user_edits_are_cleaned_and_unknown_details_cause_a_warning(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);

        $this->actingAs($owner)
            ->put("/businesses/{$business->id}/website/sections/about", [
                'about' => ['title' => '<b>Hi</b>', 'body' => 'Open 9am, call 98000 11111'],
            ])
            ->assertSessionHas('warning');

        $content = $website->fresh()->content;

        $this->assertSame('Hi', $content['about']['title']);                          // tags removed
        $this->assertSame('Open 9am, call 98000 11111', $content['about']['body']);   // saved: the owner decides
    }

    public function test_an_unknown_section_or_accent_is_rejected(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);

        $this->actingAs($owner)
            ->put("/businesses/{$business->id}/website/sections/hacker", ['hacker' => ['x' => 'y']])
            ->assertNotFound();

        $this->actingAs($owner)
            ->put("/businesses/{$business->id}/website/sections/style", ['style' => ['accent' => 'hotpink']])
            ->assertSessionHasErrors('style.accent');

        $this->assertSame('blue', $website->fresh()->content['style']['accent']);
    }

    public function test_restoring_brings_back_old_words_with_the_current_facts(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);
        $editUrl = "/businesses/{$business->id}/website/sections/about";

        $this->actingAs($owner)->put($editUrl, ['about' => ['title' => 'First', 'body' => 'x']]);
        $this->actingAs($owner)->put($editUrl, ['about' => ['title' => 'Second', 'body' => 'x']]);

        // The confirmed phone changes after those versions were saved.
        $business->facts()->where('field_name', 'phone')->delete();
        $this->addFact($business, 'phone', '+91 98123 45678');

        $this->assertTrue((new WebsiteEditor())->factsAreStale($business, $website->fresh()->content));

        $first = $website->revisions()->orderBy('id')->firstOrFail();
        $this->actingAs($owner)->post("/businesses/{$business->id}/website/revisions/{$first->id}/restore");

        $content = $website->fresh()->content;

        $this->assertSame('First', $content['about']['title']);               // the old words are back
        $this->assertSame('+91 98123 45678', $content['contact']['phone']);   // with the CURRENT facts
        $this->assertSame(1, $website->revisions()->where('change_type', 'restored')->count());
        $this->assertSame(3, $website->revisions()->count());                  // history was never shortened
    }
}