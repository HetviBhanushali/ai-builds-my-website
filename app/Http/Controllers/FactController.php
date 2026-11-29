<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Services\FactService;
use App\Services\TextExtractionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FactController extends Controller
{
    // The review page.
    public function index(Request $request, $id, FactService $facts)
    {
        // Only this user's businesses. Someone else's id gives a 404.
        $business = $request->user()->businesses()->findOrFail($id);

        return view('facts.index', [
            'business' => $business,
            'review' => $facts->review($business),
        ]);
    }

    // "Find facts in my sources" button.
    public function extract(Request $request, $id, FactService $facts)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        $added = $facts->extractAll($business);

        $message = $added > 0
            ? "Found {$added} possible fact(s). They are NOT confirmed yet, so please check each one."
            : 'No new facts were found in your sources.';

        return back()->with('status', $message);
    }

    // The user types a fact themselves. It counts as confirmed straight away.
    public function store(Request $request, $id, FactService $facts)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        $validated = $request->validate([
            // Rule::in(...) only allows the field names we know.
            'field_name' => ['required', Rule::in(array_keys(FactService::FIELDS))],
            'value' => ['required', 'string', 'max:1000'],
        ]);

        $field = $validated['field_name'];
        $value = TextExtractionService::cleanText($validated['value']);

        $key = $facts->makeKey($field, $value);

        if ($key === null) {
            return back()->withErrors(['value' => 'Please enter a value.'])->withInput();
        }

        $problem = $facts->validationError($field, $value);

        if ($problem !== null) {
            return back()->withErrors(['value' => $problem])->withInput();
        }

        // Do we already have this exact value (found in a source, or dismissed earlier)?
        $fact = $business->facts()->where('field_name', $field)->where('value_key', $key)->first();

        if ($fact !== null && $fact->status === 'user_confirmed') {
            return back()->withErrors(['value' => 'You have already confirmed this.'])->withInput();
        }

        $isNew = ($fact === null);

        if ($isNew) {
            // source_id stays empty because the user typed it. They are the source.
            $fact = $business->facts()->create([
                'field_name' => $field,
                'value' => $value,
                'value_key' => $key,
                'status' => 'unverified',
            ]);
        } else {
            $fact->update(['value' => $value]);
        }

        $error = $this->tryConfirm($business, $fact);

        if ($error !== null) {
            // Do not leave a half-added fact behind.
            if ($isNew) {
                $fact->delete();
            }

            return back()->withErrors(['value' => $error])->withInput();
        }

        return back()->with('status', 'Added and confirmed.');
    }

    // The user confirms a suggestion.
    public function confirm(Request $request, $id, $factId)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $fact = $business->facts()->findOrFail($factId);

        if ($fact->status !== 'unverified') {
            abort(404);
        }

        $error = $this->tryConfirm($business, $fact);

        if ($error !== null) {
            return back()->withErrors(['fact' => $error]);
        }

        return back()->with('status', 'Confirmed.');
    }

    // The user says "this is wrong" about a suggestion.
    public function reject(Request $request, $id, $factId)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $fact = $business->facts()->findOrFail($factId);

        if ($fact->status !== 'unverified') {
            abort(404);
        }

        $fact->update(['status' => 'rejected']);

        return back()->with('status', 'Dismissed. It will not come back when you search your sources again.');
    }

    // The user removes a fact completely (for example to change a confirmed value).
    public function destroy(Request $request, $id, $factId)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $fact = $business->facts()->findOrFail($factId);

        $fact->delete();

        return back()->with('status', 'Removed.');
    }

    // Confirms a fact, unless that would give a single-value field two confirmed values.
    // Returns an error message, or null when it worked.
    // This is the ONLY place where a fact becomes "user_confirmed", and it only runs
    // because of a click or a form the user submitted.
    private function tryConfirm(Business $business, BusinessFact $fact): ?string
    {
        $info = FactService::FIELDS[$fact->field_name];

        if ($info['single']) {
            $otherConfirmed = $business->facts()
                ->where('field_name', $fact->field_name)
                ->where('status', 'user_confirmed')
                ->where('id', '!=', $fact->id)
                ->exists();

            if ($otherConfirmed) {
                return "You already confirmed a different {$info['label']}. Remove it first if you want to change it.";
            }

            // Only one value can be right, so dismiss the other suggestions for this field.
            $business->facts()
                ->where('field_name', $fact->field_name)
                ->where('status', 'unverified')
                ->where('id', '!=', $fact->id)
                ->update(['status' => 'rejected']);
        }

        $fact->update(['status' => 'user_confirmed']);

        return null;
    }
}