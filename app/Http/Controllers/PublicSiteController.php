<?php

namespace App\Http\Controllers;

use App\Models\Source;
use App\Models\Website;
use Illuminate\Support\Facades\Storage;

// Everything in this controller is PUBLIC: no login is needed.
// So every method must be careful about what it is willing to show.
class PublicSiteController extends Controller
{
    // The public website page.
    public function show(string $slug)
    {
        $website = $this->findPublished($slug);
        $content = $website->published_content;   // ONLY the live copy, never the draft

        // Only photos that are part of the published site, and that still exist.
        $images = [];

        foreach ($website->photoIds($content) as $number => $sourceId) {
            $images[] = [
                'url' => route('sites.photo', ['slug' => $website->slug, 'sourceId' => $sourceId]),
                'alt' => 'Photo ' . ($number + 1) . ' of ' . $content['header']['business_name'],
            ];
        }

        return response()
            ->view('sites.classic', [
                'content' => $content,
                'images' => $images,
                'isPreview' => false,
                'backUrl' => null,
            ])
            ->withHeaders([
                'Cache-Control' => 'public, max-age=60',
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'SAMEORIGIN',
                'Referrer-Policy' => 'strict-origin-when-cross-origin',
            ]);
    }

    // One photo of a published website.
    public function photo(string $slug, $sourceId)
    {
        $website = $this->findPublished($slug);

        // The photo must be listed in the PUBLISHED content. Any other id (a PDF, an unused
        // photo, another business's file) gives a 404, so ids cannot be guessed.
        abort_unless(in_array((int) $sourceId, $website->photoIds($website->published_content), true), 404);

        $source = Source::where('business_id', $website->business_id)
            ->where('type', 'image')
            ->findOrFail($sourceId);

        if ($source->file_path === null || ! Storage::disk('local')->exists($source->file_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($source->file_path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    // A website is visible only if it is published. Drafts give the same 404 as a missing page.
    private function findPublished(string $slug): Website
    {
        return Website::where('slug', $slug)
            ->where('status', 'published')
            ->whereNotNull('published_content')
            ->firstOrFail();
    }
}