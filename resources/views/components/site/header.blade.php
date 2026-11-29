@props(['name', 'nav'])

<header class="sticky top-0 z-10 border-b bg-white/95 backdrop-blur">
    <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-3">
        <a href="#top" class="text-lg font-bold">{{ $name }}</a>

        {{-- Only links to sections that are really on the page --}}
        <nav class="flex flex-wrap gap-4 text-sm">
            @foreach ($nav as $link)
                <a href="#{{ $link['anchor'] }}" class="hover:underline">{{ $link['label'] }}</a>
            @endforeach
        </nav>
    </div>
</header>