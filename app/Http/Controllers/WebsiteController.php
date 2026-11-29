<?php

namespace App\Http\Controllers;

use App\Models\AiGenerationLog;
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
            'slug' => \App\Models\Website::makeUniqueSlug($business->name),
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
}