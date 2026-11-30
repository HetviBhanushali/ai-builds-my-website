@extends('layouts.app')

@section('title', 'Website')

@section('content')
@php
    // The sections with editable text. For each field: [label, input type].
    $sections = [
        'hero' => ['title' => 'Hero', 'fields' => [
            'headline' => ['Headline', 'input'],
            'subheadline' => ['Subheadline', 'textarea'],
            'button_text' => ['Button text', 'input'],
        ]],
        'about' => ['title' => 'About', 'fields' => [
            'title' => ['Title', 'input'],
            'body' => ['Text', 'textarea'],
        ]],
        'services' => ['title' => 'Services or products', 'fields' => [
            'title' => ['Title', 'input'],
            'intro' => ['Introduction', 'textarea'],
        ]],
        'gallery' => ['title' => 'Gallery', 'fields' => [
            'title' => ['Title', 'input'],
        ]],
        'contact' => ['title' => 'Contact', 'fields' => [
            'title' => ['Title', 'input'],
            'intro' => ['Introduction', 'textarea'],
        ]],
        'footer' => ['title' => 'Footer', 'fields' => [
            'tagline' => ['Closing line', 'input'],
        ]],
    ];
@endphp

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div>
        <a href="{{ route('businesses.show', $business->id) }}" class="text-sm text-blue-600 hover:underline">
            ← Back to {{ $business->name }}
        </a>
        <h1 class="text-2xl font-bold mt-2">Website for {{ $business->name }}</h1>
    </div>

    @if ($website && $website->content)
        <div class="flex items-center gap-3">
            <a href="{{ route('websites.preview', $business->id) }}" target="_blank" rel="noopener"
               class="rounded bg-green-700 px-4 py-2 text-sm text-white hover:bg-green-800">
                Preview website
            </a>

            <a href="{{ route('websites.publish.show', $business->id) }}"
               class="rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700">
                Publish
                @if ($website->status === 'published')
                    <span class="ml-1 rounded bg-white px-2 py-0.5 text-xs text-blue-700">Live</span>
                @endif
            </a>
        </div>
    @endif
</div>

@error('website')
    <div class="mb-4 rounded bg-red-100 text-red-800 px-4 py-3 text-sm">{{ $message }}</div>
@enderror

@if (session('warning'))
    <div class="mb-4 rounded bg-yellow-100 text-yellow-900 px-4 py-3 text-sm">{{ session('warning') }}</div>
@endif

{{-- The facts on the website no longer match the confirmed facts --}}
@if ($stale)
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-yellow-900">
        <span>Your confirmed facts have changed since this website was made. The website still shows the old facts.</span>

        <form method="POST" action="{{ route('websites.facts.refresh', $business->id) }}">
            @csrf
            <button type="submit" class="rounded bg-yellow-600 px-3 py-1 text-white hover:bg-yellow-700">
                Update facts (your text stays the same)
            </button>
        </form>
    </div>
@endif

{{-- Generate --}}
<div class="bg-white rounded shadow p-4 mb-6">
    <h2 class="font-semibold mb-2">Generate</h2>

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
              onsubmit="return confirm('This replaces ALL the current website text, including your edits. The old version stays in the history. Continue?');"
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

