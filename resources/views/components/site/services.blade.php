@props(['content', 'theme'])

<section id="services" class="scroll-mt-16 {{ $theme['soft'] }}">
    <div class="mx-auto max-w-5xl px-4 py-16">
        <h2 class="text-3xl font-bold {{ $theme['accentText'] }}">
            {{ $content['title'] !== '' ? $content['title'] : 'Services' }}
        </h2>

        @if ($content['intro'] !== '')
            <p class="mt-3 max-w-2xl text-gray-700">{{ $content['intro'] }}</p>
        @endif

        {{-- Each item is a confirmed service fact, shown exactly as you wrote it --}}
        <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($content['items'] as $item)
                <li class="rounded border bg-white p-4 shadow-sm {{ $theme['border'] }}">{{ $item }}</li>
            @endforeach
        </ul>
    </div>
</section>