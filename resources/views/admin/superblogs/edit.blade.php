@extends('layouts.admin')
@use('App\Support\Theme')

@section('title', $superblog->name)

{{-- Full width and, from lg, exactly the window height, so the panel and the preview scroll separately. --}}
@section('main-class', 'flex w-full flex-col lg:h-screen')

@section('content')
    @php
        // Tabs are plain links with ?flik=..., so only the active tab is rendered and no JS is needed.
        // Each implemented step is a query-string tab with its own content branch below.
        $canManageSettings = $canManageSettings ?? false;
        // Always "Publicera": the tab reviews pending changes even when the magazine is live.
        $publicationTab = $canManageSettings ? '6 Publicera' : '3 Publicera';
        $tabs = $canManageSettings
            ? ['innehall' => '4 Innehåll', 'skriv-artikel' => '5 Skriv artikel', 'publicera' => $publicationTab]
            : ['innehall' => '1 Innehåll', 'skriv-artikel' => '2 Skriv artikel', 'publicera' => $publicationTab];
        if ($canManageSettings) {
            $tabs = ['grund' => '1 Grund', 'utseende' => '2 Utseende', 'floden' => '3 Flöden'] + $tabs;
        }
        $tab = in_array(request()->query('flik'), array_keys($tabs), true) ? request()->query('flik') : ($canManageSettings ? 'grund' : 'innehall');
        $tabClasses = 'block border-b-2 border-transparent px-2 py-[13px] text-center text-[13px] font-semibold text-studio-muted hover:text-studio-ink aria-[current=page]:border-studio-brand aria-[current=page]:text-studio-brand-text focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-studio-brand';
        // The layout's "Nytt magasin" modal posts name, domain and template_id too, and old input is shared by
        // every form on the page. After a failed modal submit, its errors and values belong to the modal only.
        $fromCreateModal = old('_form') === 'create-superblog';
        $old = fn (string $key, mixed $default = null): mixed => $fromCreateModal ? $default : old($key, $default);
        // On wide screens the header starts at the very top, next to the layout's mode switch in the page corner
        // (about 160 px from the right edge). The header keeps 176 px free on the right there, so a long magazine
        // name is cut short ahead of the switch. On narrow screens the sidebar sits above the header.
    @endphp

    <header class="flex flex-wrap items-center gap-4 border-b border-studio-line bg-studio-side px-5 py-3 lg:pr-44">
        <a href="{{ route('admin.dashboard') }}" class="rounded-lg px-3.5 py-2 text-[13px] font-semibold text-studio-muted hover:text-studio-ink studio-focus-ring"><span aria-hidden="true">←</span> Alla magasin</a>
        <div class="flex min-w-0 flex-1 items-center gap-2.5">
            <h1 class="truncate text-lg font-semibold">{{ $superblog->name }}</h1>
            <x-admin.status-pill :live="$superblog->status === 'published'" />
        </div>
    </header>

    <div class="lg:grid lg:min-h-0 lg:flex-1 lg:grid-cols-[390px_minmax(0,1fr)]">
        <section aria-label="Magasinets inställningar" class="flex flex-col border-studio-line bg-studio-side lg:min-h-0 lg:border-r">
            <nav aria-label="Byggarens steg" class="border-b border-studio-line">
                <ul class="grid grid-cols-3">
                    @foreach ($tabs as $key => $label)
                        <li>
                            {{-- "Skriv artikel" goes straight to the editor; ?flik=skriv-artikel still shows its short fallback panel. --}}
                            <a href="{{ $key === 'skriv-artikel' ? route('admin.superblogs.articles.create', $superblog) : route('admin.superblogs.edit', [$superblog, 'flik' => $key]) }}" @if ($tab === $key) aria-current="page" @endif class="{{ $tabClasses }}">{{ $label }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="flex flex-col gap-3.5 p-5 lg:flex-1 lg:overflow-y-auto">
                @if ($errors->any() && ! $fromCreateModal)
                    <x-admin.errors />
                @endif

                @if ($tab === 'grund')
                    <form method="POST" action="{{ route('admin.superblogs.update', $superblog) }}" class="space-y-6">
                        @csrf
                        @method('PUT')

                        <h2 class="text-lg font-semibold">Grunduppgifter</h2>

                        <div>
                            <label for="name" class="block text-sm font-medium">Namn</label>
                            <x-admin.input id="name" name="name" data-live-name-source value="{{ $old('name', $superblog->name) }}" required maxlength="255" class="mt-2" />
                        </div>

                        <div>
                            <span class="block text-sm font-medium">Vald mall</span>
                            <p class="mt-2 rounded-lg border border-studio-line bg-studio-bg p-3 text-sm">{{ $superblog->template?->name ?? 'Okänd mall' }}</p>
                        </div>

                        <x-admin.domain-input id="domain" :value="$old('domain', $superblog->domain)">
                            Webbadress <small class="font-normal text-studio-muted">(krävs för publicering)</small>
                        </x-admin.domain-input>

                        <div>
                            <x-admin.button>Spara</x-admin.button>
                        </div>
                    </form>
                    {{-- One line and one button; the confirmation page names the magazine and asks again. --}}
                    <section aria-label="Ta bort magasinet" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-studio-bad/35 bg-studio-panel p-4">
                        <p class="min-w-0 flex-1 basis-48 text-sm text-studio-muted">Går inte att ångra.</p>
                        <a href="{{ route('admin.superblogs.delete', $superblog) }}" class="inline-flex shrink-0 rounded-lg border border-studio-bad/50 px-3.5 py-2 text-sm font-semibold text-studio-bad hover:bg-studio-bad/10 studio-focus-ring">Ta bort magasinet</a>
                    </section>
                @elseif ($tab === 'floden')
                    @php
                        // The dashboard card shows the same value.
                        $lastFetchedAt = $rssSources->max('last_fetched_at');
                        $lastFetched = $lastFetchedAt ? ucfirst($lastFetchedAt->locale('sv')->diffForHumans()) : 'Aldrig';
                    @endphp

                    <section aria-labelledby="feeds-heading">
                        <h2 id="feeds-heading" class="text-lg font-semibold">RSS-flöden</h2>
                        <p class="mt-1 text-[13px] leading-normal text-studio-muted">Senast hämtat: {{ $lastFetched }}.</p>

                        @if (session('error'))
                            <div role="alert" class="mt-4 rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-4 text-studio-bad">{{ session('error') }}</div>
                        @endif

                        <form method="POST" action="{{ route('admin.superblogs.rss-sources.store', $superblog) }}" class="mt-4 flex flex-col gap-2 rounded-[10px] border border-dashed border-studio-line-dash p-3">
                            @csrf
                            {{-- fran brings the user back to this tab; without it the controller goes to the RSS list. --}}
                            <input type="hidden" name="fran" value="byggaren">
                            {{-- The backend requires is_active, so new feeds are added as active. --}}
                            <input type="hidden" name="is_active" value="1">
                            <h3 class="text-[13px] font-semibold">Lägg till flöde</h3>
                            <x-admin.input name="name" value="{{ $old('name') }}" required maxlength="255" placeholder="Namn, t.ex. Lokalnytt" aria-label="Flödets namn" class="text-sm" />
                            <x-admin.input name="url" type="url" value="{{ $old('url') }}" required maxlength="65535" placeholder="https://exempel.se/rss.xml" aria-label="Flödets adress" class="text-sm" />
                            <x-admin.button class="self-end">Lägg till</x-admin.button>
                        </form>

                        <h3 class="mt-5.5 mb-2 text-[13px] font-semibold tracking-[.04em]">Tillagda flöden <small class="ml-1 text-studio-muted">{{ $rssSources->count() }}</small></h3>

                        @if ($rssSources->isEmpty())
                            <div class="flex flex-col items-start gap-1.5 rounded-[10px] border border-dashed border-studio-line p-4 text-[13px] leading-[1.45]">
                                <b>Inga flöden ännu</b>
                                <span class="text-studio-muted">Lägg till ditt första RSS-flöde ovan.</span>
                            </div>
                        @else
                            <ul class="flex flex-col gap-2.5">
                                @foreach ($rssSources as $rssSource)
                                    <li @class(['flex flex-col gap-2 rounded-[10px] border border-studio-line p-[11px]', 'opacity-60' => ! $rssSource->is_active])>
                                        <div class="flex items-center gap-2.5">
                                            <p class="min-w-0 flex-1 truncate text-sm font-semibold" title="{{ $rssSource->name }}">{{ $rssSource->name }}</p>
                                            {{-- The toggle resends the saved name and url, which the update endpoint requires. --}}
                                            <form method="POST" action="{{ route('admin.superblogs.rss-sources.update', [$superblog, $rssSource]) }}" class="flex shrink-0">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="fran" value="byggaren">
                                                <input type="hidden" name="name" value="{{ $rssSource->name }}">
                                                <input type="hidden" name="url" value="{{ $rssSource->url }}">
                                                <input type="hidden" name="is_active" value="{{ $rssSource->is_active ? 0 : 1 }}">
                                                <button type="submit" role="switch" aria-checked="{{ $rssSource->is_active ? 'true' : 'false' }}" aria-label="Aktivt flöde: {{ $rssSource->name }}" @class(['relative h-5 w-[34px] rounded-full transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:bg-white after:transition-transform studio-focus-ring', 'bg-studio-brand after:translate-x-3.5' => $rssSource->is_active, 'bg-studio-switch-off' => ! $rssSource->is_active])></button>
                                            </form>
                                        </div>
                                        @if ($rssSource->is_active)
                                            <form id="fetch-{{ $rssSource->id }}" method="POST" action="{{ route('admin.superblogs.rss-sources.fetch', [$superblog, $rssSource]) }}" class="hidden">
                                                @csrf
                                                <input type="hidden" name="fran" value="byggaren">
                                            </form>
                                        @endif
                                        <p class="break-all text-sm text-studio-muted">{{ $rssSource->url }}</p>
                                        <div class="flex items-center justify-end gap-3">
                                            @if ($rssSource->is_active)
                                                <div class="mr-auto flex min-w-0 flex-wrap items-center gap-2">
                                                    <input id="fetch-quantity-{{ $rssSource->id }}" form="fetch-{{ $rssSource->id }}" name="quantity" type="number" min="1" max="500" value="{{ old('quantity', 1) }}" aria-label="Hämta högst antal artiklar för {{ $rssSource->name }}" class="w-16 rounded-md border border-studio-line bg-studio-bg px-2 py-1.5 text-sm text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
                                                    <span class="text-[13px] text-studio-muted">artiklar</span>
                                                    <button type="submit" form="fetch-{{ $rssSource->id }}" data-pending-text="Hämtar…" class="rounded-lg border border-studio-line px-3 py-1.5 text-[13px] font-semibold hover:border-studio-line-hover studio-focus-ring disabled:opacity-60">↻ Hämta nu</button>
                                                </div>
                                            @endif
                                            <a href="{{ route('admin.superblogs.rss-sources.delete', [$superblog, $rssSource, 'fran' => 'byggaren']) }}" aria-label="Ta bort {{ $rssSource->name }}" title="Ta bort" class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-studio-bad hover:bg-studio-bad/12 studio-focus-ring">
                                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4" xmlns="http://www.w3.org/2000/svg"><path d="M3.5 5.5h13m-11.5 0 .7 11h8.6l.7-11M7.5 5.5V3.75h5V5.5m-4.25 3v5m3.5-5v5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>
                                            </a>
                                        </div>
                                        {{-- The count is stored RSS items, not published articles. --}}
                                        <small class="text-[13px] text-studio-muted">{{ $rssSource->is_active ? 'Aktiv · '.$rssSource->rss_items_count.' '.($rssSource->rss_items_count === 1 ? 'artikel' : 'artiklar') : ($rssSource->isPausedAfterFailures() ? 'Pausad efter '.\App\Models\RssSource::PAUSE_AFTER_FAILURES.' misslyckade hämtningar i rad · slå på igen när adressen fungerar' : 'Pausad') }}</small>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>

                    @php
                        $presets = \App\Http\Controllers\Admin\SuperblogAutomationController::INTERVAL_PRESETS;
                        $interval = $superblog->rss_fetch_interval_minutes;
                        $selectedInterval = $old('rss_interval', $interval === null ? 'off' : (array_key_exists($interval, $presets) ? (string) $interval : 'custom'));
                        $customInterval = $old('rss_interval_custom', $interval !== null && ! array_key_exists($interval, $presets) ? $interval : '');
                        $autoPublish = (bool) $old('auto_publish_rss', $superblog->auto_publish_rss);
                        $fieldClasses = 'rounded-md border border-studio-line bg-studio-bg px-2 py-1.5 text-sm text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line';
                    @endphp
                    {{-- This magazine's own automation; every magazine has its own (decided 9 December 2026). --}}
                    <form method="POST" action="{{ route('admin.superblogs.automation.update', $superblog) }}" aria-labelledby="automation-heading" class="group mt-2 flex flex-col gap-4 rounded-[10px] border border-studio-line p-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <h2 id="automation-heading" class="text-[15px] font-semibold">Automatik</h2>
                            <p class="mt-0.5 text-[13px] leading-normal text-studio-muted">Gäller bara {{ $superblog->name }}. Varje ny artikel skrivs om av AI och kostar krediter.</p>
                        </div>

                        <div>
                            <label for="rss_interval" class="block text-[13px] font-semibold">Hämta nya artiklar</label>
                            <select id="rss_interval" name="rss_interval" class="mt-1.5 w-full {{ $fieldClasses }}">
                                <option value="off" @selected($selectedInterval === 'off')>Av, bara med Hämta nu</option>
                                @foreach ($presets as $minutes => $label)
                                    <option value="{{ $minutes }}" @selected($selectedInterval === (string) $minutes)>{{ $label }}</option>
                                @endforeach
                                <option value="custom" @selected($selectedInterval === 'custom')>Anpassat…</option>
                            </select>
                            {{-- Shown only while "Anpassat" is chosen (CSS :has, no JS); ignored for the other choices. --}}
                            <label class="mt-2 hidden items-center gap-2 text-[13px] text-studio-muted group-has-[option[value=custom]:checked]:flex">
                                Var
                                <input name="rss_interval_custom" type="number" inputmode="numeric" min="15" max="1440" step="1" value="{{ $customInterval }}" aria-label="Anpassat intervall i minuter" class="w-20 {{ $fieldClasses }}">
                                minut (15–1 440)
                            </label>
                        </div>

                        <div>
                            <label for="rss_daily_limit" class="block text-[13px] font-semibold">Max nya artiklar per dygn</label>
                            <input id="rss_daily_limit" name="rss_daily_limit" type="number" inputmode="numeric" min="1" max="{{ \App\Models\Superblog::MAX_RSS_DAILY_LIMIT }}" step="1" required value="{{ $old('rss_daily_limit', $superblog->rss_daily_limit) }}" aria-describedby="rss-daily-limit-help" class="mt-1.5 w-20 {{ $fieldClasses }}">
                            <p id="rss-daily-limit-help" class="mt-1 text-[13px] text-studio-muted">Totalt för magasinets alla flöden, nyaste först. Gäller inte Hämta nu.</p>
                        </div>

                        {{-- relative: the sr-only checkbox is absolute and must stay inside the scrolling panel, or it stretches the page. --}}
                        <label class="relative flex items-start gap-3">
                            <input type="hidden" name="auto_publish_rss" value="0">
                            <input type="checkbox" name="auto_publish_rss" value="1" role="switch" @checked($autoPublish) aria-describedby="auto-publish-help" class="peer sr-only">
                            <span aria-hidden="true" class="relative mt-0.5 h-5 w-[34px] shrink-0 rounded-full bg-studio-switch-off transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:bg-white after:transition-transform peer-checked:bg-studio-brand peer-checked:after:translate-x-3.5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-studio-brand"></span>
                            <span class="text-[13px]">
                                <span class="block font-semibold">Publicera RSS-artiklar automatiskt</span>
                                <span id="auto-publish-help" class="block text-studio-muted">När AI har skrivit om artikeln och skapat bilden. Manuella artiklar publicerar du alltid själv.</span>
                            </span>
                        </label>

                        <x-admin.button class="self-start">Spara inställningar</x-admin.button>
                    </form>
                @elseif ($tab === 'innehall')
                    <section aria-labelledby="articles-heading" data-ai-status-poll-url="{{ route('admin.superblogs.articles.ai-status', $superblog) }}" data-ai-status-active="{{ $hasActiveAiRewrites ? 'true' : 'false' }}">
                        <h2 id="articles-heading" class="text-lg font-semibold">Innehåll</h2>
                        <p data-ai-status-poll-error hidden role="alert" class="mt-3 rounded-lg border border-studio-warn-line bg-studio-warn-bg p-3 text-sm text-studio-warn-ink">AI-statusen kunde inte uppdateras. Vi försöker igen automatiskt.</p>
                        {{-- The one live region for AI status changes; app.js writes a short summary per poll. --}}
                        <p data-ai-status-announcer role="status" aria-live="polite" class="sr-only"></p>
                        <div hidden data-article-delete-notice role="status" aria-live="polite" class="fixed top-4 right-4 left-4 z-50 mx-auto max-w-md rounded-lg border border-studio-ok/30 bg-studio-live p-3 text-sm text-studio-ok shadow-xl"></div>

                        @foreach ([
                            ['key' => 'manual', 'label' => 'Manuella artiklar', 'articles' => $manualArticles],
                            ['key' => 'rss', 'label' => 'RSS-artiklar', 'articles' => $rssArticles],
                        ] as $group)
                            @include('admin.superblogs._article-section', ['group' => $group, 'superblog' => $superblog])
                        @endforeach

                        {{-- Om oss, Kontakt and Integritetspolicy (App\Support\MagazinePages): edited and published in the article
                             editor like any article, but never part of the article lists, selection or Publicera. --}}
                        <section aria-labelledby="magazine-pages-heading" class="mt-6">
                            <h3 id="magazine-pages-heading" class="text-sm font-semibold">Sidor</h3>
                            <p class="mt-1 text-[13px] text-studio-muted">Länkas från sidhuvudet och sidfoten. Tills en sida har publicerats visas standardtexten.</p>
                            <ul class="mt-3 divide-y divide-studio-line rounded-lg border border-studio-line bg-studio-panel">
                                @foreach (\App\Support\MagazinePages::overview($superblog) as $page)
                                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3.5 py-2.5">
                                        <span class="min-w-0">
                                            <span class="block text-sm font-medium">{{ $page['title'] }}</span>
                                            <span class="block text-[12px] text-studio-muted">{{ match ($page['status']) {
                                                'published' => $page['changed'] ? 'Publicerad · opublicerade ändringar' : 'Publicerad',
                                                'draft' => 'Utkast · standardtexten visas',
                                                default => 'Standardtext',
                                            } }}</span>
                                        </span>
                                        {{-- relative: the sr-only text is absolute and must stay inside the scrolling panel, or it stretches the page. --}}
                                        <a href="{{ route('admin.superblogs.pages.edit', [$superblog, $page['slug']]) }}" class="relative rounded-lg border border-studio-line px-3 py-1.5 text-[13px] font-medium hover:border-studio-line-bright studio-focus-ring">Redigera<span class="sr-only"> {{ $page['title'] }}</span></a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>

                        @if ($manualArticles->total() > 0 || $rssArticles->total() > 0)
                            {{-- One form for both lists. Saving never publishes; it opens Publicera. JS adds checks made on
                                 other pages before submitting and keeps the unsaved count up to date.
                                 lg:-bottom-5 cancels the scrolling panel's p-5: sticky respects that padding, so bottom-0 left a
                                 20 px strip under the bar where articles showed through. Below lg the page itself scrolls. --}}
                            <form id="article-selection-form" method="POST" data-article-selection-form
                                  action="{{ route('admin.superblogs.articles.selection.update', [$superblog, 'flik' => 'innehall', 'manual_page' => request()->query('manual_page', 1), 'rss_page' => request()->query('rss_page', 1)]) }}"
                                  class="sticky bottom-0 z-20 -mx-5 -mb-5 mt-6 flex lg:-bottom-5 flex-wrap items-center justify-end gap-3 border-t border-studio-line bg-studio-side px-5 py-3">
                                @csrf
                                @method('PUT')
                                <p data-selection-unsaved role="status" aria-live="polite" class="mr-auto text-sm text-studio-muted"></p>
                                <x-admin.button>Spara urval</x-admin.button>
                            </form>
                        @endif
                    </section>
                @elseif ($tab === 'skriv-artikel')
                    <section aria-labelledby="write-article-heading">
                        <h2 id="write-article-heading" class="text-lg font-semibold">Skriv artikel</h2>
                        <a href="{{ route('admin.superblogs.articles.create', $superblog) }}" class="mt-4 inline-flex rounded-lg bg-studio-brand px-4 py-2 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring">Skapa artikel</a>
                    </section>
                @elseif ($tab === 'publicera')
                    <section aria-labelledby="publish-heading">
                        <h2 id="publish-heading" class="text-lg font-semibold">{{ $canManageSettings ? 'Publicera innehåll' : 'Publicera artiklar' }}</h2>

                            @if ($publicationErrors !== [])
                                @php
                                    $grundFieldNames = ['name' => 'Namn', 'template_id' => 'Mall', 'domain' => 'Domän'];
                                @endphp
                                <aside role="status" class="mt-5 rounded-lg border border-studio-warn-line bg-studio-warn-bg p-4 text-sm text-studio-warn-ink">
                                    <p class="font-semibold">Komplettera Grund innan du publicerar</p>
                                    <ul class="mt-2 list-inside list-disc">
                                        @foreach ($publicationErrors as $field => $messages)
                                            <li>{{ $grundFieldNames[$field] ?? $field }}</li>
                                        @endforeach
                                    </ul>
                                    <a href="{{ route('admin.superblogs.edit', [$superblog, 'flik' => 'grund']) }}" class="mt-3 inline-block font-medium underline underline-offset-4 studio-focus-ring">Gå till Grund</a>
                                </aside>
                            @endif

                        @if (! $publicationSummary['has_pending'])
                                <p role="status" class="mt-5 rounded-lg border border-studio-line bg-studio-panel p-4 text-sm text-studio-muted">Inga ändringar att publicera.</p>
                            @else
                                <div class="mt-5 space-y-3" aria-label="Väntande publiceringsändringar">
                                    @if ($publicationSummary['publish_superblog'])
                                        <p class="rounded-lg border border-studio-line bg-studio-panel p-3 text-sm"><strong>Magasinet</strong> publiceras.</p>
                                    @endif
                                    @foreach ([['key' => 'to_publish', 'title' => 'Nya artiklar att publicera'], ['key' => 'to_update', 'title' => 'Publicerade artiklar med ändringar'], ['key' => 'to_withdraw', 'title' => 'Publicerade artiklar att dra tillbaka']] as $pendingGroup)
                                        @if ($publicationSummary[$pendingGroup['key']]->isNotEmpty())
                                            <section class="rounded-lg border border-studio-line bg-studio-panel p-3">
                                                <h3 class="text-sm font-semibold">{{ $pendingGroup['title'] }} ({{ $publicationSummary[$pendingGroup['key']]->count() }})</h3>
                                                <ul class="mt-2 list-inside list-disc text-sm text-studio-muted">
                                                    @foreach ($publicationSummary[$pendingGroup['key']] as $pendingArticle)
                                                        <li>{{ $pendingArticle->title }}</li>
                                                    @endforeach
                                                </ul>
                                            </section>
                                        @endif
                                    @endforeach
                                    @if ($publicationSummary['blocked']->isNotEmpty())
                                        <aside role="alert" class="rounded-lg border border-studio-warn-line bg-studio-warn-bg p-3 text-sm text-studio-warn-ink">
                                            <p class="font-semibold">Väntar på AI-omskrivning</p>
                                            <ul class="mt-2 list-inside list-disc">
                                                @foreach ($publicationSummary['blocked'] as $blockedArticle)<li>{{ $blockedArticle->title }} · {{ match ($blockedArticle->aiPipelineStatus()) { 'failed' => 'misslyckades', 'image' => 'bilden skapas', default => 'bearbetas' } }}</li>@endforeach
                                            </ul>
                                        </aside>
                                    @endif
                                </div>

                                <form method="POST" action="{{ route('admin.superblogs.articles.publish-selected', $superblog) }}" class="mt-5">
                                    @csrf
                                    <button type="submit" @disabled(! $publicationCanSubmit) class="rounded-lg bg-studio-brand px-4 py-2 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring disabled:cursor-not-allowed disabled:opacity-50">Publicera ändringar</button>
                                </form>
                        @endif

                        @if ($canManageSettings && $superblog->status === 'published')
                            <section aria-labelledby="unpublish-heading" class="mt-8 border-t border-studio-line pt-5">
                                <h3 id="unpublish-heading" class="text-sm font-semibold">Ta hela magasinet offline</h3>
                                {{-- With JS the button opens the confirmation dialog; without JS it submits directly, as before. --}}
                                <form method="POST" action="{{ route('admin.superblogs.unpublish', $superblog) }}" class="mt-4">
                                    @csrf
                                    <button type="submit" data-open-dialog="unpublish-superblog" class="rounded-lg border border-studio-bad/50 px-4 py-2 text-sm font-semibold text-studio-bad hover:bg-studio-bad/12 studio-focus-ring">Avpublicera magasinet</button>
                                </form>

                                <dialog id="unpublish-superblog" aria-labelledby="unpublish-dialog-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-studio-bad/40 bg-studio-panel p-0 text-studio-ink shadow-xl backdrop:bg-black/60">
                                    <div class="p-5">
                                        <h4 id="unpublish-dialog-heading" class="text-lg font-semibold">Ta {{ $superblog->name }} offline?</h4>
                                        <p class="mt-2 break-words text-sm text-studio-muted">{{ $superblog->domain ?: 'Magasinet' }} slutar visas direkt. Du kan publicera igen.</p>
                                        <form method="POST" action="{{ route('admin.superblogs.unpublish', $superblog) }}" class="mt-5 flex flex-wrap items-center justify-end gap-3">
                                            @csrf
                                            <button type="button" data-close-dialog class="rounded-lg border border-studio-line px-3.5 py-2 text-sm font-medium hover:border-studio-line-bright studio-focus-ring">Avbryt</button>
                                            <button type="submit" class="rounded-lg bg-studio-bad px-3.5 py-2 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring">Ta offline</button>
                                        </form>
                                    </div>
                                </dialog>
                            </section>
                        @endif
                    </section>
                @else
                    @php
                        // Theme::nameFor() returns null for a missing or unknown stored name, so nothing is preselected then.
                        $currentTheme = Theme::nameFor($superblog);
                        $selectedTheme = old('theme', $currentTheme);
                        // Full class names on purpose: Tailwind only generates classes it finds as complete strings.
                        $swatches = ['bg-paper', 'bg-ink', 'bg-primary', 'bg-deep', 'bg-pale', 'bg-line'];
                    @endphp

                    <form method="POST" action="{{ route('admin.superblogs.theme.update', $superblog) }}" class="space-y-6">
                        @csrf
                        @method('PUT')

                        <div>
                            <h2 class="text-lg font-semibold">Utseende</h2>
                            @if ($currentTheme === null)
                                <p class="mt-2 text-sm text-studio-muted">Inget tema är valt än.</p>
                            @endif
                        </div>

                        <fieldset>
                            <legend class="sr-only">Tema</legend>
                            {{-- One column: the 390 px panel is too narrow for two cards with six swatches each. --}}
                            <div class="grid gap-4">
                                @foreach (Theme::NAMES as $name)
                                    <label class="flex cursor-pointer flex-col gap-3 rounded-lg border border-studio-line p-4 has-checked:border-studio-brand has-checked:ring-3 has-checked:ring-studio-brand/20">
                                        <span class="flex items-center gap-3">
                                            <input type="radio" name="theme" value="{{ $name }}" required @checked($selectedTheme === $name)>
                                            <span class="text-sm font-medium">{{ Theme::label($name) }}</span>
                                        </span>
                                        {{-- data-theme scopes the theme's CSS variables to this preview; no values are written into a style attribute. --}}
                                        <span data-theme="{{ $name }}" aria-hidden="true" class="block rounded-md bg-paper p-3 text-ink">
                                            <span class="flex gap-1.5">
                                                @foreach ($swatches as $swatch)
                                                    <span class="size-6 rounded border border-line {{ $swatch }}"></span>
                                                @endforeach
                                            </span>
                                            <span class="mt-3 block font-display text-lg font-semibold">Aa Rubrik</span>
                                            <span class="block font-body text-sm text-muted">Brödtext i temats typsnitt</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div>
                            <x-admin.button>Spara</x-admin.button>
                        </div>
                    </form>
                @endif
            </div>
        </section>

        {{-- Stacks below the builder on small screens and shares the remaining grid width on desktop. --}}
        <section aria-label="Förhandsvisning" class="flex h-[70vh] h-[70dvh] min-w-0 flex-col bg-studio-preview-bg lg:h-auto lg:min-h-0">
            <div class="flex flex-wrap items-center gap-3 border-b border-studio-line bg-studio-side px-4 py-2.25 text-[13px] text-studio-muted">
                <code class="min-w-0 flex-1 truncate rounded-md bg-studio-bg px-2.5 py-1 text-studio-ink">{{ $superblog->domain ? 'https://'.$superblog->domain : 'Ingen webbadress än' }}</code>
                {{-- Hidden until app.js runs, so the controls only appear when switching the preview works. --}}
                <div role="group" aria-label="Förhandsvisning" hidden data-preview-devices class="inline-flex shrink-0 rounded-lg bg-studio-panel p-0.75 studio-light:bg-studio-bg">
                    <button type="button" data-preview-device="desktop" aria-pressed="true" class="rounded-md px-3.5 py-1.5 text-[13px] font-semibold text-studio-muted hover:text-studio-ink aria-pressed:bg-studio-brand aria-pressed:text-studio-on-brand studio-focus-ring">Dator</button>
                    <button type="button" data-preview-device="mobile" aria-pressed="false" class="rounded-md px-3.5 py-1.5 text-[13px] font-semibold text-studio-muted hover:text-studio-ink aria-pressed:bg-studio-brand aria-pressed:text-studio-on-brand studio-focus-ring">Mobil</button>
                </div>
            </div>
            <div data-preview-pane class="flex flex-1 flex-col overflow-auto p-3 sm:p-5">
                {{-- The empty hint lives in the builder, not in the iframe, so it can never end up on the public site. --}}
                @if ($publishedArticlesCount === 0)
                    @php
                        // One link to the next useful step. Flöden is admin-only, so editors always go to Innehåll.
                        [$emptyNextLabel, $emptyNextTab] = match (true) {
                            $canManageSettings && $rssSources->isEmpty() => ['Lägg till flöde', 'floden'],
                            $canManageSettings && $rssSources->sum('rss_items_count') === 0 => ['Hämta artiklar', 'floden'],
                            default => ['Välj artiklar att publicera', 'innehall'],
                        };
                    @endphp
                    <div class="mx-auto mb-3.5 flex w-full max-w-190 shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-[10px] border border-studio-line bg-studio-panel px-3.5 py-2.75 text-[13px] leading-[1.45]">
                        <b class="text-studio-ink">Tomt magasin</b>
                        <a href="{{ route('admin.superblogs.edit', [$superblog, 'flik' => $emptyNextTab]) }}" data-empty-magazine-next class="font-bold text-studio-brand-text studio-focus-ring">{{ $emptyNextLabel }} →</a>
                    </div>
                @endif
                {{-- Without JS the frame fills the pane unscaled. app.js sizes it per device; overflow-hidden clips the space the scaled iframe still takes up.
                     max-w-none: the iframe is drawn wider than the frame and scaled down, so the global iframe max-width must not apply. --}}
                <div data-preview-frame class="mx-auto min-h-0 w-full flex-1 overflow-hidden bg-white shadow-[0_14px_50px_var(--color-studio-preview-shadow)]">
                    {{-- A real page in an iframe, so the preview uses the public theme CSS without mixing it into the admin. It reloads with the builder on save and tab change. --}}
                    <iframe src="{{ route('admin.superblogs.preview', $superblog) }}" title="Förhandsvisning av {{ $superblog->name }}" class="block h-full w-full max-w-none origin-top-left"></iframe>
                </div>
            </div>
        </section>
    </div>
@endsection
