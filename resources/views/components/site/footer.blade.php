@props(['content', 'theme'])

<footer class="{{ $theme['footer'] }}">
    <div class="mx-auto max-w-5xl px-4 py-8 text-center text-sm">
        @if ($content['tagline'] !== '')
            <p class="mb-2">{{ $content['tagline'] }}</p>
        @endif

        <p class="opacity-75">© {{ $content['year'] }} {{ $content['business_name'] }}</p>
    </div>
</footer>