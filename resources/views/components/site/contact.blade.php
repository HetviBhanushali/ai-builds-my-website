@props(['content', 'theme'])

@php
    // Keep only digits and "+" for the tel: link, so no odd text can end up inside a link.
    $phoneDigits = preg_replace('/[^\d+]/', '', $content['phone']);

    // Only make a mailto: link for a real email address.
    $emailIsValid = filter_var($content['email'], FILTER_VALIDATE_EMAIL) !== false;
@endphp

<section id="contact" class="scroll-mt-16 {{ $theme['soft'] }}">
    <div class="mx-auto max-w-5xl px-4 py-16">
        <h2 class="text-3xl font-bold {{ $theme['accentText'] }}">
            {{ $content['title'] !== '' ? $content['title'] : 'Contact' }}
        </h2>

        @if ($content['intro'] !== '')
            <p class="mt-3 max-w-2xl text-gray-700">{{ $content['intro'] }}</p>
        @endif

        {{-- Each box only appears if that fact was confirmed --}}
        <dl class="mt-8 grid gap-4 sm:grid-cols-2">
            @if ($content['phone'] !== '')
                <div class="rounded border bg-white p-4 {{ $theme['border'] }}">
                    <dt class="text-sm font-semibold uppercase tracking-wide {{ $theme['accentText'] }}">Phone</dt>
                    <dd class="mt-1">
                        @if ($phoneDigits !== '')
                            <a href="tel:{{ $phoneDigits }}" class="hover:underline">{{ $content['phone'] }}</a>
                        @else
                            {{ $content['phone'] }}
                        @endif
                    </dd>
                </div>
            @endif

            @if ($content['email'] !== '')
                <div class="rounded border bg-white p-4 {{ $theme['border'] }}">
                    <dt class="text-sm font-semibold uppercase tracking-wide {{ $theme['accentText'] }}">Email</dt>
                    <dd class="mt-1 wrap-break-word">
                        @if ($emailIsValid)
                            <a href="mailto:{{ $content['email'] }}" class="hover:underline">{{ $content['email'] }}</a>
                        @else
                            {{ $content['email'] }}
                        @endif
                    </dd>
                </div>
            @endif

            @if ($content['address'] !== '')
                <div class="rounded border bg-white p-4 {{ $theme['border'] }}">
                    <dt class="text-sm font-semibold uppercase tracking-wide {{ $theme['accentText'] }}">Address</dt>
                    <dd class="mt-1 whitespace-pre-line">{{ $content['address'] }}</dd>
                    {{-- A plain link to a Google Maps search for this address. No API, no tracking. --}}
                    <a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($content['address']) }}"
                       target="_blank" rel="noopener noreferrer"
                       class="mt-2 inline-block text-sm hover:underline {{ $theme['accentText'] }}">
                        View on map
                    </a>
                </div>
            @endif

            @if ($content['opening_hours'] !== '')
                <div class="rounded border bg-white p-4 {{ $theme['border'] }}">
                    <dt class="text-sm font-semibold uppercase tracking-wide {{ $theme['accentText'] }}">Opening hours</dt>
                    <dd class="mt-1 whitespace-pre-line">{{ $content['opening_hours'] }}</dd>
                </div>
            @endif
        </dl>
    </div>
</section>