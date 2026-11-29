<?php

namespace App\Http\Controllers;

use App\Services\WebsiteBuilderService;
use App\Services\WebsiteEditor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WebsiteEditController extends Controller
{
    // Save the text the user typed into one section.
    public function update(Request $request, $id, $section, WebsiteEditor $editor)
    {
        [$business, $website] = $this->findWebsite($request, $id);
        $this->checkSection($section);

        $request->validate($this->rulesFor($section));

        // Take only the fields we know. Anything extra in the form is ignored.
        $values = [];

        foreach ($this->fieldsOf($section) as $field) {
            $values[$field] = (string) $request->input($section . '.' . $field, '');
        }

        $warnings = $editor->saveEdit($business, $website, $section, $values, $request->user()->id);

        $redirect = back()->with('status', ucfirst($section) . ' saved. The other sections were not changed.');

        if ($warnings !== []) {
            $redirect->with('warning', 'Your text mentions details that are not in your confirmed facts: '
                . implode(', ', array_slice($warnings, 0, 5))
                . '. If they are correct, add and confirm them on the Review facts page.');
        }

        return $redirect;
    }

    // Rewrite one section with the AI.
    public function regenerate(Request $request, $id, $section, WebsiteEditor $editor)
    {
        [$business, $website] = $this->findWebsite($request, $id);
        $this->checkSection($section);

        $result = $editor->regenerateSection($business, $website, $section, $request->user()->id);

        if (! $result['ok']) {
            // The website stays exactly as it was.
            return back()->withErrors(['website' => $result['error']]);
        }

        return back()->with('status', ucfirst($section) . ' was rewritten. All other sections are unchanged.');
    }

    // Copy the current confirmed facts into the website (no AI, words unchanged).
    public function refreshFacts(Request $request, $id, WebsiteEditor $editor)
    {
        [$business, $website] = $this->findWebsite($request, $id);

        $changed = $editor->applyFactRefresh($business, $website, $request->user()->id);

        return back()->with('status', $changed
            ? 'The facts on your website now match your confirmed facts.'
            : 'The facts were already up to date.');
    }

    // Bring back an earlier version (with the current facts).
    public function restore(Request $request, $id, $revisionId, WebsiteEditor $editor)
    {
        [$business, $website] = $this->findWebsite($request, $id);

        // Only a revision of THIS website. Anyone else's revision gives a 404.
        $revision = $website->revisions()->findOrFail($revisionId);

        $editor->restore($business, $website, $revision, $request->user()->id);

        return back()->with('status', 'The earlier version was restored (with your current confirmed facts). Your history is kept.');
    }

    // Finds the user's business and its generated website, or gives a 404.
    private function findWebsite(Request $request, $id): array
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $website = $business->website;

        abort_if($website === null || $website->content === null, 404);

        return [$business, $website];
    }

    // The section name comes from the URL, so we only accept names from our fixed list.
    private function checkSection(string $section): void
    {
        abort_unless(in_array($section, WebsiteEditor::SECTIONS, true), 404);
    }

    // The input names of a section's form fields.
    private function fieldsOf(string $section): array
    {
        return $section === 'style' ? ['accent'] : array_keys(WebsiteEditor::FIELDS[$section]);
    }

    // Validation rules, such as "hero.headline" => max 120 characters.
    private function rulesFor(string $section): array
    {
        if ($section === 'style') {
            return ['style.accent' => ['required', Rule::in(WebsiteBuilderService::ACCENTS)]];
        }

        $rules = [];

        foreach (WebsiteEditor::FIELDS[$section] as $field => $maxLength) {
            $rules[$section . '.' . $field] = ['nullable', 'string', 'max:' . $maxLength];
        }

        return $rules;
    }
}