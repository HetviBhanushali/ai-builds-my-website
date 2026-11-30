<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Website;
use App\Models\WebsiteRevision;
use App\Services\WebsiteBuilderService;
use App\Services\WebsiteEditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// Everything here is for the OWNER (it sits behind the login).
class PublishController extends Controller
{
    // The Publish page: checklist, status, public address and the buttons.
    public function show(Request $request, $id, WebsiteBuilderService $builder, WebsiteEditor $editor)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $website = $business->website;

        if ($website === null || $website->content === null) {
            return redirect()
                ->route('websites.show', $business->id)
                ->withErrors(['website' => 'Generate the website first, then you can publish it.']);
        }

        $isPublished = $website->status === 'published';

        return view('websites.publish', [
            'business' => $business,
            'website' => $website,
            'isPublished' => $isPublished,
            // Is the draft different from what is live?
            'hasChanges' => $isPublished && $website->content !== $website->published_content,
            'readinessProblem' => $builder->readinessProblem($business),
            'stale' => $editor->factsAreStale($business, $website->content),
            'publicUrl' => route('sites.show', $website->slug),
        ]);
    }

    // Publish the website, or publish changes to a site that is already live.
    public function publish(Request $request, $id, WebsiteBuilderService $builder, WebsiteEditor $editor)
    {
        [$business, $website] = $this->findWebsite($request, $id);

        $request->validate(
            ['confirm_reviewed' => ['accepted']],
            ['confirm_reviewed.accepted' => 'Please tick the box to confirm that you have read the website and the information is correct.']
        );

        // The same checks as the checklist, repeated on the server.
        $problem = $builder->readinessProblem($business);

        if ($problem === null && $editor->factsAreStale($business, $website->content)) {
            $problem = 'Your confirmed facts have changed since the website was made. Open the Website page and click "Update facts" first.';
        }

        if ($problem !== null) {
            return back()->withErrors(['publish' => $problem]);
        }

        $wasPublished = $website->status === 'published';

        // Copy the draft to the live copy, and record it in the history, together or not at all.
        DB::transaction(function () use ($website, $request) {
            $website->update([
                'published_content' => $website->content,
                'status' => 'published',
                'published_at' => now(),
            ]);

            WebsiteRevision::create([
                'website_id' => $website->id,
                'user_id' => $request->user()->id,
                'section' => null,
                'change_type' => 'published',
                'content' => $website->content,
            ]);
        });

        return back()->with('status', $wasPublished
            ? 'Your changes are now live.'
            : 'Your website is now public.');
    }

    // Take the website offline. The draft is kept.
    public function unpublish(Request $request, $id)
    {
        [$business, $website] = $this->findWebsite($request, $id);

        $website->update([
            'status' => 'draft',
            'published_content' => null,   // nothing public is left behind
        ]);

        return back()->with('status', 'The website is no longer public. Your draft is still here.');
    }

    // Change the public address (slug).
    public function updateSlug(Request $request, $id)
    {
        [$business, $website] = $this->findWebsite($request, $id);

        // "My Bakery!" becomes "my-bakery" before we check it.
        $request->merge(['slug' => Str::slug((string) $request->input('slug', ''))]);

        $validated = $request->validate(
            [
                'slug' => [
                    'required', 'string', 'min:3', 'max:60',
                    'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                    // Unique among all websites, but it may keep its own current address.
                    Rule::unique('websites', 'slug')->ignore($website->id),
                ],
            ],
            [
                'slug.required' => 'Please enter an address with letters or numbers.',
                'slug.min' => 'The address must have at least 3 characters.',
                'slug.unique' => 'That address is already used. Please choose another.',
            ]
        );

        $website->update(['slug' => $validated['slug']]);

        return back()->with('status', 'The address was changed.');
    }

    // Finds the user's business and its generated website, or gives a 404.
    private function findWebsite(Request $request, $id): array
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $website = $business->website;

        abort_if($website === null || $website->content === null, 404);

        return [$business, $website];
    }
}