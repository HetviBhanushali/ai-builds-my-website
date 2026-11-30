<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UrlFetchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    // SSRF: none of these addresses may ever be opened.
    public function test_dangerous_addresses_are_never_opened(): void
    {
        $fetcher = new UrlFetchService();

        $addresses = [
            'http://127.0.0.1',
            'http://localhost',
            'http://169.254.169.254/latest/meta-data/',
            'http://192.168.1.1',
            'http://10.0.0.5',
            'http://[::1]/',
            'http://2130706433/',
            'http://user:pass@example.com',
            'http://example.com:8080',
            'ftp://example.com',
            'file:///etc/passwd',
            'https://www.facebook.com/somepage',
            'https://www.google.com/maps/place/somewhere',
        ];

        foreach ($addresses as $address) {
            $result = $fetcher->fetchPageText($address);

            $this->assertNotSame('done', $result['status'], "{$address} must not be read");
            $this->assertNull($result['text'], "{$address} must return no text");
        }
    }

    // XSS: nothing may print unescaped output.
    public function test_no_view_prints_unescaped_output(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $this->assertStringNotContainsString(
                '{!!',
                $file->getContents(),
                $file->getRelativePathname() . ' uses unescaped output'
            );
        }
    }

    // CSRF: every POST form needs a token.
    public function test_every_post_form_has_a_csrf_token(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $contents = $file->getContents();

            $forms = preg_match_all('/<form\s[^>]*method="POST"/i', $contents);
            $tokens = preg_match_all('/@csrf/', $contents);

            $this->assertGreaterThanOrEqual($forms, $tokens, $file->getRelativePathname() . ' has a form without @csrf');
        }
    }

    // Secrets: no API key may be written into our code.
    public function test_no_api_keys_are_hard_coded(): void
    {
        $pattern = '/(gsk_[A-Za-z0-9]{10,}|AIza[0-9A-Za-z_-]{20,}|tvly-[A-Za-z0-9]{10,})/';

        foreach (['app', 'config', 'routes', 'resources', 'database'] as $folder) {
            foreach (File::allFiles(base_path($folder)) as $file) {
                $this->assertSame(0, preg_match($pattern, $file->getContents()), $file->getPathname() . ' contains something that looks like an API key');
            }
        }
    }

    // Uploads: they must not be reachable through public/.
    public function test_there_is_no_public_storage_link(): void
    {
        $this->assertFalse(
            is_link(public_path('storage')) || is_dir(public_path('storage')),
            'public/storage exists. Delete it: it can expose private uploads.'
        );
    }

    public function test_security_headers_are_sent_on_every_page(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_the_csp_is_only_used_outside_local_development(): void
    {
        $this->app['env'] = 'local';

        $this->get('/sites/anything')->assertNotFound()->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_a_wrong_password_gives_one_generic_message(): void
    {
        User::factory()->create(['email' => 'real@example.test']);

        $known = $this->post('/login', ['email' => 'real@example.test', 'password' => 'wrong']);
        $unknown = $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);

        // The same message either way, so attackers cannot find out which emails exist.
        $this->assertSame(
            session()->getOldInput('email') !== null ? $known->baseResponse->getSession()->get('errors')->first('email') : '',
            $unknown->baseResponse->getSession()->get('errors')->first('email')
        );
    }

    public function test_friendly_error_pages_are_used(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('Page not found');
    }
}