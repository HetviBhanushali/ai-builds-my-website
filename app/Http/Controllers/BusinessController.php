<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    // Show the "add business" form.
    public function create()
    {
        return view('businesses.create');
    }

    // Save a new business.
    public function store(Request $request)
    {
        $data = $this->validatedInput($request);

        // Going through the user's relationship fills in user_id for us,
        // so the browser can never choose who owns the business.
        $business = $request->user()->businesses()->create($data);

        return redirect()
            ->route('businesses.show', $business->id)
            ->with('status', 'Business created. Now add links or upload files.');
    }

    // Show one business with its links and files.
    public function show(Request $request, $id)
    {
        // Only searches THIS user's businesses. Someone else's id gives a 404.
        $business = $request->user()->businesses()->with('sources')->findOrFail($id);

        return view('businesses.show', ['business' => $business]);
    }

    // Show the "edit business" form.
    public function edit(Request $request, $id)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        return view('businesses.edit', ['business' => $business]);
    }

    // Save the changes.
    public function update(Request $request, $id)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        // Pass this business's own id so it isn't flagged as a duplicate of itself.
        $business->update($this->validatedInput($request, $business->id));

        return redirect()
            ->route('businesses.show', $business->id)
            ->with('status', 'Business updated.');
    }

    // Delete a business and all its uploaded files.
    public function destroy(Request $request, $id)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        // Remove the folder holding this business's uploaded files.
        Storage::disk('local')->deleteDirectory("businesses/{$business->id}");

        // The database "cascade" rule also deletes its sources, facts and website rows.
        $business->delete();

        return redirect()->route('dashboard')->with('status', 'Business deleted.');
    }

    // Checks the form and returns clean data. Used by both store() and update(),
    // so we don't write the same rules twice.
    private function validatedInput(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
        ]);

        $normalized = Business::normalizeName($validated['name']);

        // A name like "!!!" has no letters or numbers, which would break duplicate checking.
        if ($normalized === '') {
            throw ValidationException::withMessages([
                'name' => 'Please enter a name that contains letters or numbers.',
            ]);
        }

        // An empty city arrives as null (Laravel converts empty form text to null).
        $city = $validated['city'] ?? null;

        // Look for another business of THIS user with the same name and the same city.
        $query = $request->user()->businesses()->where('name_normalized', $normalized);

        if ($city === null) {
            $query->whereNull('city');
        } else {
            $query->where('city', $city);
        }

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        $duplicate = $query->first();

        if ($duplicate) {
            // Remember the existing business so the form can link to it.
            session()->flash('duplicate_id', $duplicate->id);

            throw ValidationException::withMessages([
                'name' => 'You already have a business with this name and city.',
            ]);
        }

        return [
            'name' => $validated['name'],
            'name_normalized' => $normalized,
            'city' => $city,
        ];
    }
}