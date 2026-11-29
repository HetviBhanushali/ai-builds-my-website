{{--
    The "classic" template. It receives:
      $content   the website content (the JSON from Phase 9)
      $images    a list of ['url' => ..., 'alt' => ...] for the gallery
      $isPreview true when this is the owner's private preview
      $backUrl   where the "Back to editor" link goes (preview only)
--}}
@php
    // Every colour class is written out IN FULL, because Tailwind can only
    // create the CSS for class names that it can find written in our files.
    $themes = [
        'blue' => [
            'hero' => 'bg-blue-600',
            'heroButton' => 'bg-white text-blue-700 hover:bg-blue-50',
            'accentText' => 'text-blue-700',
            'soft' => 'bg-blue-50',
            'border' => 'border-blue-200',
            'footer' => 'bg-blue-900 text-blue-100',
        ],
        'green' => [
            'hero' => 'bg-green-600',
            'heroButton' => 'bg-white text-green-700 hover:bg-green-50',
            'accentText' => 'text-green-700',
            'soft' => 'bg-green-50',
            'border' => 'border-green-200',
            'footer' => 'bg-green-900 text-green-100',
        ],
        'orange' => [
            'hero' => 'bg-orange-600',
            'heroButton' => 'bg-white text-orange-700 hover:bg-orange-50',
            'accentText' => 'text-orange-700',
            'soft' => 'bg-orange-50',
            'border' => 'border-orange-200',
            'footer' => 'bg-orange-900 text-orange-100',
        ],
        'rose' => [
            'hero' => 'bg-rose-600',
            'heroButton' => 'bg-white text-rose-700 hover:bg-rose-50',
            'accentText' => 'text-rose-700',
            'soft' => 'bg-rose-50',
            'border' => 'border-rose-200',
            'footer' => 'bg-rose-900 text-rose-100',
        ],
        'purple' => [
            'hero' => 'bg-purple-600',
            'heroButton' => 'bg-white text-purple-700 hover:bg-purple-50',
            'accentText' => 'text-purple-700',
            'soft' => 'bg-purple-50',
            'border' => 'border-purple-200',
            'footer' => 'bg-purple-900 text-purple-100',
        ],
        'slate' => [
            'hero' => 'bg-slate-700',
            'heroButton' => 'bg-white text-slate-700 hover:bg-slate-50',
            'accentText' => 'text-slate-700',
            'soft' => 'bg-slate-50',
            'border' => 'border-slate-200',
            'footer' => 'bg-slate-900 text-slate-100',
        ],
    ];

    // An unknown accent falls back to blue, so the AI can never introduce a style we did not define.
    $theme = $themes[$content['style']['accent'] ?? ''] ?? $themes['blue'];

    $contact = $content['contact'];

    // Which sections have something to show? Empty sections are hidden completely.
    $show = [
        'about' => $content['about']['body'] !== '',
        'services' => count($content['services']['items']) > 0,
        'gallery' => count($images) > 0,
        'contact' => $contact['phone'] !== '' || $contact['email'] !== ''
            || $contact['address'] !== '' || $contact['opening_hours'] !== '',
    ];

    // The menu only links to sections that are really on the page.
    $nav = [];

    foreach ($content['header']['nav'] as $link) {
        if ($show[$link['anchor']] ?? false) {
            $nav[] = $link;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $content['header']['business_name'] }}</title>

    @if ($content['hero']['subheadline'] !== '')
        <meta name="description" content="{{ $content['hero']['subheadline'] }}">
    @endif

    {{-- A draft preview must never be listed by search engines --}}
    @if ($isPreview)
        <meta name="robots" content="noindex, nofollow">
    @endif

    @vite(['resources/css/app.css'])
</head>
<body class="bg-white text-gray-800 antialiased">

    @if ($isPreview)
        <div class="bg-yellow-100 px-4 py-2 text-center text-sm text-yellow-900">
            Preview: only you can see this draft.
            <a href="{{ $backUrl }}" class="underline">Back to editor</a>
        </div>
    @endif

    <x-site.header :name="$content['header']['business_name']" :nav="$nav" />

    <x-site.hero :content="$content['hero']"
                 :name="$content['header']['business_name']"
                 :theme="$theme"
                 :target="$show['contact'] ? 'contact' : null" />

    @if ($show['about'])
        <x-site.about :content="$content['about']" :theme="$theme" />
    @endif

    @if ($show['services'])
        <x-site.services :content="$content['services']" :theme="$theme" />
    @endif

    @if ($show['gallery'])
        <x-site.gallery :content="$content['gallery']" :images="$images" :theme="$theme" />
    @endif

    @if ($show['contact'])
        <x-site.contact :content="$content['contact']" :theme="$theme" />
    @endif

    <x-site.footer :content="$content['footer']" :theme="$theme" />

</body>
</html>