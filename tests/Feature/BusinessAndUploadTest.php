<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestData;
use Tests\TestCase;

class BusinessAndUploadTest extends TestCase
{
    use MakesTestData, RefreshDatabase;

    private function upload(User $user, $business, array $files)
    {
        return $this->actingAs($user)->post("/businesses/{$business->id}/files", [
            'category' => 'document',
            'files' => $files,
        ]);
    }

    public function test_a_duplicate_business_in_the_same_account_is_blocked(): void
    {
        $user = User::factory()->create();
        $this->makeBusiness($user, 'Sharma Bakery', 'Mumbai');

        $this->actingAs($user)
            ->post('/businesses', ['name' => 'sharma  bakery!', 'city' => 'Mumbai'])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, $user->businesses()->count());
    }

    public function test_the_same_name_in_another_city_is_allowed(): void
    {
        $user = User::factory()->create();
        $this->makeBusiness($user, 'Sharma Bakery', 'Mumbai');

        $this->actingAs($user)
            ->post('/businesses', ['name' => 'Sharma Bakery', 'city' => 'Pune'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $user->businesses()->count());
    }

    public function test_a_name_without_letters_or_numbers_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/businesses', ['name' => '!!!'])->assertSessionHasErrors('name');
    }

    public function test_links_must_be_http_or_https_and_not_repeated(): void
    {
        $user = User::factory()->create();
        $business = $this->makeBusiness($user);
        $url = "/businesses/{$business->id}/links";

        $this->actingAs($user)->post($url, ['type' => 'website', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $this->actingAs($user)->post($url, ['type' => 'website', 'url' => 'ftp://example.com/file'])->assertSessionHasErrors('url');

        $this->actingAs($user)->post($url, ['type' => 'website', 'url' => 'https://example.com'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post($url, ['type' => 'website', 'url' => 'https://example.com'])->assertSessionHasErrors('url');
    }

    public function test_php_svg_and_empty_files_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->makeBusiness($user);

        $this->upload($user, $business, [UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')])
            ->assertSessionHasErrors('files.0');

        $this->upload($user, $business, [UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"></svg>')])
            ->assertSessionHasErrors('files.0');

        $this->upload($user, $business, [UploadedFile::fake()->createWithContent('empty.txt', '')])
            ->assertSessionHasErrors('files.0');

        $this->assertSame(0, $business->sources()->count());
    }

    public function test_more_than_ten_files_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->makeBusiness($user);

        $files = [];

        for ($i = 1; $i <= 11; $i++) {
            $files[] = UploadedFile::fake()->createWithContent("note{$i}.txt", 'Hello');
        }

        $this->upload($user, $business, $files)->assertSessionHasErrors('files');
        $this->assertSame(0, $business->sources()->count());
    }

    public function test_files_are_stored_privately_under_a_random_name_and_read(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->makeBusiness($user);

        $this->upload($user, $business, [
            UploadedFile::fake()->createWithContent('my-secret-menu.txt', 'Phone: +91 98765 43210'),
        ])->assertSessionHasNoErrors();

        $source = $business->sources()->firstOrFail();

        // Stored outside public/, under a random name (the user's file name is never used as a path).
        $this->assertStringStartsWith("businesses/{$business->id}/", $source->file_path);
        $this->assertStringNotContainsString('secret', $source->file_path);
        Storage::disk('local')->assertExists($source->file_path);

        // The text was read.
        $this->assertSame('done', $source->status);
        $this->assertStringContainsString('98765', $source->extracted_text);
    }

    public function test_a_broken_pdf_is_marked_failed_and_does_not_crash(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->makeBusiness($user);

        $this->upload($user, $business, [UploadedFile::fake()->create('broken.pdf', 10, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $source = $business->sources()->firstOrFail();

        $this->assertSame('failed', $source->status);
        $this->assertNotEmpty($source->error_message);
    }
}