@extends('layouts.app')

@section('title', 'Publish')

@section('content')
<div class="mb-6">
    <a href="{{ route('websites.show', $business->id) }}" class="text-sm text-blue-600 hover:underline">
        ← Back to the website editor
    </a>
    <h1 class="text-2xl font-bold mt-2">Publish: {{ $business->name }}</h1>
</div>

@error('publish')
    <div class="mb-4 rounded bg-red-100 text-red-800 px-4 py-3 text-sm">{{ $message }}</div>
@enderror

{{-- Status --}}
<div class="bg-white rounded shadow p-4 mb-6">
    @if ($isPublished)
        <p class="mb-2">
            <span class="rounded bg-green-100 text-green-800 px-2 py-1 text-sm font-medium">Published</span>
            <span class="text-sm text-gray-600 ml-2">last published {{ $website->published_at->format('d M Y, H:i') }}</span>
        </p>

        <p class="text-sm text-gray-600 mb-1">Public address (anyone can open it):</p>
        <p class="mb-2">
            <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="break-all text-blue-600 hover:underline">{{ $publicUrl }}</a>
        </p>
        <input type="text" readonly value="{{ $publicUrl }}" onclick="this.select()"
               class="w-full rounded border bg-gray-50 px-3 py-2 text-sm">

        @if ($hasChanges)
            <p class="mt-3 rounded bg-yellow-100 px-3 py-2 text-sm text-yellow-900">
                You have changes that are <strong>not live yet</strong>. Visitors still see the version you published last.
                Use "Publish changes" below when you are ready.
            </p>
        @else
            <p class="mt-3 text-sm text-gray-600">The live website matches your draft.</p>
        @endif
    @else
        <p>
            <span class="rounded bg-gray-100 text-gray-700 px-2 py-1 text-sm font-medium">Draft</span>
            <span class="text-sm text-gray-600 ml-2">Not public. Only you can see it, through "Preview".</span>
        </p>
    @endif

    <p class="mt-3">
        <a href="{{ route('websites.preview', $business->id) }}" target="_blank" rel="noopener"
           class="text-sm text-green-700 hover:underline">Preview the draft</a>
    </p>
</div>

{{-- Checklist --}}
<div class="bg-white rounded shadow p-4 mb-6">
    <h2 class="font-semibold mb-2">Before you publish</h2>

    <ul class="space-y-1 text-sm">
        <li class="text-green-700">✓ The website has been generated.</li>

        @if ($readinessProblem)
            <li class="text-red-700">
                ✗ {{ $readinessProblem }}
                <a href="{{ route('facts.index', $business->id) }}" class="underline">Review facts</a>
            </li>
        @else
            <li class="text-green-700">✓ No conflicting facts, and you have confirmed facts.</li>
        @endif

        @if ($stale)
            <li class="text-red-700">
                ✗ Your confirmed facts have changed since the website was made.
                <a href="{{ route('websites.show', $business->id) }}" class="underline">Open the editor and click "Update facts"</a>
            </li>
        @else
            <li class="text-green-700">✓ The facts on the website match your confirmed facts.</li>
        @endif
    </ul>

    <form method="POST" action="{{ route('websites.publish', $business->id) }}" class="mt-4 space-y-3">
        @csrf

        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="confirm_reviewed" value="1" class="mt-1">
            <span>I have read the whole website in the preview, and I confirm the information is correct.</span>
        </label>

        @error('confirm_reviewed')
            <p class="text-sm text-red-600">{{ $message }}</p>
        @enderror

        <button type="submit"
                class="rounded px-4 py-2 text-white {{ ($readinessProblem || $stale) ? 'bg-gray-400 cursor-not-allowed' : 'bg-blue-600 hover:bg-blue-700' }}"
                @disabled($readinessProblem || $stale)>
            {{ $isPublished ? 'Publish changes' : 'Publish website' }}
        </button>
    </form>
</div>

{{-- Address --}}
<div class="bg-white rounded shadow p-4 mb-6">
    <h2 class="font-semibold mb-2">Address</h2>

    <form method="POST" action="{{ route('websites.slug', $business->id) }}" class="space-y-2">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-gray-600 break-all">{{ url('/sites') }}/</span>
            <input type="text" name="slug" value="{{ old('slug', $website->slug) }}" required
                   class="rounded border px-3 py-2 text-sm">
            <button type="submit" class="rounded bg-gray-800 px-4 py-2 text-white hover:bg-gray-900">Save address</button>
        </div>

        @error('slug')
            <p class="text-sm text-red-600">{{ $message }}</p>
        @enderror

        @if ($isPublished)
            <p class="text-xs text-yellow-800">
                The website is live. If you change the address, the old link stops working.
            </p>
        @endif
    </form>
</div>

{{-- Unpublish --}}
@if ($isPublished)
    <div class="bg-white rounded shadow p-4">
        <h2 class="font-semibold mb-2">Take it offline</h2>
        <p class="text-sm text-gray-600 mb-3">The public address stops working. Your draft and its history stay.</p>

        <form method="POST" action="{{ route('websites.unpublish', $business->id) }}"
              onsubmit="return confirm('Take the website offline? Visitors will see a Not Found page.');">
            @csrf
            <button type="submit" class="rounded bg-red-600 px-4 py-2 text-white hover:bg-red-700">Unpublish</button>
        </form>
    </div>
@endif
@endsection