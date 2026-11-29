@props(['content', 'images', 'theme'])

<section id="gallery" class="scroll-mt-16">
    <div class="mx-auto max-w-5xl px-4 py-16">
        <h2 class="text-3xl font-bold {{ $theme['accentText'] }}">
            {{ $content['title'] !== '' ? $content['title'] : 'Gallery' }}
        </h2>

        <div class="mt-8 grid grid-cols-2 gap-4 sm:grid-cols-3">
            @foreach ($images as $image)
                <img src="{{ $image['url'] }}" alt="{{ $image['alt'] }}" loading="lazy"
                     class="h-48 w-full rounded object-cover">
            @endforeach
        </div>
    </div>
</section>