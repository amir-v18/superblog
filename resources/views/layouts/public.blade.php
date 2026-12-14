@use('App\Support\Theme')
@php
    // $theme is optional: a theme name ('bondebladet') or an array of overrides with an optional base 'name'.
    $themeName = Theme::name($theme ?? null);
    $themeStyle = Theme::cssVariables($theme ?? null);
@endphp
<!DOCTYPE html>
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Superblog')</title>
    <meta name="description" content="@yield('meta_description', '')">
    @if ($isPreview ?? false)
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="canonical" href="@yield('canonical', url()->current())">

    {{-- Open Graph reuses the same sections so each page only defines its SEO values once. --}}
    <meta property="og:type" content="@yield('og_type', 'website')">
    @hasSection('social_title')
        <meta property="og:title" content="@yield('social_title')">
    @else
        <meta property="og:title" content="@yield('title', 'Superblog')">
    @endif
    <meta property="og:description" content="@yield('meta_description', '')">
    <meta property="og:url" content="@yield('canonical', url()->current())">

    {{-- Page-specific head content, e.g. JSON-LD or og:image on article pages. --}}
    @stack('head')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-white font-sans text-slate-900 antialiased">
    <header class="border-b border-slate-200">
        <nav aria-label="Huvudnavigering" class="mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-4 px-6 py-4">
            {{-- Article pages pass their Superblog's name and homepage (the preview homepage inside the admin preview). --}}
            <a href="{{ $homeUrl ?? '#' }}" class="text-lg font-semibold focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-slate-900">{{ $siteName ?? 'Superblog' }}</a>
            <ul class="flex items-center gap-6 text-sm font-medium">
                <li><a href="#" class="hover:underline hover:underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-slate-900">Nyheter</a></li>
                <li><a href="#" class="hover:underline hover:underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-slate-900">Guider</a></li>
                <li><a href="#" class="hover:underline hover:underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-slate-900">Om oss</a></li>
            </ul>
            <x-site-account-links :variant="$themeName ? 'modern' : 'plain'" />
        </nav>
    </header>

    {{-- No <h1> here: each page renders exactly one H1 itself (SEO rule). --}}
    <main class="mx-auto w-full max-w-3xl flex-1 px-6 py-12">
        @yield('content')
    </main>

    <footer class="border-t border-slate-200">
        <div class="mx-auto max-w-3xl px-6 py-6 text-sm text-slate-600">
            &copy; {{ date('Y') }} Superblog
            {{-- Only magazine pages (the Modern article page) pass $siteName; the demo pages have no publisher. --}}
            @isset($siteName)
                @include('templates.partials.publisher', ['magazineName' => $siteName, 'class' => 'mt-2'])
            @endisset
        </div>
    </footer>
</body>
</html>
