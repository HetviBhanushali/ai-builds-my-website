<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesTestData;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use MakesTestData, RefreshDatabase;

    // Every page that belongs to one business.
    private function pagesOf($business): array
    {
        return [
            "/businesses/{$business->id}",
            "/businesses/{$business->id}/edit",
            "/businesses/{$business->id}/facts",
            "/businesses/{$business->id}/website",
            "/businesses/{$business->id}/website/preview",
            "/businesses/{$business->id}/website/publish",
        ];
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $business = $this->makeBusiness();

        foreach (array_merge(['/dashboard'], $this->pagesOf($business)) as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_another_user_gets_a_404_on_every_page_of_a_business(): void
    {
        $business = $this->makeBusiness();
        $this->makeWebsite($business);
        $intruder = User::factory()->create();

        foreach ($this->pagesOf($business) as $url) {
            $this->actingAs($intruder)->get($url)->assertNotFound();
        }
    }

    public function test_another_user_cannot_change_anything(): void
    {
        $business = $this->makeBusiness();
        $this->makeWebsite($business);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->post("/businesses/{$business->id}/facts/extract")->assertNotFound();
        $this->actingAs($intruder)->post("/businesses/{$business->id}/website/publish", ['confirm_reviewed' => '1'])->assertNotFound();
        $this->actingAs($intruder)->post("/businesses/{$business->id}/website/unpublish")->assertNotFound();
        $this->actingAs($intruder)->delete("/businesses/{$business->id}")->assertNotFound();

        $this->assertDatabaseHas('businesses', ['id' => $business->id]);
    }

    public function test_the_owner_can_open_their_pages(): void
    {
        $owner = User::factory()->create();
        $business = $this->makeBusiness($owner);
        $this->makeWebsite($business);

        foreach (array_merge(['/dashboard'], $this->pagesOf($business)) as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }
}