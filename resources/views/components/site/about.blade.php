@props(['content', 'theme'])

<section id="about" class="scroll-mt-16">
    <div class="mx-auto max-w-3xl px-4 py-16">
        <h2 class="text-3xl font-bold {{ $theme['accentText'] }}">
            {{ $content['title'] !== '' ? $content['title'] : 'About us' }}
        </h2>

        <p class="mt-4 whitespace-pre-line text-lg leading-relaxed text-gray-700">{{ $content['body'] }}</p>
    </div>
</section>