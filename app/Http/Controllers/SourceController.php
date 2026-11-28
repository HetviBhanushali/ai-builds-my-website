<?php

namespace App\Http\Controllers;

use App\Services\TextExtractionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SourceController extends Controller
{
    // Save a link (website, social media page or Google Business listing).
    // We only SAVE the URL here. We do not open it. That comes in Phase 6.
    public function storeLink(Request $request, $id)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        $validated = $request->validate([
            'type' => ['required', 'in:website,social,google_business'],
            // "url:http,https" only allows web addresses, not javascript:, file:, ftp: and so on.
            'url' => ['required', 'url:http,https', 'max:2048'],
        ]);

        $alreadyAdded = $business->sources()->where('url', $validated['url'])->exists();

        if ($alreadyAdded) {
            return back()->withErrors(['url' => 'This link has already been added.'])->withInput();
        }

        $business->sources()->create([
            'type' => $validated['type'],
            'url' => $validated['url'],
            'status' => 'pending',   // "pending" = not read yet
        ]);

        return back()->with('status', 'Link added.');
    }

    // Save one or more uploaded files, then read the text inside the documents.
    // Laravel sees "TextExtractionService $textService" and creates that object for us.
    public function storeFiles(Request $request, $id, TextExtractionService $textService)
    {
        $business = $request->user()->businesses()->findOrFail($id);

        $validated = $request->validate([
            'category' => ['required', 'in:document,price_list'],
            'files' => ['required', 'array', 'max:10'],   // at most 10 files at once
            'files.*' => [
                'bail',   // stop at the first problem for each file
                'file',   // must be a successfully uploaded file
                function ($attribute, $value, $fail) {
                    // Handle empty (0 byte) files.
                    if ($value->getSize() === 0) {
                        $fail('The file "' . $value->getClientOriginalName() . '" is empty.');
                    }
                },
                'max:10240',   // 10 MB (the number is in kilobytes)
                'mimes:pdf,jpg,jpeg,png,webp,csv,txt',
            ],
        ], [
            'files.*.max' => 'Each file must be 10 MB or smaller.',
            'files.*.mimes' => 'Each file must be a PDF, JPG, PNG, WEBP, CSV or TXT file.',
            'files.*.file' => 'One of the files failed to upload. It may be too large for the server.',
        ]);

        foreach ($validated['files'] as $file) {
            // The real type, detected from the file's CONTENT, not its name.
            $mimeType = $file->getMimeType();
            $isImage = str_starts_with($mimeType, 'image/');

            // store() saves the file under a random name inside storage/app/private/.
            // It is NOT in public/, so visitors can't open it or run it.
            $path = $file->store("businesses/{$business->id}", 'local');

            $source = $business->sources()->create([
                'type' => $isImage ? 'image' : $validated['category'],
                'file_path' => $path,
                // The user's file name is only for display. We never use it as a path.
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime_type' => $mimeType,
                // Images have no text to extract. Documents start as "pending" and are read below.
                'status' => $isImage ? 'done' : 'pending',
            ]);

            if (! $isImage) {
                $textService->extractFromSource($source);
            }
        }

        return back()->with('status', count($validated['files']) . ' file(s) uploaded. Check the results below.');
    }

    // Try to read a document again (for example after a failure).
    public function extract(Request $request, $id, $sourceId, TextExtractionService $textService)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $source = $business->sources()->findOrFail($sourceId);

        // Only uploaded documents can be read. Photos have no text, and links come in Phase 6.
        if ($source->file_path === null || $source->type === 'image') {
            abort(404);
        }

        $textService->extractFromSource($source);

        return back()->with('status', 'We tried to read the file again. Check the result below.');
    }

    // Send a stored file back to its owner (images are shown, other files are downloaded).
    public function showFile(Request $request, $id, $sourceId)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $source = $business->sources()->findOrFail($sourceId);

        // Links have no file, and a file may have been removed from disk.
        if ($source->file_path === null || ! Storage::disk('local')->exists($source->file_path)) {
            abort(404);
        }

        if ($source->type === 'image') {
            // "nosniff" stops the browser from guessing a different file type.
            return Storage::disk('local')->response($source->file_path, null, [
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // Anything that isn't an image is always downloaded, never displayed in the page.
        return Storage::disk('local')->download($source->file_path, $source->original_name);
    }

    // Remove one link or file.
    public function destroy(Request $request, $id, $sourceId)
    {
        $business = $request->user()->businesses()->findOrFail($id);
        $source = $business->sources()->findOrFail($sourceId);

        if ($source->file_path !== null) {
            Storage::disk('local')->delete($source->file_path);
        }

        // Facts that came from this source stay, but their source_id becomes NULL (Phase 2's nullOnDelete).
        $source->delete();

        return back()->with('status', 'Removed.');
    }
}