@use('App\Support\Theme')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as on the Äventyr front page.
    $themeName = Theme::name($theme ?? null);
    $themeStyle = Theme::cssVariables($theme ?? null);
    $sidePadding = 'px-10 max-[760px]:px-4';
    $eyebrow = 'text-[11px] font-bold tracking-[.2em] uppercase';
@endphp
<!DOCTYPE html>
{{-- Inner pages of the Äventyr magazine: the front page's name and footer around one article. The name links back
     to the front page and is not a heading, since the page itself owns the single H1. --}}
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- As on the front page: anything that does not say it is public gets noindex. --}}
    @if ($isPreview ?? true)
        <meta name="robots" content="noindex, nofollow">
    @endif
    <title>@yield('title', $siteName)</title>
    <meta name="description" content="@yield('meta_description', '')">
    @unless (View::hasSection('no-canonical'))
        <link rel="canonical" href="@yield('canonical', url()->current())">
    @endunless
    <meta property="og:type" content="@yield('og_type', 'website')">
    @hasSection('social_title')
        <meta property="og:title" content="@yield('social_title')">
    @else
        <meta property="og:title" content="@yield('title', $siteName)">
    @endif
    <meta property="og:description" content="@yield('meta_description', '')">
    <meta property="og:url" content="@yield('canonical', url()->current())">
    <meta property="og:site_name" content="{{ $siteName }}">
    @stack('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Every theme can be picked for every template, so the newspaper theme's fonts are loaded here too. --}}
    @fonts(['unifrakturmaguntia', 'playfair-display', 'old-standard-tt', 'im-fell-english-sc'])
</head>
<body class="flex min-h-screen flex-col bg-paper font-body leading-[1.45] text-ink antialiased">
    <header class="border-b border-ink/30">
        <div class="flex min-h-10 flex-wrap items-center justify-center gap-x-8 gap-y-1 border-b border-ink/20 py-2 {{ $eyebrow }} {{ $sidePadding }}">
            <time datetime="{{ now()->toDateString() }}">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
            @include('templates.partials.page-nav', ['class' => ''])
        </div>
        <p class="py-5 text-center font-logo text-[40px] leading-none font-black tracking-[-.06em] uppercase wrap-anywhere max-[760px]:text-[30px] {{ $sidePadding }}">
            <a href="{{ $homeUrl }}" class="hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">{{ $siteName }}<span aria-hidden="true" class="text-accent">.</span></a>
        </p>
    </header>

    <main class="flex-1 pt-10 pb-20 max-[760px]:pt-6 max-[760px]:pb-14 {{ $sidePadding }}">
        @yield('content')
    </main>

    <footer class="bg-deep text-paper">
        <div class="grid gap-3 pt-16 pb-10 {{ $sidePadding }}">
            <p class="font-logo text-[56px] leading-none font-black tracking-[-.06em] uppercase wrap-anywhere max-[760px]:text-[38px]">{{ $siteName }}<span aria-hidden="true" class="text-accent">.</span></p>
            <small class="border-t border-paper/25 pt-6 text-[11px] font-bold tracking-[.18em] text-paper/85 uppercase wrap-anywhere">&copy; {{ now()->year }} {{ $siteName }}</small>
            @include('templates.partials.publisher', ['magazineName' => $siteName, 'class' => 'text-[12px] text-paper/85'])
        </div>
    </footer>
</body>
</html>
