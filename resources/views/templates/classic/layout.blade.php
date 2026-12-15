@use('App\Support\Theme')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as on the Classic front page.
    $themeName = Theme::name($theme ?? null);
    $themeStyle = Theme::cssVariables($theme ?? null);
@endphp
<!DOCTYPE html>
{{-- Inner pages of the newspaper-style magazine: the same sheet of paper on the desk as the front page, with a
     smaller masthead that links back to it. The page itself owns the single H1, so the masthead is not a heading. --}}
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
    @fonts(['unifrakturmaguntia', 'playfair-display', 'old-standard-tt', 'im-fell-english-sc'])
</head>
<body class="min-h-screen bg-desk px-5 pt-[22px] pb-[60px] font-body text-ink antialiased max-[640px]:p-0">
    <div class="classic-paper @container mx-auto max-w-[1280px] border px-[clamp(16px,3vw,38px)] pt-[22px] pb-[34px] max-[640px]:px-3.5 max-[640px]:pt-4 max-[640px]:pb-[26px]">
        <header>
            <p class="px-2 pb-2 text-center font-logo text-[clamp(34px,5.4cqw,72px)] leading-none text-balance wrap-anywhere">
                <a href="{{ $homeUrl }}" class="hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">{{ $siteName }}</a>
            </p>
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t-4 border-b border-double border-line px-1 py-1.5 font-caps text-xs tracking-[.14em] uppercase @max-[640px]:justify-center @max-[640px]:text-[10px]">
                <a href="{{ $homeUrl }}" class="hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Förstasidan</a>
                <time datetime="{{ now()->toDateString() }}">{{ now()->locale('sv')->isoFormat('dddd[en den] D MMMM YYYY') }}</time>
                @include('templates.partials.page-nav', ['class' => ''])
                <x-site-account-links variant="classic" />
            </div>
        </header>

        <main>
            @yield('content')
        </main>

        <footer class="mt-[22px] border-t-4 border-double border-line pt-2.5">
            <x-classic.ornament decorative>❖ ❖ ❖</x-classic.ornament>
            <p class="mt-3.5 text-center font-caps text-xs tracking-[.16em] text-muted uppercase wrap-anywhere">&copy; {{ now()->year }} {{ $siteName }}</p>
            @include('templates.partials.publisher', ['magazineName' => $siteName, 'class' => 'mt-2 text-center font-body text-xs text-muted'])
        </footer>
    </div>
</body>
</html>