{{-- The editor --}}
@if ($website && $website->content)
    @php($c = $website->content)

    <div class="mb-3 text-sm text-gray-600">
        Public address: <code class="bg-gray-100 rounded px-1">{{ $website->slug }}</code>
        · Status: {{ $website->status }}
    </div>

    <p class="mb-4 text-sm text-gray-600">
        Edit the text of any section and save it, or ask the AI to rewrite just that one section.
        The other sections are never changed. Facts (phone, email, address, hours, services and photos)
        come from the <a href="{{ route('facts.index', $business->id) }}" class="text-blue-600 hover:underline">Review facts</a> page.
        Changes stay in your draft until you publish them.
    </p>

    {{-- Header: only the business name --}}
    <div class="bg-white rounded shadow p-4 mb-4">
        <h3 class="font-semibold mb-1">Header</h3>
        <p class="text-sm">
            <span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
            {{ $c['header']['business_name'] }}
            <span class="text-gray-500">(change it with "Edit" on the business page)</span>
        </p>
    </div>

    @foreach ($sections as $key => $section)
        <div class="bg-white rounded shadow p-4 mb-4">
            <h3 class="font-semibold mb-3">{{ $section['title'] }}</h3>

            <form method="POST" action="{{ route('websites.sections.update', ['id' => $business->id, 'section' => $key]) }}"
                  class="space-y-3">
                @csrf
                @method('PUT')

                @foreach ($section['fields'] as $field => [$label, $type])
                    <div>
                        <label for="{{ $key }}-{{ $field }}" class="block text-sm font-medium">{{ $label }}</label>

                        @if ($type === 'textarea')
                            <textarea id="{{ $key }}-{{ $field }}" name="{{ $key }}[{{ $field }}]"
                                      rows="{{ $field === 'body' ? 6 : 3 }}"
                                      maxlength="{{ \App\Services\WebsiteEditor::FIELDS[$key][$field] }}"
                                      class="mt-1 w-full border rounded px-3 py-2 text-sm">{{ old($key . '.' . $field, $c[$key][$field]) }}</textarea>
                        @else
                            <input id="{{ $key }}-{{ $field }}" type="text" name="{{ $key }}[{{ $field }}]"
                                   value="{{ old($key . '.' . $field, $c[$key][$field]) }}"
                                   maxlength="{{ \App\Services\WebsiteEditor::FIELDS[$key][$field] }}"
                                   class="mt-1 w-full border rounded px-3 py-2 text-sm">
                        @endif

                        @error($key . '.' . $field)
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700">
                    Save {{ strtolower($section['title']) }}
                </button>
            </form>

            {{-- Facts inside this section: shown, but changed on the Review facts page --}}
            @if ($key === 'services')
                <div class="mt-4 border-t pt-3 text-sm">
                    <span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                    @forelse ($c['services']['items'] as $item)
                        <p class="mt-1">{{ $item }}</p>
                    @empty
                        <span class="text-gray-500">No services confirmed. This section is hidden on the website.</span>
                    @endforelse
                </div>
            @endif

            @if ($key === 'gallery')
                <div class="mt-4 border-t pt-3 text-sm">
                    <span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                    {{ count($website->photoIds()) }} photo(s) you uploaded
                </div>
            @endif

            @if ($key === 'contact')
                <div class="mt-4 border-t pt-3 text-sm space-y-1">
                    <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                        Phone: {{ $c['contact']['phone'] ?: 'Not provided' }}</p>
                    <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                        Email: {{ $c['contact']['email'] ?: 'Not provided' }}</p>
                    <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                        Address: {{ $c['contact']['address'] ?: 'Not provided' }}</p>
                    <p><span class="rounded bg-green-100 text-green-800 px-2 py-0.5 text-xs">Your facts</span>
                        Opening hours: {{ $c['contact']['opening_hours'] ?: 'Not provided' }}</p>
                </div>
            @endif

            {{-- Rewrite only this section with the AI --}}
            <form method="POST" class="mt-3"
                  action="{{ route('websites.sections.regenerate', ['id' => $business->id, 'section' => $key]) }}"
                  onsubmit="return confirm('Replace the text of this section with a new AI version? Other sections will not change, and you can restore the old version from the history.');">
                @csrf
                <button type="submit" @disabled($problem)
                        class="rounded px-3 py-1 text-sm text-white {{ $problem ? 'bg-gray-400 cursor-not-allowed' : 'bg-purple-600 hover:bg-purple-700' }}">
                    Regenerate this section with AI
                </button>
            </form>
        </div>
    @endforeach

    {{-- Accent colour --}}
    <div class="bg-white rounded shadow p-4 mb-4">
        <h3 class="font-semibold mb-3">Colour</h3>

        <form method="POST" action="{{ route('websites.sections.update', ['id' => $business->id, 'section' => 'style']) }}"
              class="flex flex-wrap items-center gap-3">
            @csrf
            @method('PUT')

            <select name="style[accent]" class="border rounded px-3 py-2 text-sm">
                @foreach (\App\Services\WebsiteBuilderService::ACCENTS as $accent)
                    <option value="{{ $accent }}" @selected(old('style.accent', $c['style']['accent']) === $accent)>
                        {{ ucfirst($accent) }}
                    </option>
                @endforeach
            </select>

            <button type="submit" class="rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700">Save colour</button>
        </form>

        @error('style.accent')
            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
        @enderror

        <form method="POST" class="mt-3"
              action="{{ route('websites.sections.regenerate', ['id' => $business->id, 'section' => 'style']) }}">
            @csrf
            <button type="submit" @disabled($problem)
                    class="rounded px-3 py-1 text-sm text-white {{ $problem ? 'bg-gray-400 cursor-not-allowed' : 'bg-purple-600 hover:bg-purple-700' }}">
                Let the AI suggest a colour
            </button>
        </form>
    </div>

    {{-- History --}}
    <h2 class="text-lg font-semibold mb-2 mt-8">History</h2>

    <div class="bg-white rounded shadow mb-8">
        @foreach ($revisions as $revision)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b p-3 text-sm last:border-0">
                <div>
                    <span class="font-medium">{{ \Illuminate\Support\Str::headline($revision->change_type) }}</span>
                    @if ($revision->section)
                        <span class="text-gray-500">({{ $revision->section }})</span>
                    @endif
                    <span class="text-gray-500">
                        · {{ $revision->created_at->format('d M Y, H:i') }}
                        · by {{ $revision->user->name ?? 'the system' }}
                    </span>
                </div>

                <form method="POST"
                      action="{{ route('websites.revisions.restore', ['id' => $business->id, 'revisionId' => $revision->id]) }}"
                      onsubmit="return confirm('Restore this version? Your current version stays in the history.');">
                    @csrf
                    <button type="submit" class="text-blue-600 hover:underline">Restore</button>
                </form>
            </div>
        @endforeach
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
                    <td class="p-2 text-gray-600 break-words">{{ $log->error_message }}</td>
                </tr>
            @empty
                <tr><td class="p-2 text-gray-500" colspan="4">No AI calls yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection