@use('App\Support\PublicSite')
@use('App\Support\StudioMode')
@php
    // Error pages render for every host. On the central host they look like the rest of Pressverket; on a
    // magazine's own domain readers must not see the admin's name or links to it (docs/architecture.md, section 4, 404 pages),
    // so the same page is shown without them, linking back to the magazine's homepage instead.
    $onCentralHost = strtolower(request()->getHost()) === strtolower(PublicSite::centralHost());
    // A 404 for an unknown URL renders before session middleware, so StudioMode then falls back to the default look.
    $lightMode = ! $onCentralHost || StudioMode::isLight();
    $homeUrl = $onCentralHost ? route('admin.dashboard') : url('/');
    $homeLabel = $onCentralHost ? 'Pressverket' : 'Startsida';
@endphp
<!DOCTYPE html>
<html lang="sv"@if ($lightMode) data-studio-mode="light"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title'){{ $onCentralHost ? ' · Pressverket' : '' }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen flex-col bg-studio-bg font-studio text-studio-ink antialiased {{ $lightMode ? '' : '[color-scheme:dark]' }}">
    @if ($onCentralHost)
        <header class="border-b border-studio-line bg-studio-side px-6 py-4">
            <a href="{{ $homeUrl }}" class="inline-flex items-center gap-2.75 studio-focus-ring">
                <span aria-hidden="true" class="text-[26px] text-studio-brand-text">▙</span>
                <span>
                    <b class="block text-base tracking-tight">Pressverket</b>
                    <small class="text-[13px] text-studio-muted">Magasinstudio</small>
                </span>
            </a>
        </header>
    @endif

    <main id="main" class="mx-auto w-full max-w-2xl flex-1 px-6 py-12 sm:py-16">
        <nav aria-label="Brödsmulor" class="text-sm text-studio-muted">
            <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <li><a href="{{ $homeUrl }}" class="underline-offset-4 hover:text-studio-ink hover:underline studio-focus-ring">{{ $homeLabel }}</a></li>
                @if ($onCentralHost)
                    <li aria-hidden="true">/</li>
                    <li><a href="{{ route('admin.dashboard') }}" class="underline-offset-4 hover:text-studio-ink hover:underline studio-focus-ring">Översikt</a></li>
                @endif
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="font-medium text-studio-ink">@yield('title')</li>
            </ol>
        </nav>

        <section class="mt-6 rounded-xl border border-studio-line bg-studio-panel p-6 sm:p-8" aria-labelledby="error-heading">
            <p class="text-sm font-semibold tracking-wide text-studio-brand-text tabular-nums">Fel @yield('code')</p>
            <h1 id="error-heading" class="mt-2 text-2xl font-semibold tracking-tight">@yield('heading')</h1>
            <p class="mt-4 text-studio-muted">@yield('message')</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ $homeUrl }}" class="rounded-lg bg-studio-brand px-4 py-2 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring">
                    {{ $onCentralHost ? 'Till översikten' : 'Till startsidan' }}
                </a>
            </div>
        </section>
    </main>
</body>
</html>
