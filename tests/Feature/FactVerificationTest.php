<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesTestData;
use Tests\TestCase;

class FactVerificationTest extends TestCase
{
    use MakesTestData, RefreshDatabase;

    public function test_extraction_saves_only_unverified_suggestions(): void
    {
        $business = $this->makeBusiness();
        $this->makeSource($business, 'Call +91 98765 43210 or write hello@sharmabakery.example');

        $facts = new FactService();

        $this->assertSame(2, $facts->extractAll($business));
        $this->assertSame(0, $business->facts()->where('status', 'user_confirmed')->count());
        $this->assertSame([], $facts->confirmedFacts($business));   // nothing for the AI to receive
    }

    public function test_sources_that_were_not_read_are_ignored(): void
    {
        $business = $this->makeBusiness();
        $this->makeSource($business, 'Call 98765 43210', 'suggested');
        $this->makeSource($business, 'Call 98123 45678', 'failed');

        $this->assertSame(0, (new FactService())->extractAll($business));
    }

    public function test_two_different_phones_are_a_conflict_until_the_user_confirms_one(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->makeSource($business, 'Call 98765 43210');
        $this->makeSource($business, 'Call 98123 45678');

        $facts = new FactService();
        $facts->extractAll($business);

        $this->assertTrue($facts->hasConflicts($business));

        $first = $business->facts()->where('value', 'like', '%98765%')->firstOrFail();

        $this->actingAs($owner)->post("/businesses/{$business->id}/facts/{$first->id}/confirm");

        $this->assertFalse($facts->hasConflicts($business));
        $this->assertSame('user_confirmed', $first->fresh()->status);
        $this->assertSame('rejected', $business->facts()->where('value', 'like', '%98123%')->first()->status);
    }

    public function test_the_same_number_written_differently_is_not_a_conflict(): void
    {
        $business = $this->makeBusiness();
        $this->makeSource($business, 'Phone +91 98765 43210');
        $this->makeSource($business, 'Mobile 098765-43210');

        $facts = new FactService();
        $facts->extractAll($business);

        $this->assertSame(1, $business->facts()->where('field_name', 'phone')->count());
        $this->assertFalse($facts->hasConflicts($business));
    }

    public function test_extraction_never_changes_a_confirmed_fact(): void
    {
        $business = $this->makeBusiness();
        $confirmed = $this->addFact($business, 'phone', '+91 98765 43210');
        $this->makeSource($business, 'Call 98123 45678');

        $facts = new FactService();
        $facts->extractAll($business);

        $this->assertSame('+91 98765 43210', $confirmed->fresh()->value);
        $this->assertSame('user_confirmed', $confirmed->fresh()->status);
        $this->assertFalse($facts->hasConflicts($business));   // the confirmed value wins
        $this->assertSame(['phone' => ['+91 98765 43210']], $facts->confirmedFacts($business));
    }

    public function test_a_dismissed_fact_does_not_come_back(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->makeSource($business, 'Call 98765 43210');

        $facts = new FactService();
        $this->assertSame(1, $facts->extractAll($business));

        $fact = $business->facts()->firstOrFail();
        $this->actingAs($owner)->post("/businesses/{$business->id}/facts/{$fact->id}/reject");

        $this->assertSame(0, $facts->extractAll($business));
        $this->assertSame('rejected', $fact->fresh()->status);
    }

    public function test_missing_facts_are_reported_and_never_invented(): void
    {
        $business = $this->makeBusiness();
        $this->addFact($business, 'phone', '+91 98765 43210');

        $review = (new FactService())->review($business);

        $this->assertContains('Address', $review['missing']);
        $this->assertContains('Opening hours', $review['missing']);
        $this->assertNotContains('Phone', $review['missing']);
    }

    public function test_a_second_confirmed_phone_is_refused(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->addFact($business, 'phone', '+91 98765 43210');

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/facts", ['field_name' => 'phone', 'value' => '+91 98123 45678'])
            ->assertSessionHasErrors('value');

        $this->assertSame(1, $business->facts()->where('status', 'user_confirmed')->count());
    }

    public function test_bad_phone_numbers_and_emails_are_rejected(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/facts", ['field_name' => 'phone', 'value' => '123'])
            ->assertSessionHasErrors('value');

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/facts", ['field_name' => 'email', 'value' => 'not-an-email'])
            ->assertSessionHasErrors('value');

        $this->actingAs($owner)
            ->post("/businesses/{$business->id}/facts", ['field_name' => 'made_up_field', 'value' => 'x'])
            ->assertSessionHasErrors('field_name');
    }
}