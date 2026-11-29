@extends('layouts.app')

@section('title', 'Review facts')

@section('content')
<div class="mb-6">
    <a href="{{ route('businesses.show', $business->id) }}" class="text-sm text-blue-600 hover:underline">
        ← Back to {{ $business->name }}
    </a>
    <h1 class="text-2xl font-bold mt-2">Review facts: {{ $business->name }}</h1>
    <p class="text-sm text-gray-600 mt-1">
        Only facts you confirm will be used to build the website. Facts found in your sources are
        <strong>suggestions</strong> until you confirm them. Anything missing stays missing.
    </p>
</div>

{{-- Summary --}}
<div class="bg-white rounded shadow p-4 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm space-y-1">
            <p>
                @if ($review['conflicts'] > 0)
                    <span class="font-medium text-red-700">{{ $review['conflicts'] }} conflict(s) to resolve</span>
                @else
                    <span class="text-green-700">No conflicts</span>
                @endif
            </p>
            <p>{{ $review['waiting'] }} suggested fact(s) waiting for your confirmation</p>
            <p>
                @if (count($review['missing']) > 0)
                    Nothing found yet for: {{ implode(', ', $review['missing']) }}
                @else
                    Every kind of fact has at least one entry
                @endif
            </p>
        </div>

        <form method="POST" action="{{ route('facts.extract', $business->id) }}">
            @csrf
            <button type="submit" class="bg-gray-800 text-white rounded px-4 py-2 hover:bg-gray-900">
                Find facts in my sources
            </button>
        </form>
    </div>

    <p class="text-xs text-gray-500 mt-3">
        We look for phone numbers and email addresses in the text of your files and pages, and for addresses
        in Google listings. Everything else you add yourself.
    </p>
</div>

@error('fact')
    <div class="mb-4 rounded bg-red-100 text-red-800 px-4 py-2 text-sm">{{ $message }}</div>
@enderror

{{-- One card per kind of fact --}}
@foreach ($review['fields'] as $field => $data)
    <div class="bg-white rounded shadow p-4 mb-4">

        <div class="flex items-center justify-between mb-2">
            <h2 class="font-semibold">{{ $data['label'] }}</h2>

            @if ($data['has_conflict'])
                <span class="text-xs rounded bg-red-100 text-red-800 px-2 py-1">Sources disagree</span>
            @elseif ($data['confirmed']->isNotEmpty())
                <span class="text-xs rounded bg-green-100 text-green-800 px-2 py-1">Confirmed</span>
            @elseif ($data['unverified']->isNotEmpty())
                <span class="text-xs rounded bg-purple-100 text-purple-800 px-2 py-1">Needs confirmation</span>
            @else
                <span class="text-xs rounded bg-gray-100 text-gray-700 px-2 py-1">Missing</span>
            @endif
        </div>

        @if ($data['has_conflict'])
            <p class="mb-2 text-sm text-red-700">
                Different values were found. Choose the correct one. The others will be dismissed.
            </p>
        @endif

        {{-- Confirmed facts --}}
        @foreach ($data['confirmed'] as $fact)
            <div class="flex items-start justify-between gap-4 rounded border border-green-200 bg-green-50 p-3 mb-2">
                <div class="min-w-0">
                    <p class="wrap-break-word whitespace-pre-line">{{ $fact->value }}</p>
                    <p class="text-xs text-gray-500 mt-1">
                        Confirmed by you
                        @if ($fact->source)
                            · found in {{ $fact->source->original_name ?? $fact->source->url }}
                        @endif
                    </p>
                </div>

                <form method="POST" action="{{ route('facts.destroy', ['id' => $business->id, 'factId' => $fact->id]) }}"
                      onsubmit="return confirm('Remove this confirmed fact?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-red-600 hover:underline">Remove</button>
                </form>
            </div>
        @endforeach

        {{-- Suggestions found in sources --}}
        @foreach ($data['unverified'] as $fact)
            <div class="rounded border border-purple-200 bg-purple-50 p-3 mb-2">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="wrap-break-word whitespace-pre-line">{{ $fact->value }}</p>
                        <p class="text-xs text-gray-600 mt-1">
                            Found in:
                            @if ($fact->source)
                                {{ $fact->source->original_name ?? $fact->source->url }}
                            @else
                                a source that was removed
                            @endif
                        </p>
                        @if ($fact->evidence)
                            {{-- This text came from outside, so it is only displayed (escaped). --}}
                            <p class="text-xs text-gray-500 mt-1 wrap-break-word">Text around it: "{{ $fact->evidence }}"</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        @if ($data['accepts_new'])
                            <form method="POST" action="{{ route('facts.confirm', ['id' => $business->id, 'factId' => $fact->id]) }}">
                                @csrf
                                <button type="submit" class="text-sm text-green-700 hover:underline">Confirm</button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('facts.reject', ['id' => $business->id, 'factId' => $fact->id]) }}">
                            @csrf
                            <button type="submit" class="text-sm text-red-600 hover:underline">Dismiss</button>
                        </form>
                    </div>
                </div>

                @unless ($data['accepts_new'])
                    <p class="text-xs text-yellow-700 mt-1">
                        This is different from the value you confirmed, so it will not be used.
                    </p>
                @endunless
            </div>
        @endforeach

        @if ($data['confirmed']->isEmpty() && $data['unverified']->isEmpty())
            <p class="text-sm text-gray-500 mb-2">
                Nothing yet. If you do not add it, the website will simply not show it.
            </p>
        @endif

        {{-- Add a fact by hand --}}
        @if ($data['accepts_new'])
            <form method="POST" action="{{ route('facts.store', $business->id) }}"
                  class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-start">
                @csrf
                <input type="hidden" name="field_name" value="{{ $field }}">

                @if (in_array($field, ['address', 'opening_hours', 'description']))
                    <textarea name="value" rows="2" required
                              class="flex-1 border rounded px-3 py-2 text-sm">{{ old('field_name') === $field ? old('value') : '' }}</textarea>
                @else
                    <input type="text" name="value" required value="{{ old('field_name') === $field ? old('value') : '' }}"
                           class="flex-1 border rounded px-3 py-2 text-sm">
                @endif

                <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2 text-sm hover:bg-blue-700">
                    Add
                </button>
            </form>

            {{-- Show the error only in the card that was submitted --}}
            @if (old('field_name') === $field)
                @error('value')
                    <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                @enderror
            @endif
        @else
            <p class="text-xs text-gray-500 mt-2">To change this, remove the confirmed value first.</p>
        @endif
    </div>
@endforeach
@endsection