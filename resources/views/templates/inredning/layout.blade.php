@use('App\Support\Theme')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as on the Inredning front page.
    $themeName = Theme::name($theme ?? null);
    $themeStyle = Theme::cssVariables($theme ?? null);
    $sidePadding = 'px-[clamp(16px,5vw,76px)]';
    $smallCaps = 'text-[11px] tracking-[.14em] uppercase';
@endphp
<!DOCTYPE html>
{{-- Inner pages of the Inredning magazine: the front page's frame, name and footer around one article. The name
     links back to the front page and is not a heading, since the page itself owns the single H1. --}}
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
<body class="bg-paper font-body leading-[1.5] text-ink antialiased">
    <div class="mx-auto flex min-h-screen w-full max-w-[1480px] flex-col border-x border-line max-[640px]:border-x-0">
        <header>
            <div class="flex flex-wrap items-center justify-center gap-x-8 gap-y-1 border-b border-ink py-2.5 {{ $smallCaps }} {{ $sidePadding }}">
                <time datetime="{{ now()->toDateString() }}">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
                @include('templates.partials.page-nav', ['class' => ''])
            </div>
            <div class="flex min-h-[110px] items-center justify-center border-b border-ink py-5 {{ $sidePadding }}">
                <p class="text-center font-logo text-[clamp(40px,6vw,80px)] leading-[.85] font-normal tracking-[-.06em] text-balance wrap-anywhere">
                    <a href="{{ $homeUrl }}" class="hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">{{ $siteName }}</a>
                </p>
            </div>
        </header>

        <main class="flex-1 pt-10 pb-20 max-[760px]:pt-6 max-[760px]:pb-14 {{ $sidePadding }}">
            @yield('content')
        </main>

        <footer class="border-t border-ink py-14 text-center {{ $sidePadding }}">
            <p class="font-logo text-[clamp(40px,6vw,80px)] leading-none font-normal tracking-[-.05em] wrap-anywhere">{{ $siteName }}</p>
            <small class="mt-5 block text-[12px] tracking-[.1em] text-ink/75 uppercase wrap-anywhere">&copy; {{ now()->year }} {{ $siteName }}</small>
            @include('templates.partials.publisher', ['magazineName' => $siteName, 'class' => 'mt-3 text-[12px] text-ink/75'])
        </footer>
    </div>
</body>
</html>
