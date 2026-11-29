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
                        'text-red-700' => in_array($source->status, ['failed', 'blocked']),
                        'text-yellow-700' => $source->status === 'pending',
                        'text-purple-700' => $source->status === 'suggested',
                    ])>{{ $source->status }}</span>
                </p>

                {{-- A title, for search results and Google listings --}}
                @if ($source->original_name && $source->file_path === null)
                    <p class="font-medium wrap-break-word">{{ $source->original_name }}</p>
                @endif

                @if ($source->url)
                    {{-- The URL was checked to be http/https before saving, and {{ }} escapes it. --}}
                    <a href="{{ $source->url }}" target="_blank" rel="noopener noreferrer"
                       class="text-blue-600 hover:underline break-all">{{ $source->url }}</a>
                @elseif ($source->file_path)
                    <a href="{{ route('sources.file', ['id' => $business->id, 'sourceId' => $source->id]) }}"
                       class="text-blue-600 hover:underline break-all">{{ $source->original_name }}</a>
                @endif
            </div>

            <div class="flex items-center gap-4 shrink-0">
                @if ($source->type === 'image')
                    <img src="{{ route('sources.file', ['id' => $business->id, 'sourceId' => $source->id]) }}"
                         alt="Uploaded photo" class="h-16 w-16 object-cover rounded">
                @endif

                {{-- Read again: only for uploaded documents --}}
                @if ($source->file_path && $source->type !== 'image')
                    <form method="POST" action="{{ route('sources.extract', ['id' => $business->id, 'sourceId' => $source->id]) }}">
                        @csrf
                        <button type="submit" class="text-sm text-blue-600 hover:underline">Read again</button>
                    </form>
                @endif

                {{-- Read the page behind a link --}}
                @if ($source->url && in_array($source->type, ['website', 'social', 'google_business', 'web_search']))
                    <form method="POST" action="{{ route('sources.read', ['id' => $business->id, 'sourceId' => $source->id]) }}">
                        @csrf
                        <button type="submit" class="text-sm text-blue-600 hover:underline">
                            {{ $source->status === 'done' ? 'Read again' : 'Read page' }}
                        </button>
                    </form>
                @endif

                {{-- Confirm that a Google listing is the right one --}}
                @if ($source->type === 'google_places' && $source->status === 'suggested')
                    <form method="POST" action="{{ route('sources.confirm', ['id' => $business->id, 'sourceId' => $source->id]) }}">
                        @csrf
                        <button type="submit" class="text-sm text-green-700 hover:underline">This is my business</button>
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

        @if ($source->status === 'suggested')
            <p class="mt-2 text-sm text-purple-700">
                Suggested by a search. It has not been checked, so only use it if it really is your business.
            </p>
        @endif

        {{-- A message: why reading failed or was blocked, or a note such as "text was shortened" --}}
        @if ($source->error_message)
            <p class="mt-2 text-sm {{ in_array($source->status, ['failed', 'blocked']) ? 'text-red-700' : 'text-gray-600' }}">
                {{ $source->error_message }}
            </p>
        @endif

        {{-- The text we found. It is untrusted, so it is only displayed (escaped), never acted on. --}}
        @if ($source->extracted_text)
            <details class="mt-3">
                <summary class="cursor-pointer text-sm text-gray-700">
                    {{ $source->status === 'suggested' ? 'View search snippet' : 'View extracted text' }}
                    ({{ number_format(mb_strlen($source->extracted_text)) }} characters)
                </summary>
                <pre class="mt-2 max-h-64 overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-3 text-xs">{{ \Illuminate\Support\Str::limit($source->extracted_text, 3000) }}</pre>
                <p class="mt-1 text-xs text-gray-500">
                    Showing up to the first 3,000 characters. This is raw text from outside. We have not checked it yet.
                </p>
            </details>
        @endif
    </div>
@empty
    <div class="bg-white rounded shadow p-8 text-center text-gray-500">
        Nothing added yet. Add a link, upload a file, or research online above.
    </div>
@endforelse