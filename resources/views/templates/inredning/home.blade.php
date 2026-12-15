@use('App\Support\Theme')
@inject('articlePage', 'App\Support\ArticlePage')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as in layouts.public.
    $themeName = Theme::name($theme);
    $themeStyle = Theme::cssVariables($theme);
    $sidePadding = 'px-[clamp(16px,5vw,76px)]';
    $smallCaps = 'text-[11px] tracking-[.14em] uppercase';
    // Articles arrive newest first: the lead story, three next stories (one large, two smaller) and, since no
    // article on the page may be left out, the rest as cards after "Mest lästa".
    // Later pages (?sida=2 and on) show all their articles as cards.
    $isFirstPage = $articlePages->onFirstPage();
    $lead = $isFirstPage ? $articles->first() : null;
    $next = $isFirstPage ? $articles->slice(1, 3)->values() : collect();
    $more = $isFirstPage ? $articles->slice(4)->values() : collect();
    // Empty slots (striped areas, grey lines, hints for staff) are only drawn in the admin preview, so staff can see
    // the full layout. The live site shows only what exists, and the preview never shows fewer cards than articles.
    $showStandIns = $isPreview;
    $showLead = $lead !== null || $showStandIns;
    $showNext = $next->isNotEmpty() || $showStandIns;
    $moreSlots = $showStandIns ? max(3, $more->count()) : $more->count();
    $leadIntroduction = $lead ? $articlePage->introduction($lead) : '';
    $stripes = 'grid place-items-center bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
    $cardGrid = 'grid grid-cols-3 gap-x-[clamp(24px,4vw,58px)] gap-y-14 max-[1000px]:grid-cols-2 max-[640px]:grid-cols-1';
