<!DOCTYPE html>
{{-- Swedish, like APP_LOCALE (validation and pagination text come from lang/sv).
     The mode attribute is written for the light choice alone (App\Support\StudioMode: the account's choice when
     signed in, the browser's cookie for a guest); without it the tag is exactly as it was without this feature, and
     the default look applies. No other layout writes it. --}}
<html lang="sv"@if (App\Support\StudioMode::isLight()) data-studio-mode="light"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Admin and login pages must never show up in search results. --}}
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') · Pressverket</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Only the logo font of the newspaper theme, for template and magazine thumbnails. Named, so the admin does not start loading other fonts. --}}
    @fonts(['unifrakturmaguntia'])
    {{-- Sidebar groups are closed in the HTML and opened by app.js; without JS every list stays visible. --}}
    <noscript><style>[data-nav-panel][hidden] { display: flex; }</style></noscript>
</head>
{{-- color-scheme makes native controls (radios, scrollbars, dialogs) dark too. --}}
<body class="min-h-screen bg-studio-bg font-studio text-studio-ink antialiased accent-studio-brand [color-scheme:dark] lg:flex">
    @php
        // A route with {superblog} (builder, RSS pages) marks that magazine as active in the menu.
        $currentSuperblog = request()->route('superblog');
        $currentSuperblogId = $currentSuperblog instanceof App\Models\Superblog ? $currentSuperblog->getKey() : $currentSuperblog;
        $navItemClasses = 'flex items-center gap-2.5 rounded-[7px] px-2.5 py-2.25 text-sm text-studio-side-nav bg-studio-contrast/5 hover:bg-studio-contrast/10 aria-[current=page]:bg-studio-contrast/14 aria-[current=page]:font-semibold aria-[current=page]:text-studio-contrast studio-focus-ring studio-light:aria-[current=page]:bg-studio-brand/8';
        // Items inside an open group: no resting background, so only the group heading reads as a button.
        $navSubItemClasses = str_replace(' bg-studio-contrast/5 ', ' ', $navItemClasses).' pl-9';
    @endphp

    {{-- Hidden until focused, so keyboard users can skip the magazine list in the sidebar. --}}
    <a href="#main" class="sr-only rounded-lg bg-studio-brand px-4 py-2 text-sm font-semibold text-studio-on-brand focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50">Hoppa till innehållet</a>

    {{-- A fixed-height sidebar from lg. Below lg it sits above the content, and app.js folds the menu behind the
         "Meny" button so pages start near the top; without JS the whole menu stays visible.
         Off by default: a page that defines @section('no-sidebar') (only the login page) is shown without it. --}}
    @sectionMissing('no-sidebar')
    <aside class="flex flex-col gap-5.5 border-studio-contrast/6 bg-studio-side px-3.5 py-5.5 text-studio-side-ink lg:sticky lg:top-0 lg:h-screen lg:w-60 lg:shrink-0 lg:border-r studio-light:border-studio-line studio-light:max-lg:border-b">
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.75 px-2 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-studio-brand">
                <span aria-hidden="true" class="text-[26px] text-studio-brand-text">▙</span>
                <span>
                    <b class="block text-base tracking-tight">Pressverket</b>
                    <small class="text-[13px] text-studio-side-muted">Magasinstudio</small>
                </span>
            </a>
            @auth
                <button type="button" hidden data-sidebar-toggle aria-expanded="true" aria-controls="sidebar-menu"
                        class="mr-20 inline-flex items-center gap-2 rounded-lg border border-studio-contrast/18 bg-studio-contrast/5 px-3 py-1.5 text-sm font-semibold text-studio-ink hover:border-studio-brand studio-focus-ring lg:hidden">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" class="size-4"><path d="M3 5h14M3 10h14M3 15h14"/></svg>
                    Meny
                </button>
            @endauth
        </div>

        @auth
            <div id="sidebar-menu" data-sidebar-menu class="flex min-h-0 flex-col gap-5.5 max-lg:data-collapsed:hidden lg:flex-1">
            <nav aria-label="Huvudmeny" class="flex flex-col gap-1 overflow-auto lg:flex-1">
                <a href="{{ route('admin.dashboard') }}" @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif class="{{ $navItemClasses }}">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="3" width="5.5" height="5.5" rx="1"/><rect x="11.5" y="3" width="5.5" height="5.5" rx="1"/><rect x="3" y="11.5" width="5.5" height="5.5" rx="1"/><rect x="11.5" y="11.5" width="5.5" height="5.5" rx="1"/></svg>
                    Översikt
                </a>
                {{-- Accounts waiting for approval (or rejected) can only open Översikt, which shows their status page;
                     every other admin route needs an approved account (the access-admin gate), so its links are hidden. --}}
                @if ($sidebarCanAccessAdmin)
                    <a href="{{ route('admin.warnings.index') }}" @if (request()->routeIs('admin.warnings.*')) aria-current="page" @endif class="{{ $navItemClasses }}">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round" class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg"><path d="M5.5 8.5a4.5 4.5 0 0 1 9 0c0 3.6 1.5 5 1.5 5H4s1.5-1.4 1.5-5Z"/><path d="M8.5 16.2a1.6 1.6 0 0 0 3 0"/></svg>
                        <span class="flex-1">Varningar</span>
                        @if ($sidebarWarnings > 0)
                            {{-- Red while something blocks content (a failing feed), orange for article-level problems. --}}
                            <span class="rounded-full px-1.75 py-px text-[13px] font-bold text-studio-on-bad tabular-nums {{ $sidebarWarningErrors > 0 ? 'bg-studio-bad' : 'bg-studio-pending' }}">{{ $sidebarWarnings }}<span class="sr-only"> {{ ($sidebarWarnings === 1 ? 'öppen varning' : 'öppna varningar').($sidebarWarningErrors > 0 ? ', '.$sidebarWarningErrors.' fel' : '') }}</span></span>
                        @endif
                    </a>
                    <a href="{{ route('admin.backlinks.index') }}" @if (request()->routeIs('admin.backlinks.*')) aria-current="page" @endif class="{{ $navItemClasses }}">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg"><path d="M8.5 11.5a3 3 0 0 0 4.2 0l2.6-2.6a3 3 0 0 0-4.2-4.2l-.9.9"/><path d="M11.5 8.5a3 3 0 0 0-4.2 0l-2.6 2.6a3 3 0 0 0 4.2 4.2l.9-.9"/></svg>
                        Ta bort kundlänkar
                    </a>
                @endif

                @if ($sidebarIsAdmin)
                    {{-- Admins get status groups with every magazine; editors open their assignments from Översikt.
                         The heading name opens the group's list page; "Publicerade" only appears once something is live. --}}
                    @foreach ([
                        ['id' => 'publicerade', 'label' => 'Publicerade', 'icon' => 'published', 'route' => 'admin.superblogs.published', 'superblogs' => $sidebarPublished],
                        ['id' => 'under-uppbyggnad', 'label' => 'Under uppbyggnad', 'icon' => 'drafts', 'route' => 'admin.superblogs.drafts', 'superblogs' => $sidebarDrafts],
                    ] as $group)
                        @continue($group['id'] === 'publicerade' && $group['superblogs']->isEmpty())
                        <x-admin.nav-group :id="$group['id']" :label="$group['label']" :icon="$group['icon']" :count="$group['superblogs']->count()"
                                           :href="route($group['route'])" :current="request()->routeIs($group['route'])"
                                           :has-current="request()->routeIs($group['route']) || $group['superblogs']->contains(fn ($superblog) => $superblog->getKey() == $currentSuperblogId)">
                            @forelse ($group['superblogs'] as $superblog)
                                @php
                                    $themeName = App\Support\Theme::nameFor($superblog);
                                @endphp
                                <a href="{{ route('admin.superblogs.edit', $superblog) }}" @if ($superblog->getKey() == $currentSuperblogId) aria-current="page" @endif class="{{ $navSubItemClasses }}">
                                    {{-- data-theme scopes the theme's CSS variables to the dot, so bg-primary is the magazine's own color. --}}
                                    @if ($themeName)
                                        <i data-theme="{{ $themeName }}" aria-hidden="true" class="size-2.5 shrink-0 rounded-[3px] bg-primary"></i>
                                    @else
                                        <i aria-hidden="true" class="size-2.5 shrink-0 rounded-[3px] bg-studio-side-mark"></i>
                                    @endif
                                    <span class="truncate">{{ $superblog->name }}</span>
                                </a>
                            @empty
                                <p class="px-2.5 py-1.5 pl-9 text-[13px] text-studio-side-muted">Inga ännu</p>
                            @endforelse
                        </x-admin.nav-group>
                    @endforeach
                @endif

                {{-- Admin-only pages; the routes check the same permissions again. --}}
                @php
                    $canManageStaff = Gate::allows('manage-staff');
                    $canManageTemplates = Gate::allows('viewAny', App\Models\Template::class);
                    $canManageAppSettings = Gate::allows('manage-settings');
                @endphp
                @if ($canManageStaff || $canManageTemplates || $canManageAppSettings)
                    <div class="mt-3">
                        <x-admin.nav-group id="administration" label="Administration" icon="settings"
                                           :alert="$canManageStaff ? $sidebarPendingStaff : 0"
                                           :alert-label="$sidebarPendingStaff === 1 ? 'konto väntar på godkännande' : 'konton väntar på godkännande'"
                                           :has-current="request()->routeIs('admin.staff.*', 'admin.templates.*', 'admin.settings.*')">
                            @if ($canManageStaff)
                                <a href="{{ route('admin.staff.index') }}" @if (request()->routeIs('admin.staff.*')) aria-current="page" @endif class="{{ $navSubItemClasses }}">
                                    <span class="flex-1">Personal</span>
                                    @if ($sidebarPendingStaff > 0)
                                        <span class="rounded-full bg-studio-brand px-1.75 py-px text-[13px] font-bold text-studio-on-brand tabular-nums">{{ $sidebarPendingStaff }}<span class="sr-only"> {{ $sidebarPendingStaff === 1 ? 'konto väntar' : 'konton väntar' }} på godkännande</span></span>
                                    @endif
                                </a>
                            @endif
                            @if ($canManageTemplates)
                                <a href="{{ route('admin.templates.index') }}" @if (request()->routeIs('admin.templates.*')) aria-current="page" @endif class="{{ $navSubItemClasses }}">Mallar</a>
                            @endif
                            @if ($canManageAppSettings)
                                <a href="{{ route('admin.settings.edit') }}" @if (request()->routeIs('admin.settings.*')) aria-current="page" @endif class="{{ $navSubItemClasses }}">Inställningar</a>
                            @endif
                        </x-admin.nav-group>
                    </div>
                @endif
            </nav>

            @php
                // Initials from the first two words; mb_ functions keep Å, Ä and Ö intact.
                $initials = collect(preg_split('/\s+/u', trim(auth()->user()->name)))
                    ->filter()->take(2)
                    ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
                    ->implode('');
            @endphp
            @can('create', App\Models\Superblog::class)
                {{-- Above the profile, apart from the navigation. Opens the modal at the end of this layout; without JS it is a normal link to the fallback page. --}}
                <a href="{{ route('admin.superblogs.create') }}" data-open-dialog="create-superblog"
                   @if (request()->routeIs('admin.superblogs.create')) aria-current="page" @endif
                   class="{{ $navItemClasses }} justify-center border border-dashed border-studio-side-mark text-studio-side-ink">
                    + Nytt magasin
                </a>
            @endcan
            <div class="flex flex-col gap-2.5 border-t border-studio-contrast/12 px-2 pt-2.5">
                <div class="flex min-w-0 items-center gap-2.5">
                    <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-studio-brand text-xs font-bold text-studio-on-brand">{{ $initials }}</span>
                    <div class="min-w-0">
                        <b class="block truncate text-[13px]">{{ auth()->user()->name }}</b>
                        <small class="text-[13px] text-studio-side-muted">{{ auth()->user()->is_super_admin ? 'Administratör' : 'Redaktör' }}</small>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-lg border border-studio-contrast/18 bg-studio-contrast/5 px-3 py-2.25 text-[13px] font-semibold text-studio-ink transition hover:border-studio-brand hover:bg-studio-brand/13 hover:text-studio-contrast studio-focus-ring">
                        <span aria-hidden="true">⎋</span> Logga ut
                    </button>
                </form>
            </div>
            </div>
        @endauth
    </aside>
    @endif

    {{-- Mode switch in the top right corner of every page, the builder included, at every width. It takes no room,
         so nothing else moves; 8 px from the page edge and 28 px tall, it ends 4 px above the opening row of the
         dashboard. --}}
    <x-admin.mode-toggle class="absolute top-2 right-4 z-10" />

    {{-- Pages can replace the width and padding via @section('main-class'); the default keeps the old layout. --}}
    <main id="main" class="@yield('main-class', 'mx-auto w-full max-w-5xl px-6 py-12') lg:min-w-0">
        {{-- lg:mr-44 keeps the messages clear of the light/dark buttons in the top-right corner (like the builder
             header's lg:pr-44). The × is shown by app.js, so without JS there is no button that does nothing. --}}
        @php($flashClose = '<button type="button" hidden data-flash-close aria-label="Stäng meddelandet" class="-my-1 -mr-1 shrink-0 rounded-md px-2 py-0.5 text-lg leading-none opacity-70 hover:bg-studio-contrast/10 hover:opacity-100 studio-focus-ring"><span aria-hidden="true">×</span></button>')
        @if (session('status'))
            <div role="status" data-flash class="mb-6 flex items-start gap-3 rounded-lg border border-studio-ok/30 bg-studio-live p-4 text-studio-ok lg:mr-44">
                <div class="min-w-0 flex-1">
                    {{ session('status') }}
                    @if (session('status_link_url'))
                        <a href="{{ session('status_link_url') }}" class="ml-1 font-semibold underline underline-offset-4 studio-focus-ring">{{ session('status_link_label') }} →</a>
                    @endif
                </div>
                {!! $flashClose !!}
            </div>
        @endif
        @if (session('warning'))
            <div role="alert" aria-live="assertive" data-flash class="mb-6 flex items-start gap-3 rounded-lg border border-studio-warn-line bg-studio-warn-bg p-4 text-studio-warn-ink lg:mr-44">
                <div class="min-w-0 flex-1">{{ session('warning') }}</div>
                {!! $flashClose !!}
            </div>
        @endif
        @yield('content')
    </main>

    {{-- On every admin page, so the sidebar link opens the same modal everywhere instead of the fallback page. --}}
    @can('create', App\Models\Superblog::class)
        <x-admin.create-superblog-modal />
    @endcan
</body>
</html>
