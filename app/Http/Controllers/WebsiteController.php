<?php

namespace App\Http\Controllers;

use App\Models\AiGenerationLog;
use App\Models\Website;
use App\Services\FactService;
use App\Services\WebsiteBuilderService;
use Illuminate\Http\Request;

class WebsiteController extends Controller
{
    // The website page: readiness check, generate button and the generated content.
    public function show(Request $request, $id, FactService $facts, WebsiteBuilderService $builder)
    {
        // Only this user's businesses. Someone else's id gives a 404.
        $business = $request->user()->businesses()->findOrFail($id);

        // Which kinds of fact have nothing confirmed? These parts will be left out.
        $missing = [];

        foreach ($facts->review($business)['fields'] as $info) {
            if ($info['confirmed']->isEmpty()) {
                $missing[] = $info['label'];
            }
        }

        return view('websites.show', [
            'business' => $business,
            'website' => $business->website,
            'problem' => $builder->readinessProblem($business),
            'missing' => $missing,
            'logs' => AiGenerationLog::where('business_id', $business->id)->latest()->take(5)->get(),
        ]);
    }

    // The "Generate website" button.
    public function generate(Request $request, $id, WebsiteBuilderService $builder)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        // Check again on the server. A disabled button is not a security rule.
        $problem = $builder->readinessProblem($business);

        if ($problem !== null) {
            return back()->withErrors(['website' => $problem]);
        }

        // One website per business. Create the (empty) draft the first time.
        $website = $business->website ?? $business->website()->create([
            'slug' => Website::makeUniqueSlug($business->name),
            'template' => 'classic',
            'status' => 'draft',
        ]);

        $result = $builder->generate($business, $website, $request->user()->id);

        if (! $result['ok']) {
            // Any existing content stays exactly as it was.
            return back()->withErrors(['website' => $result['error']]);
        }

        return back()->with('status', 'Website content generated. Please read it carefully below.');
    }

    // The private preview of the draft. Only the owner can open it.
    public function preview(Request $request, $id)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $website = $business->website;

        if ($website === null || $website->content === null) {
            return redirect()
                ->route('websites.show', $business->id)
                ->withErrors(['website' => 'Generate the website first, then you can preview it.']);
        }

        // Only photos that still exist. In the preview they are served by the owner-only route.
        $images = [];

        foreach ($website->photoIds() as $number => $sourceId) {
            $images[] = [
                'url' => route('sources.file', ['id' => $business->id, 'sourceId' => $sourceId]),
                'alt' => 'Photo ' . ($number + 1) . ' of ' . $business->name,
            ];
        }

        return response()
            ->view('sites.classic', [
                'content' => $website->content,
                'images' => $images,
                'isPreview' => true,
                'backUrl' => route('websites.show', $business->id),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}