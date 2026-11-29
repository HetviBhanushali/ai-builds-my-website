@props(['content', 'name', 'theme', 'target' => null])

<section id="top" class="{{ $theme['hero'] }} text-white">
    <div class="mx-auto max-w-5xl px-4 py-20 text-center">
        {{-- If the headline is empty we show the business name, which is a confirmed fact --}}
        <h1 class="text-4xl font-bold sm:text-5xl">
            {{ $content['headline'] !== '' ? $content['headline'] : $name }}
        </h1>

        @if ($content['subheadline'] !== '')
            <p class="mx-auto mt-4 max-w-2xl text-lg opacity-90">{{ $content['subheadline'] }}</p>
        @endif

        {{-- The button points to the contact section, so it only exists if that section does --}}
        @if ($content['button_text'] !== '' && $target)
            <a href="#{{ $target }}"
               class="mt-8 inline-block rounded px-6 py-3 font-semibold {{ $theme['heroButton'] }}">
                {{ $content['button_text'] }}
            </a>
        @endif
    </div>
</section>