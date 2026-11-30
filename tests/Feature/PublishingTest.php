<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestData;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use MakesTestData, RefreshDatabase;

    // A tiny real PNG image.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function test_a_draft_is_not_public(): void
    {
        $website = $this->makeWebsite($this->makeBusiness());

        $this->get("/sites/{$website->slug}")->assertNotFound();
        $this->get('/sites/does-not-exist')->assertNotFound();
        $this->get('/sites/Bad_Slug!')->assertNotFound();
    }

    public function test_a_published_site_is_public_and_not_marked_as_a_preview(): void
    {
        $website = $this->makeWebsite($this->makeBusiness(), [], 'published');

        $this->get("/sites/{$website->slug}")
            ->assertOk()
            ->assertSee('Fresh bread daily')
            ->assertDontSee('only you can see this draft');
    }

    public function test_publishing_needs_the_review_checkbox(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/publish")
            ->assertSessionHasErrors('confirm_reviewed');

        $this->assertSame('draft', $website->fresh()->status);
    }

    public function test_publishing_copies_the_draft_to_the_live_copy(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/publish", ['confirm_reviewed' => '1'])
            ->assertSessionHasNoErrors();

        $website->refresh();

        $this->assertSame('published', $website->status);
        $this->assertSame($website->content, $website->published_content);
        $this->assertSame(1, $website->revisions()->where('change_type', 'published')->count());
    }

    public function test_publishing_is_blocked_by_a_conflict(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210', 'unverified');
        $this->addFact($business, 'phone', '+91 98123 45678', 'unverified');
        $website = $this->makeWebsite($business);

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/publish", ['confirm_reviewed' => '1'])
            ->assertSessionHasErrors('publish');

        $this->assertSame('draft', $website->fresh()->status);
    }

    public function test_publishing_is_blocked_when_the_facts_on_the_website_are_out_of_date(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');
        $website = $this->makeWebsite($business);

        // A new confirmed fact appears AFTER the website was made.
        $this->addFact($business, 'email', 'hello@sharmabakery.example');

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/website/publish", ['confirm_reviewed' => '1'])
            ->assertSessionHasErrors('publish');

        $this->assertSame('draft', $website->fresh()->status);
    }

    public function test_the_live_site_ignores_draft_edits_until_published_again(): void
    {
        $business = $this->makeBusiness();
        $website = $this->makeWebsite($business, [], 'published');

        $draft = $website->content;
        $draft['hero']['headline'] = 'A draft headline nobody should see yet';
        $website->update(['content' => $draft]);

        $this->get("/sites/{$website->slug}")
            ->assertSee('Fresh bread daily')
            ->assertDontSee('A draft headline nobody should see yet');
    }

    public function test_unpublishing_takes_the_site_offline(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $website = $this->makeWebsite($business, [], 'published');

        $this->actingAs($owner)->post("/businesses/{$business->id}/website/unpublish");

        $this->assertNull($website->fresh()->published_content);
        $this->get("/sites/{$website->slug}")->assertNotFound();
    }

    public function test_only_photos_of_the_published_site_can_be_fetched(): void
    {
        Storage::fake('local');
        $business = $this->makeBusiness();

        Storage::disk('local')->put('businesses/1/pic.png', base64_decode(self::PNG));
        Storage::disk('local')->put('businesses/1/menu.pdf', 'pdf bytes');

        $listed = $business->sources()->create(['type' => 'image', 'file_path' => 'businesses/1/pic.png', 'mime_type' => 'image/png', 'status' => 'done']);
        $website = $this->makeWebsite($business, [], 'published');   // the website lists the photo above

        // These are added AFTER publishing, so they are not part of the published site.
        $unlisted = $business->sources()->create(['type' => 'image', 'file_path' => 'businesses/1/pic.png', 'mime_type' => 'image/png', 'status' => 'done']);
        $pdf = $business->sources()->create(['type' => 'document', 'file_path' => 'businesses/1/menu.pdf', 'mime_type' => 'application/pdf', 'status' => 'done']);

        $this->get("/sites/{$website->slug}/photos/{$listed->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get("/sites/{$website->slug}/photos/{$unlisted->id}")->assertNotFound();
        $this->get("/sites/{$website->slug}/photos/{$pdf->id}")->assertNotFound();

        $website->update(['status' => 'draft', 'published_content' => null]);
        $this->get("/sites/{$website->slug}/photos/{$listed->id}")->assertNotFound();
    }

    public function test_hostile_content_is_shown_as_text_and_never_runs(): void
    {
        $website = $this->makeWebsite($this->makeBusiness(), [], 'published');

        $live = $website->published_content;
        $live['hero']['headline'] = '<script>alert(1)</script>';
        $live['contact']['phone'] = 'javascript:alert(1)';
        $website->update(['published_content' => $live]);

        $this->get("/sites/{$website->slug}")
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('href="javascript:', false);
    }

    public function test_an_unknown_accent_falls_back_to_blue(): void
    {
        $website = $this->makeWebsite($this->makeBusiness(), [], 'published');

        $live = $website->published_content;
        $live['style']['accent'] = 'hotpink';
        $website->update(['published_content' => $live]);

        $this->get("/sites/{$website->slug}")->assertOk()->assertSee('bg-blue-600');
    }

    public function test_empty_sections_are_hidden(): void
    {
        // No services, photos or contact facts were confirmed.
        $website = $this->makeWebsite($this->makeBusiness(), [], 'published');

        $this->get("/sites/{$website->slug}")
            ->assertSee('id="about"', false)
            ->assertDontSee('id="services"', false)
            ->assertDontSee('id="gallery"', false)
            ->assertDontSee('id="contact"', false);
    }

    public function test_public_pages_send_security_headers(): void
    {
        $website = $this->makeWebsite($this->makeBusiness(), [], 'published');

        $response = $this->get("/sites/{$website->slug}")->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_slugs_are_cleaned_and_unique(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner, 'First Shop');
        $website = $this->makeWebsite($business);
        $other = $this->makeWebsite($this->makeBusiness(null, 'Taken Name'));
        $url = "/businesses/{$business->id}/website/slug";

        $this->actingAs($owner)->put($url, ['slug' => 'My New Bakery!!'])->assertSessionHasNoErrors();
        $this->assertSame('my-new-bakery', $website->fresh()->slug);

        $this->actingAs($owner)->put($url, ['slug' => 'ab'])->assertSessionHasErrors('slug');
        $this->actingAs($owner)->put($url, ['slug' => $other->slug])->assertSessionHasErrors('slug');
        $this->actingAs($owner)->put($url, ['slug' => '!!!'])->assertSessionHasErrors('slug');

        $this->assertSame('my-new-bakery', $website->fresh()->slug);
        $this->assertSame('same-name', Website::makeUniqueSlug('Same Name'));
        $this->makeWebsite($this->makeBusiness(null, 'Same Name'));
        $this->assertSame('same-name-2', Website::makeUniqueSlug('Same Name'));
    }
}