@endphp
<!DOCTYPE html>
{{-- Front page of a quiet interiors magazine: a centred name and lead story, the lead picture with a narrow column
     beside it, numbered stories and "Mest lästa" on a dark band. --}}
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    @include('templates.partials.head')
</head>
<body @if ($isPreview) data-admin-preview-superblog-id="{{ $superblog->getKey() }}" @endif class="bg-paper font-body leading-[1.5] text-ink antialiased">
    {{-- Left out, since there is no data for them: volume and issue numbers, a tagline, sections, photo credits,
         quotes, a newsletter, social links and reader accounts. --}}
    <div class="mx-auto flex min-h-screen w-full max-w-[1480px] flex-col border-x border-line max-[640px]:border-x-0">
        <header>
            <div class="flex flex-wrap items-center justify-center gap-x-8 gap-y-1 border-b border-ink py-2.5 {{ $smallCaps }} {{ $sidePadding }}">
                <time datetime="{{ now()->toDateString() }}">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
                @include('templates.partials.page-nav', ['class' => ''])
            </div>
            {{-- The magazine name is the page's single H1. A single word wider than the screen is broken, here and in
                 the footer, so the page never scrolls sideways. --}}
            <div class="flex min-h-[150px] items-center justify-center border-b border-ink py-6 {{ $sidePadding }}">
                <h1 class="text-center font-logo text-[clamp(52px,9vw,126px)] leading-[.85] font-normal tracking-[-.06em] text-balance wrap-anywhere"><span data-live-name>{{ $superblog->name }}</span></h1>
            </div>
            @if ($isFirstPage)
                <x-news-ticker :articles="$tickerArticles ?? collect()" :superblog="$superblog" :is-preview="$isPreview" class="{{ $sidePadding }}" />
            @endif
        </header>

        <main class="flex-1">
            @if ($isFirstPage)
                @if ($showLead)
                    {{-- The title link's ::after covers the whole story, so the picture leads to the same article. --}}
                    <article aria-label="Huvudartikel" class="group/card relative pb-6">
                        <div class="mx-auto max-w-[1000px] px-6 pt-16 pb-10 text-center max-[640px]:px-4 max-[640px]:pt-10">
                            <p class="{{ $smallCaps }} text-primary italic">Senaste artikeln</p>
                            @if ($lead)
                                <h2 class="mt-3 font-display text-[clamp(44px,7.5vw,112px)] leading-[.88] font-normal tracking-[-.05em] text-balance wrap-anywhere">
                                    <a href="{{ \App\Support\ArticlePage::url($superblog, $lead, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-8">{{ $lead->title }}</a>
                                </h2>
                                @if ($leadIntroduction !== '')
                                    <p class="mx-auto mt-7 max-w-[600px] text-[clamp(16px,1.5vw,19px)] leading-relaxed italic">{{ $leadIntroduction }}</p>
                                @endif
                            @else
                                <div class="mx-auto mt-4 h-14 w-[80%] rounded-[3px] bg-ink/14"></div>
                                <div class="mx-auto mt-3 h-14 w-[55%] rounded-[3px] bg-ink/14"></div>
                            @endif
                        </div>
                        <div class="grid grid-cols-[minmax(0,4fr)_minmax(220px,1fr)] items-end gap-7 max-[900px]:grid-cols-1 {{ $sidePadding }}">
                            <div class="aspect-[4/2.65] overflow-hidden {{ $lead ? '' : $stripes }}">
                                @if ($lead?->image)
                                    <x-article-image :article="$lead" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
                                @elseif ($lead)
                                    <x-infographic-placeholder :seed="$lead->getKey()" />
                                @else
                                    <span class="text-[11px] font-semibold tracking-[.12em] text-ink/60 uppercase">Huvudbild</span>
                                @endif
                            </div>
                            <div class="border-t border-ink pt-4 pb-2">
                                @if ($lead)
                                    <x-article-date-lines :article="$lead" class="text-[13px] text-ink/75 wrap-anywhere" />
                                    <x-preview-edit-link :article="$lead" :superblog="$superblog" :is-preview="$isPreview" class="mt-3" />
                                @else
                                    <p class="text-[11px] text-ink/60">Här visas din första artikel</p>
                                @endif
                            </div>
                        </div>
                    </article>
                @endif

                {{-- Between the lead story and the next stories, on page 1 only. --}}
                <x-ad-slot :is-preview="$isPreview" variant="framed" class="mx-[clamp(16px,5vw,76px)] mt-16" />

                @if ($showNext)
                    <section aria-labelledby="next-heading" class="grid grid-cols-[minmax(0,1.6fr)_minmax(280px,1fr)] gap-x-[clamp(40px,7vw,100px)] gap-y-14 py-24 max-[1000px]:grid-cols-1 max-[760px]:py-16 {{ $sidePadding }}">
                        <h2 id="next-heading" class="col-span-full border-b border-ink pb-3 {{ $smallCaps }}">Nya artiklar</h2>
                        @if ($next->get(0) || $showStandIns)
                            <x-inredning.story :article="$next->get(0)" :superblog="$superblog" :is-preview="$isPreview" number="01" layout="large" />
                        @endif
                        @if ($next->get(1) || $next->get(2) || $showStandIns)
                            <div class="flex flex-col gap-14">
                                @if ($next->get(1) || $showStandIns)
                                    <x-inredning.story :article="$next->get(1)" :superblog="$superblog" :is-preview="$isPreview" number="02" layout="text" />
                                @endif
                                @if ($next->get(2) || $showStandIns)
                                    <x-inredning.story :article="$next->get(2)" :superblog="$superblog" :is-preview="$isPreview" number="03" layout="image" />
                                @endif
                            </div>
                        @endif
                    </section>
                @endif

                {{-- "Mest lästa" is always there, on the dark band; while it has no articles, the live site says so in one line. --}}
                <section aria-labelledby="most-read-heading" class="bg-deep py-20 text-center text-paper max-[760px]:py-14 {{ $sidePadding }}">
                    <h2 id="most-read-heading" class="{{ $smallCaps }}">Mest lästa artiklar just nu</h2>
                    @if ($manualArticles->isNotEmpty())
                        <ol class="mx-auto mt-10 grid max-w-[900px] gap-9">
                            @foreach ($manualArticles as $article)
                                <li class="group/card relative">
                                    <span aria-hidden="true" class="font-display text-[15px] text-paper/85 italic">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="mt-1 block font-display text-[clamp(26px,3vw,40px)] leading-[1.05] tracking-[-.03em] text-balance wrap-anywhere after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $article->title }}</a>
                                    <x-article-date-lines :article="$article" class="mt-2 justify-items-center text-[12px] text-paper/85 wrap-anywhere" />
                                    <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="mt-2" />
                                </li>
                            @endforeach
                        </ol>
                    @elseif (! $showStandIns)
                        <p class="mt-6 text-sm text-paper/85">De mest lästa artiklarna visas här snart.</p>
                    @elseif ($articles->isEmpty())
                        <div class="mx-auto mt-10 grid max-w-[900px] gap-9">
                            @foreach (range(1, 5) as $rank)
                                <div>
                                    <span aria-hidden="true" class="font-display text-[15px] text-paper/60 italic">{{ str_pad((string) $rank, 2, '0', STR_PAD_LEFT) }}</span>
                                    <div class="mx-auto mt-2 h-8 w-[70%] rounded-[3px] bg-paper/20"></div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-6 text-sm text-paper/85">Manuella artiklar visas här när de publiceras.</p>
                    @endif
                </section>

                @if ($moreSlots > 0)
                    {{-- The rest simply continue after "Mest lästa", without a heading of their own on screen. A heading
                         that only screen readers get keeps their titles from reading as part of "Mest lästa". --}}
                    <section aria-labelledby="more-heading" class="pt-20 pb-24 max-[760px]:pt-14 max-[760px]:pb-16 {{ $sidePadding }}">
                        <h2 id="more-heading" class="sr-only">Fler artiklar</h2>
                        <div class="{{ $cardGrid }}">
                            @for ($slot = 0; $slot < $moreSlots; $slot++)
                                <x-inredning.story :article="$more->get($slot)" :superblog="$superblog" :is-preview="$isPreview" />
                            @endfor
                        </div>
                    </section>
                @endif
            @else
                {{-- Later pages: the older articles as cards, newest first. The magazine name stays the page's H1. --}}
                <section aria-labelledby="older-heading" class="py-16 {{ $sidePadding }}">
                    <p class="{{ $smallCaps }} text-primary italic">Sida {{ $articlePages->currentPage() }}</p>
                    <h2 id="older-heading" class="mt-2 mb-10 border-b border-ink pb-4 font-display text-[clamp(36px,4.2vw,64px)] leading-none font-normal tracking-[-.04em]">Äldre artiklar</h2>
                    <div class="{{ $cardGrid }}">
                        @foreach ($articles as $article)
                            <x-inredning.story :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($articlePages->hasPages())
                <div class="pt-6 pb-16 {{ $sidePadding }}">
                    @include('templates.partials.pagination', ['paginator' => $articlePages])
                </div>
            @endif
        </main>

        <footer class="border-t border-ink py-14 text-center {{ $sidePadding }}">
            <p class="font-logo text-[clamp(40px,6vw,80px)] leading-none font-normal tracking-[-.05em] wrap-anywhere"><span data-live-name>{{ $superblog->name }}</span></p>
            <small class="mt-5 block text-[12px] tracking-[.1em] text-ink/75 uppercase wrap-anywhere">&copy; {{ now()->year }} <span data-live-name>{{ $superblog->name }}</span></small>
            @include('templates.partials.publisher', ['magazineName' => $superblog->name, 'class' => 'mt-3 text-[12px] text-ink/75'])
        </footer>
    </div>
</body>
</html>
