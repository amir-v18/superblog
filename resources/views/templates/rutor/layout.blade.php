@use('App\Support\Theme')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as on the Rutor front page.
    $themeName = Theme::name($theme ?? null);
    $themeStyle = Theme::cssVariables($theme ?? null);
    $sidePadding = 'px-8 max-[760px]:px-4';
    $width = 'mx-auto w-full max-w-[1280px]';
@endphp
<!DOCTYPE html>
{{-- Inner pages of the Rutor magazine: the front page's name and footer around one article. The name links back to
     the front page and is not a heading, since the page itself owns the single H1. --}}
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
    <header class="border-b border-line">
        <div class="{{ $width }} flex flex-wrap items-end justify-between gap-x-8 gap-y-2 pt-6 pb-4 {{ $sidePadding }}">
            <p class="min-w-0 font-logo text-[32px] leading-[.95] font-bold tracking-[-.04em] wrap-anywhere max-[760px]:text-[26px]">
                <a href="{{ $homeUrl }}" class="hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">{{ $siteName }}</a>
            </p>
            @include('templates.partials.page-nav', ['class' => 'pb-1 text-[11px] font-bold tracking-[.16em] uppercase ml-auto'])
            <time datetime="{{ now()->toDateString() }}" class="pb-1 text-[11px] font-bold tracking-[.16em] text-ink/75 uppercase">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
        </div>
    </header>

    <main class="{{ $width }} flex-1 pt-8 pb-14 {{ $sidePadding }}">
        @yield('content')
    </main>

    <footer class="bg-ink text-paper">
        <div class="{{ $width }} grid gap-2 pt-8 pb-10 {{ $sidePadding }}">
            <p class="font-logo text-[32px] leading-none font-bold tracking-[-.04em] wrap-anywhere">{{ $siteName }}</p>
            <small class="text-[13px] text-paper/85 wrap-anywhere">&copy; {{ now()->year }} {{ $siteName }}. Alla rättigheter förbehållna.</small>
            @include('templates.partials.publisher', ['magazineName' => $siteName, 'class' => 'text-[13px] text-paper/85'])
        </div>
    </footer>
</body>
</html>
