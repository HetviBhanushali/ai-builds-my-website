@extends('layouts.app')

@section('title', $business->name)

@section('content')
{{-- Header: name, city, edit and delete --}}
<div class="flex items-start justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold">{{ $business->name }}</h1>
        <p class="text-gray-500">{{ $business->city ?? 'City not provided' }}</p>
    </div>

    <div class="flex items-center gap-4">
        <a href="{{ route('businesses.edit', $business->id) }}" class="text-sm text-blue-600 hover:underline">Edit</a>

        <form method="POST" action="{{ route('businesses.destroy', $business->id) }}"
              onsubmit="return confirm('Delete this business and all its files? This cannot be undone.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm text-red-600 hover:underline">Delete</button>
        </form>
    </div>
</div>

<div class="grid gap-6 md:grid-cols-2 mb-8">

    {{-- Add a link --}}
    <div class="bg-white rounded shadow p-4">
        <h2 class="font-semibold mb-3">Add a link</h2>

        <form method="POST" action="{{ route('sources.links.store', $business->id) }}" class="space-y-3">
            @csrf

            <div>
                <label for="type" class="block text-sm font-medium">Type of link</label>
                <select id="type" name="type" class="mt-1 w-full border rounded px-3 py-2">
                    <option value="website" @selected(old('type') === 'website')>Business website</option>
                    <option value="social" @selected(old('type') === 'social')>Social media page</option>
                    <option value="google_business" @selected(old('type') === 'google_business')>Google Business listing</option>
                </select>
                @error('type')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="url" class="block text-sm font-medium">Link (https://...)</label>
                <input id="url" type="url" name="url" value="{{ old('url') }}" required
                       class="mt-1 w-full border rounded px-3 py-2">
                @error('url')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2 hover:bg-blue-700">
                Add link
            </button>
        </form>
    </div>

    {{-- Upload files. enctype="multipart/form-data" is REQUIRED for file uploads. --}}
    <div class="bg-white rounded shadow p-4">
        <h2 class="font-semibold mb-3">Upload files</h2>

        <form method="POST" action="{{ route('sources.files.store', $business->id) }}"
              enctype="multipart/form-data" class="space-y-3">
            @csrf

            <div>
                <label for="category" class="block text-sm font-medium">What are these files?</label>
                <select id="category" name="category" class="mt-1 w-full border rounded px-3 py-2">
                    <option value="document">Business documents (PDF, text)</option>
                    <option value="price_list">Price list (PDF, CSV, text)</option>
                </select>
                <p class="text-xs text-gray-500 mt-1">Photos (JPG, PNG, WEBP) are detected automatically.</p>
                @error('category')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="files" class="block text-sm font-medium">Files (up to 10, max 10 MB each)</label>
                <input id="files" type="file" name="files[]" multiple
                       accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.txt" class="mt-1 w-full text-sm">

                @error('files')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
                @foreach ($errors->get('files.*') as $messages)
                    @foreach ($messages as $message)
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @endforeach
                @endforeach
            </div>

            <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2 hover:bg-blue-700">
                Upload
            </button>
        </form>
    </div>
</div>

{{-- Everything added so far --}}
<h2 class="text-lg font-semibold mb-3">Links and files</h2>

@forelse ($business->sources as $source)
    <div class="bg-white rounded shadow p-4 mb-3">

        {{-- Top row: what it is, its status, and the buttons --}}
        <div class="flex items-center justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs uppercase tracking-wide text-gray-500">
                    {{ \Illuminate\Support\Str::headline($source->type) }} ·
                    {{-- @class adds a colour class only when its condition is true --}}
                    <span @class([
                        'text-green-700' => $source->status === 'done',
                        'text-red-700' => $source->status === 'failed',
                        'text-yellow-700' => $source->status === 'pending',
                    ])>{{ $source->status }}</span>
                </p>

                @if ($source->url)
                    {{-- The URL was validated as http/https, and {{ }} escapes it. --}}
                    <a href="{{ $source->url }}" target="_blank" rel="noopener noreferrer"
                       class="text-blue-600 hover:underline break-all">{{ $source->url }}</a>
                @else
                    <a href="{{ route('sources.file', ['id' => $business->id, 'sourceId' => $source->id]) }}"
                       class="text-blue-600 hover:underline break-all">{{ $source->original_name }}</a>
                @endif
            </div>

            <div class="flex items-center gap-4">
                @if ($source->type === 'image')
                    <img src="{{ route('sources.file', ['id' => $business->id, 'sourceId' => $source->id]) }}"
                         alt="Uploaded photo" class="h-16 w-16 object-cover rounded">
                @endif

                {{-- "Read again" only makes sense for uploaded documents, not photos or links --}}
                @if ($source->file_path && $source->type !== 'image')
                    <form method="POST" action="{{ route('sources.extract', ['id' => $business->id, 'sourceId' => $source->id]) }}">
                        @csrf
                        <button type="submit" class="text-sm text-blue-600 hover:underline">Read again</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('sources.destroy', ['id' => $business->id, 'sourceId' => $source->id]) }}"
                      onsubmit="return confirm('Remove this item?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-red-600 hover:underline">Remove</button>
                </form>
            </div>
        </div>

        {{-- A message: why reading failed, or a note such as "text was shortened" --}}
        @if ($source->error_message)
            <p class="mt-2 text-sm {{ $source->status === 'failed' ? 'text-red-700' : 'text-gray-600' }}">
                {{ $source->error_message }}
            </p>
        @endif

        {{-- The text we read. It is untrusted, so it is only displayed (escaped), never acted on. --}}
        @if ($source->extracted_text)
            <details class="mt-3">
                <summary class="cursor-pointer text-sm text-gray-700">
                    View extracted text ({{ number_format(mb_strlen($source->extracted_text)) }} characters)
                </summary>
                <pre class="mt-2 max-h-64 overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-3 text-xs">{{ \Illuminate\Support\Str::limit($source->extracted_text, 3000) }}</pre>
                <p class="mt-1 text-xs text-gray-500">
                    Showing up to the first 3,000 characters. This is raw text from the file. We have not checked it yet.
                </p>
            </details>
        @endif
    </div>
@empty
    <div class="bg-white rounded shadow p-8 text-center text-gray-500">
        Nothing added yet. Add a link or upload a file above.
    </div>
@endforelse
@endsection