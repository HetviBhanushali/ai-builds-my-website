@extends('layouts.app')

@section('title', $business->name)

@section('content')
{{-- Header: name, city, review facts, website, edit and delete --}}
<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold">{{ $business->name }}</h1>
        <p class="text-gray-500">{{ $business->city ?? 'City not provided' }}</p>
    </div>

    <div class="flex items-center gap-4">
        <a href="{{ route('facts.index', $business->id) }}"
           class="bg-green-700 text-white rounded px-4 py-2 text-sm hover:bg-green-800">
            Review facts
        </a>

        <a href="{{ route('websites.show', $business->id) }}"
           class="bg-blue-600 text-white rounded px-4 py-2 text-sm hover:bg-blue-700">
            Website
        </a>

        <a href="{{ route('businesses.edit', $business->id) }}" class="text-sm text-blue-600 hover:underline">Edit</a>

        <form method="POST" action="{{ route('businesses.destroy', $business->id) }}"
              onsubmit="return confirm('Delete this business and all its files? This cannot be undone.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm text-red-600 hover:underline">Delete</button>
        </form>
    </div>
</div>

<div class="grid gap-6 md:grid-cols-2 mb-6">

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

{{-- Research online (Phase 6) --}}
<div class="bg-white rounded shadow p-4 mb-8">
    <h2 class="font-semibold mb-1">Research online</h2>
    <p class="text-sm text-gray-600 mb-3">
        We search using the business name and city. Results are only <strong>suggestions</strong>:
        they could be a different business with a similar name. Nothing is used until you read or confirm it.
    </p>

    @error('research')
        <p class="text-sm text-red-600 mb-3">{{ $message }}</p>
    @enderror

    <div class="flex flex-wrap gap-3">
        <form method="POST" action="{{ route('research.web', $business->id) }}">
            @csrf
            <button type="submit" class="bg-gray-800 text-white rounded px-4 py-2 hover:bg-gray-900">
                Search the web
            </button>
        </form>

        <form method="POST" action="{{ route('research.places', $business->id) }}">
            @csrf
            <button type="submit" class="bg-gray-800 text-white rounded px-4 py-2 hover:bg-gray-900">
                Search Google Places
            </button>
        </form>
    </div>
</div>

{{-- Everything added so far (in its own file) --}}
@include('businesses._sources')
@endsection