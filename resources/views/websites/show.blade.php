@extends('layouts.app')

@section('title', 'Website')

@section('content')
<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div>
        <a href="{{ route('businesses.show', $business->id) }}" class="text-sm text-blue-600 hover:underline">
            ← Back to {{ $business->name }}
        </a>
        <h1 class="text-2xl font-bold mt-2">Website for {{ $business->name }}</h1>
    </div>

    @if ($website && $website->content)
        <a href="{{ route('websites.preview', $business->id) }}" target="_blank" rel="noopener"
           class="rounded bg-green-700 px-4 py-2 text-sm text-white hover:bg-green-800">
            Preview website
        </a>
    @endif
</div>

@error('website')
    <div class="mb-4 rounded bg-red-100 text-red-800 px-4 py-3 text-sm">{{ $message }}</div>
@enderror

{{-- Before you generate --}}
<div class="bg-white rounded shadow p-4 mb-6">
    <h2 class="font-semibold mb-2">Before you generate</h2>

    @if ($problem)
        <p class="text-sm text-red-700 mb-2">{{ $problem }}</p>
        <a href="{{ route('facts.index', $business->id) }}" class="text-sm text-blue-600 hover:underline">
            Go to Review facts
        </a>
    @else
        <p class="text-sm text-green-700 mb-2">No conflicts, and you have confirmed facts. You can generate.</p>
    @endif

    @if (count($missing) > 0)
        <p class="text-sm text-gray-600 mt-2">
            Nothing is confirmed yet for: <strong>{{ implode(', ', $missing) }}</strong>.
            Those parts will be left out of the website. We never make them up.
        </p>
    @endif

    <form method="POST" action="{{ route('websites.generate', $business->id) }}" class="mt-4"
          @if ($website && $website->content)
              onsubmit="return confirm('This replaces ALL the current website text. The old version stays in the history. Continue?');"
          @endif>
        @csrf
        <button type="submit"
                class="rounded px-4 py-2 text-white {{ $problem ? 'bg-gray-400 cursor-not-allowed' : 'bg-blue-600 hover:bg-blue-700' }}"
                @disabled($problem)>
            {{ $website && $website->content ? 'Regenerate everything' : 'Generate website' }}
        </button>
        <span class="text-xs text-gray-500 ml-2">This can take a few seconds.</span>
    </form>
</div>

{{-- The generated content --}}
@if ($website && $website->content)
    @php($c = $website->content)

    <div class="mb-3 text-sm text-gray-600">
        Public address (later): <code class="bg-gray-100 rounded px-1">{{ $website->slug }}</code>
        · Status: {{ $website->status }}
        · Accent colour: {{ $c['style']['accent'] }}
    </div>

    <div class="mb-4 text-xs text-gray-500">
        <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5">AI-written</span> text was written by the AI.
        <span class="rounded bg-green-100 text-green-800 px-2 py-0.5 ml-2">Your facts</span> were copied from the facts you confirmed.
    </div>

    {{-- Header --}}
    <div class="bg-white rounded shadow p-4 mb-3">
        <h3 class="font-semibold mb-1">Header</h3>
        <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
            {{ $c['header']['business_name'] }}</p>
    </div>

    {{-- Hero --}}
    <div class="bg-white rounded shadow p-4 mb-3">
        <h3 class="font-semibold mb-1">Hero <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs">AI-written</span></h3>
        <p class="text-lg font-medium">{{ $c['hero']['headline'] }}</p>
        <p class="text-gray-700">{{ $c['hero']['subheadline'] }}</p>
        <p class="text-sm text-gray-500 mt-1">Button: {{ $c['hero']['button_text'] }}</p>
    </div>

    {{-- About --}}
    <div class="bg-white rounded shadow p-4 mb-3">
        <h3 class="font-semibold mb-1">About <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs">AI-written</span></h3>
        <p class="font-medium">{{ $c['about']['title'] }}</p>
        <p class="text-gray-700 whitespace-pre-line">{{ $c['about']['body'] !== '' ? $c['about']['body'] : 'No text (not enough confirmed facts).' }}</p>
    </div>

    {{-- Services --}}
    <div class="bg-white rounded shadow p-4 mb-3">
        <h3 class="font-semibold mb-1">Services or products</h3>
        <p class="font-medium">{{ $c['services']['title'] }}
            <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs">AI-written</span></p>
        <p class="text-gray-700 mb-2">{{ $c['services']['intro'] }}</p>

        @forelse ($c['services']['items'] as $item)
            <p class="text-sm"><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                {{ $item }}</p>
        @empty
            <p class="text-sm text-gray-500">No services confirmed. This section will be hidden.</p>
        @endforelse
    </div>

    {{-- Gallery --}}
    <div class="bg-white rounded shadow p-4 mb-3">
        <h3 class="font-semibold mb-1">Gallery <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs">AI-written</span></h3>
        <p class="font-medium">{{ $c['gallery']['title'] }}</p>
        <p class="text-sm text-gray-500">
            <span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
            {{ count($website->photoIds()) }} photo(s) you uploaded
        </p>
    </div>

    {{-- Contact --}}
    <div class="bg-white rounded shadow p-4 mb-3">
        <h3 class="font-semibold mb-1">Contact</h3>
        <p class="font-medium">{{ $c['contact']['title'] }}
            <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs">AI-written</span></p>
        <p class="text-gray-700 mb-2">{{ $c['contact']['intro'] }}</p>

        <div class="text-sm space-y-1">
            <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                Phone: {{ $c['contact']['phone'] ?: 'Not provided' }}</p>
            <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                Email: {{ $c['contact']['email'] ?: 'Not provided' }}</p>
            <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                Address: {{ $c['contact']['address'] ?: 'Not provided' }}</p>
            <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                Opening hours: {{ $c['contact']['opening_hours'] ?: 'Not provided' }}</p>
        </div>
    </div>

    {{-- Footer --}}
    <div class="bg-white rounded shadow p-4 mb-6">
        <h3 class="font-semibold mb-1">Footer <span class="rounded bg-purple-100 text-purple-800 px-2 py-0.5 text-xs">AI-written</span></h3>
        <p class="text-gray-700">{{ $c['footer']['tagline'] }}</p>
        <p class="text-xs text-gray-500">© {{ $c['footer']['year'] }} {{ $c['footer']['business_name'] }}</p>
    </div>
@endif

{{-- The latest AI calls, so failures are visible --}}
<h2 class="text-lg font-semibold mb-2">Latest AI calls</h2>

<div class="bg-white rounded shadow overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-gray-500 border-b">
                <th class="p-2">When</th>
                <th class="p-2">Purpose</th>
                <th class="p-2">Result</th>
                <th class="p-2">Message</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($logs as $log)
                <tr class="border-b last:border-0">
                    <td class="p-2 whitespace-nowrap">{{ $log->created_at->diffForHumans() }}</td>
                    <td class="p-2">{{ $log->section }}</td>
                    <td class="p-2">
                        <span @class([
                            'text-green-700' => $log->status === 'success',
                            'text-red-700' => $log->status !== 'success',
                        ])>{{ $log->status }}</span>
                    </td>
                    <td class="p-2 text-gray-600 wrap-break-word">{{ $log->error_message }}</td>
                </tr>
            @empty
                <tr><td class="p-2 text-gray-500" colspan="4">No AI calls yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection