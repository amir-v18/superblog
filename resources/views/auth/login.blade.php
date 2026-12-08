@extends('layouts.admin')

@section('title', 'Logga in')

{{-- Full screen without the sidebar (see layouts.admin). The background follows the login art in the Figma design:
     a 160° gradient from the studio background to the sidebar color, with a soft brand glow from the bottom right. --}}
@section('no-sidebar', true)
@section('main-class', 'relative flex min-h-screen w-full flex-col items-center justify-center overflow-hidden bg-linear-160 from-studio-bg to-studio-side to-60% px-4 py-16')

@section('content')
    <div aria-hidden="true" class="pointer-events-none absolute -right-30 -bottom-30 size-95 rounded-full bg-radial from-studio-brand/33 to-transparent to-70%"></div>

    <section class="relative flex w-full max-w-md flex-col items-center text-center" aria-labelledby="login-heading">
        <p class="flex items-center gap-2.75">
            <span aria-hidden="true" class="text-[40px] leading-none text-studio-brand-text">▙</span>
            <b class="text-2xl tracking-tight">Pressverket</b>
        </p>

        <h1 id="login-heading" class="mt-10 text-4xl font-semibold tracking-tight">Välkommen</h1>
        <p class="mt-3 max-w-sm text-sm text-studio-muted">Logga in med ditt Google-konto. Nya konton väntar på godkännande av en administratör.</p>

        <div class="mt-10 w-full rounded-2xl border border-studio-line bg-studio-panel/60 p-6 backdrop-blur sm:p-8">
            <a href="{{ route('auth.google.redirect') }}" class="flex w-full items-center justify-center rounded-lg bg-studio-contrast px-4 py-3 text-sm font-semibold text-studio-bg hover:bg-studio-contrast/90 studio-focus-ring">
                <svg aria-hidden="true" class="mr-3 h-5 w-5" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5Z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.74 7.18l7.72 5.99c4.51-4.16 7.06-10.29 7.06-17.64Z"/><path fill="#FBBC05" d="M10.53 28.59A14.4 14.4 0 0 1 9.75 24c0-1.59.27-3.12.76-4.59l-7.98-6.19A23.9 23.9 0 0 0 0 24c0 3.87.93 7.53 2.56 10.78l7.97-6.19Z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.91-5.81l-7.72-5.99c-2.14 1.45-4.89 2.3-8.19 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48Z"/></svg>
                Logga in med Google
            </a>

            @if (session('error'))
                <p role="alert" class="mt-5 rounded-lg border border-studio-bad/30 bg-studio-bad-bg p-3 text-sm text-studio-bad">{{ session('error') }}</p>
            @endif
        </div>
    </section>
@endsection
