@use('App\Support\Theme')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as in layouts.public.
    $themeName = Theme::name($theme);
    $themeStyle = Theme::cssVariables($theme);
    // Articles arrive newest first and fill the page in reading order: the lead story, two news items on the left
    // and the rows of four. A slot without an article keeps its stand-in in the admin preview. The "Mest lästa" list on the right has
    // its own articles ($manualArticles), as on the Modern front page.
    $lead = $articles->first();
    $news = $articles->slice(1, 2)->values();
    // From the fourth article on, rows of four. The first row always has four slots; later rows only hold the
    // articles that do not fit, without stand-ins, so no selected article is ever left off the page.
    // Later pages (?sida=2 and on) have no lead, news or "Mest lästa": all their articles go into the rows.
    $isFirstPage = $articlePages->onFirstPage();
    $rows = ($isFirstPage ? $articles->slice(3) : $articles)->values()->chunk(4)->map->values()->whenEmpty(fn ($rows) => $rows->push(collect()));
    // Stand-ins for empty slots: striped picture areas and grey text lines, so no titles or texts are ever made up.
    // There are no article pictures yet either, so the plates stay striped next to real headlines.
    $stripes = 'grid place-items-center border-[1.5px] border-dashed border-ink/30 bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
    $stripeLabel = 'text-[11px] font-semibold tracking-[.12em] text-ink/50 uppercase';
    $textLine = 'h-[11px] rounded-[3px] bg-ink/14';
    $headLine = 'h-[26px] rounded-[3px] bg-ink/14';
    $byline = 'font-caps text-[11px] tracking-[.12em] text-muted uppercase';
    // Stand-ins and hints for staff are only drawn in the admin preview, so staff can see the full layout. The live
    // site shows only what exists, and the top row drops the columns that would be empty.
    $showStandIns = $isPreview ?? false;
    $showNews = $news->isNotEmpty() || $showStandIns;
    $showLead = $lead !== null || $showStandIns;
    // "Mest lästa" is always there; while it has no articles, the live site says so in one line.
    $showMostRead = true;
    $topColumns = match (true) {
        ! $showLead => 'grid-cols-1',
        $showNews && $showMostRead => 'grid-cols-[1fr_2.3fr_1fr] @max-[1000px]:grid-cols-2',
        $showNews => 'grid-cols-[1fr_2.3fr] @max-[1000px]:grid-cols-1',
        $showMostRead => 'grid-cols-[2.3fr_1fr] @max-[1000px]:grid-cols-1',
        default => 'grid-cols-1',
    };
    $hasRows = $rows->first()->isNotEmpty() || $showStandIns;
@endphp
<!DOCTYPE html>
{{-- Front page of a newspaper-style magazine: a centred sheet of paper on a desk-coloured background. --}}
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    @include('templates.partials.head')
</head>
<body @if ($isPreview ?? false) data-admin-preview-superblog-id="{{ $superblog->getKey() }}" @endif class="min-h-screen bg-desk px-5 pt-[22px] pb-[60px] font-body text-ink antialiased max-[640px]:p-0">
    {{-- Left out for now, since there is no data for them: weather and price boxes, volume number and founding
         year, tagline, section menu, small ads and publisher details. --}}
    {{-- Two kinds of breakpoints. The sheet cannot measure itself, so its own spacing and the desk around it follow
         the screen width; on phones the sheet is as wide as the screen, so both agree there. Everything inside
         follows the width of the sheet, at 1000 and 640 px. --}}
    <div class="classic-paper @container mx-auto max-w-[1280px] border px-[clamp(16px,3vw,38px)] pt-[26px] pb-[34px] max-[640px]:px-3.5 max-[640px]:pt-4 max-[640px]:pb-[26px]">
        <header>
            {{-- The name is the page's single H1 until articles exist, as on the Modern front page. A name too long for
                 one line goes onto more lines of even length, and a single word wider than the sheet is broken, so the
                 page never scrolls sideways. --}}
            <h1 class="px-2 pt-1 pb-2 text-center font-logo text-[clamp(46px,8.2cqw,112px)] leading-none font-normal tracking-[-.01em] text-balance wrap-anywhere @max-[640px]:text-[clamp(44px,15cqw,64px)]"><span data-live-name>{{ $superblog->name }}</span></h1>
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 border-t-4 border-b border-double border-line px-1 py-1.5 font-caps text-xs tracking-[.14em] uppercase @max-[640px]:justify-center @max-[640px]:text-[10px]">
                <time datetime="{{ now()->toDateString() }}">{{ now()->locale('sv')->isoFormat('dddd[en den] D MMMM YYYY') }}</time>
                @include('templates.partials.page-nav', ['class' => ''])
                <x-site-account-links variant="classic" />
            </div>
            @if ($isFirstPage)
                <x-news-ticker :articles="$tickerArticles ?? collect()" :superblog="$superblog" :is-preview="$isPreview ?? false" variant="classic" class="px-1" />
            @endif
        </header>

        <main>
            @if ($isFirstPage && ($showLead || $showMostRead))
            {{-- Narrower sheets put the lead story first: across the full width with the two side columns below it,
                 and on phones one column under the other. --}}
            <div class="grid {{ $topColumns }} pt-[18px] pb-2 @max-[640px]:flex @max-[640px]:flex-col">
                @if ($showNews)
                <section aria-labelledby="news-heading" @class(['min-w-0 pr-5 @max-[640px]:mb-3.5 @max-[640px]:border-r-0 @max-[640px]:pr-0', '@max-[1000px]:border-r @max-[1000px]:border-line' => $showMostRead, '@max-[1000px]:pr-0' => ! $showMostRead])>
                    <x-classic.ornament id="news-heading">Dagens nyheter</x-classic.ornament>
                    @foreach (range(0, 1) as $slot)
                        @php($story = $news->get($slot))
                        @continue(! $story && ! $showStandIns)
                        <article class="group/card relative mb-3.5 border-b border-line pb-3.5 last:border-b-0">
                            @if ($story)
                                @if ($story->image)
                                    <div class="classic-plate mb-2.5 aspect-[16/9] overflow-hidden">
                                        <x-article-image :article="$story" :superblog="$superblog" :is-preview="$isPreview ?? false" class="size-full object-cover" />
                                    </div>
                                @endif
                                <h3 class="mb-1.5 font-display text-[21px] leading-[1.12] font-bold text-balance">
                                    <a href="{{ \App\Support\ArticlePage::url($superblog, $story, $isPreview ?? false) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:text-primary">{{ $story->title }}</a>
                                </h3>
                                <x-classic.date :article="$story" :class="$byline" />
                                <x-preview-edit-link :article="$story" :superblog="$superblog" :is-preview="$isPreview ?? false" class="mt-1.5" />
                            @else
                                <div class="my-[7px] w-[92%] {{ $textLine }}"></div>
                                <div class="my-[7px] w-[70%] {{ $textLine }}"></div>
                                <div class="my-[7px] w-[48%] {{ $textLine }}"></div>
                                <p class="opacity-45 {{ $byline }}">Av redaktionen</p>
                            @endif
                        </article>
                    @endforeach
                </section>
                @endif

                @if ($showLead)
                {{-- The magazine name stays the page's single H1, as on the Modern front page, so the lead story is an H2. --}}
                <section aria-label="Huvudartikel" @class(['group/card relative min-w-0 border-line @max-[1000px]:order-first @max-[1000px]:col-span-full @max-[1000px]:mb-3.5 @max-[1000px]:border-x-0 @max-[1000px]:border-b @max-[1000px]:px-0 @max-[1000px]:pb-3.5 @max-[640px]:border-b-0 @max-[640px]:pb-0', 'border-l pl-5' => $showNews, 'border-r pr-5' => $showMostRead])>
                    @if ($lead)
                        <h2 class="mt-1 text-center font-display text-[clamp(34px,4.4cqw,62px)] leading-[1.02] font-black tracking-[-.01em] text-balance @max-[640px]:text-[34px]">
                            <a href="{{ \App\Support\ArticlePage::url($superblog, $lead, $isPreview ?? false) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:text-primary">{{ $lead->title }}</a>
                        </h2>
                        <div class="mt-2 mb-3.5 border-y border-line py-[5px] text-center {{ $byline }}"><x-classic.date :article="$lead" /></div>
                        <x-preview-edit-link :article="$lead" :superblog="$superblog" :is-preview="$isPreview ?? false" class="mx-auto mb-3.5 flex" />
                    @else
                        <div class="my-2.5 {{ $headLine }}"></div>
                        <div class="mx-auto my-2 w-[70%] {{ $headLine }}"></div>
                        <p class="mt-2 mb-3.5 border-y border-line py-[5px] text-center {{ $byline }}">Här visas din första artikel</p>
                    @endif
                    <div class="classic-plate mb-3">
                        <div class="aspect-[16/9] {{ $lead ? '' : $stripes }}">
                            @if ($lead?->image)
                                <x-article-image :article="$lead" :superblog="$superblog" :is-preview="$isPreview ?? false" class="size-full object-cover" />
                            @elseif ($lead)
                                <x-infographic-placeholder :seed="$lead->getKey()" />
                            @else
                                <span class="{{ $stripeLabel }}">Huvudbild</span>
                            @endif
                        </div>
                    </div>
                    {{-- Stand-in body text only while there is no lead story. A real one shows no body on the front page. --}}
                    @unless ($lead)
                        <div class="my-[7px] w-[92%] {{ $textLine }}"></div>
                        <div class="my-[7px] w-[70%] {{ $textLine }}"></div>
                        <div class="my-[7px] w-[48%] {{ $textLine }}"></div>
                        <div class="my-[7px] w-[26%] {{ $textLine }}"></div>
                    @endunless
                </section>
                @endif

                {{-- The same rule as the Modern front page: the newest published manual articles. Stand-ins (preview only)
                     while the magazine has no articles at all; with articles but no manual ones, a short note says why the
                     list is empty. The list itself is numbered for screen readers, so the printed numbers are skipped. --}}
                @if ($showMostRead)
                <section aria-labelledby="most-read-heading" @class(['min-w-0 @max-[640px]:mb-3.5 @max-[640px]:pl-0', 'pl-5' => $showLead])>
                    <x-classic.ornament id="most-read-heading">Mest lästa</x-classic.ornament>
                    @if ($manualArticles->isEmpty() && ! $showStandIns)
                        <p class="mb-3.5 border-b border-dotted border-line py-[7px] text-sm leading-[1.3] text-muted">De mest lästa artiklarna visas här snart.</p>
                    @elseif ($manualArticles->isNotEmpty() || $articles->isEmpty())
                        <ol class="mb-3.5">
                            @forelse ($manualArticles as $article)
                                <li class="group/card relative grid grid-cols-[22px_1fr] items-center gap-2 border-b border-dotted border-line py-[7px] text-sm leading-[1.3]">
                                    <span aria-hidden="true" class="font-display text-[22px] leading-none font-medium text-primary">{{ $loop->iteration }}</span>
                                    <div class="min-w-0">
                                        <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview ?? false) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline">{{ $article->title }}</a>
                                        <x-classic.date :article="$article" :class="$byline" />
                                        <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview ?? false" class="mt-1" />
                                    </div>
                                </li>
                            @empty
                                @foreach (range(1, 5) as $rank)
                                    <li class="grid grid-cols-[22px_1fr] items-center gap-2 border-b border-dotted border-line py-[7px] text-sm leading-[1.3]">
                                        <span aria-hidden="true" class="font-display text-[22px] leading-none font-medium text-primary opacity-40">{{ $rank }}</span>
                                        <div>
                                            <div class="my-[3px] w-[92%] {{ $textLine }}"></div>
                                            <div class="my-[3px] w-[70%] {{ $textLine }}"></div>
                                        </div>
                                    </li>
                                @endforeach
                            @endforelse
                        </ol>
                    @else
                        <p class="mb-3.5 border-b border-dotted border-line py-[7px] text-sm leading-[1.3] text-muted">Manuella artiklar visas här när de publiceras.</p>
                    @endif
                </section>
                @endif
            </div>
            @endif

            {{-- Between the top stories and the rows, on page 1 only. --}}
            @if ($isFirstPage)
                <x-ad-slot :is-preview="$isPreview ?? false" variant="classic" class="mt-[18px]" />
            @endif

            @if ($hasRows)
            <section aria-labelledby="more-heading" class="mt-[18px] border-t-4 border-double border-line pt-3">
                <x-classic.ornament id="more-heading">{{ $isFirstPage ? 'Ur dagens tidning' : 'Äldre artiklar · Sida '.$articlePages->currentPage() }}</x-classic.ornament>
                {{-- Four in a row, two by two on narrower sheets (the third one then starts a new row without a rule
                     on its left), and one under the other on phones with a rule below each. Every set of four is laid
                     out on its own, so the first and third in each set get those same rules. --}}
                @foreach ($rows as $index => $row)
                    <div class="grid grid-cols-4 @max-[1000px]:grid-cols-2 @max-[1000px]:gap-y-4 @max-[640px]:grid-cols-1 {{ $index > 0 ? 'mt-4' : '' }}">
                        @foreach ($index === 0 && $isFirstPage && $showStandIns ? range(0, 3) : $row->keys() as $slot)
                            @php($story = $row->get($slot))
                            <article class="group/card relative min-w-0 border-l border-line px-4 first:border-l-0 first:pl-0 last:pr-0 @max-[1000px]:nth-3:border-l-0 @max-[1000px]:nth-3:pl-0 @max-[640px]:border-b @max-[640px]:border-l-0 @max-[640px]:px-0 @max-[640px]:pb-3">
                                <div class="classic-plate mb-3">
                                    <div class="aspect-[16/9] {{ $story ? '' : $stripes }}">
                                        @if ($story?->image)
                                            <x-article-image :article="$story" :superblog="$superblog" :is-preview="$isPreview ?? false" class="size-full object-cover" />
                                        @elseif ($story)
                                            <x-infographic-placeholder :seed="$story->getKey()" />
                                        @else
                                            <span class="{{ $stripeLabel }}">Bild</span>
                                        @endif
                                    </div>
                                </div>
                                @if ($story)
                                    <h3 class="mb-1.5 font-display text-[19px] leading-[1.12] font-bold text-balance">
                                        <a href="{{ \App\Support\ArticlePage::url($superblog, $story, $isPreview ?? false) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:text-primary">{{ $story->title }}</a>
                                    </h3>
                                    <x-classic.date :article="$story" :class="$byline" />
                                    <x-preview-edit-link :article="$story" :superblog="$superblog" :is-preview="$isPreview ?? false" class="mt-1.5" />
                                @else
                                    <div class="my-[7px] w-[92%] {{ $textLine }}"></div>
                                    <div class="my-[7px] w-[70%] {{ $textLine }}"></div>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endforeach
            </section>
            @endif

            @if ($articlePages->hasPages())
                <div class="mt-[22px]">
                    @include('templates.partials.pagination', ['paginator' => $articlePages])
                </div>
            @endif
        </main>

        <footer class="mt-[22px] border-t-4 border-double border-line pt-2.5">
            <x-classic.ornament decorative>❖ ❖ ❖</x-classic.ornament>
            <p class="mt-3.5 text-center font-caps text-xs tracking-[.16em] text-muted uppercase wrap-anywhere">&copy; {{ now()->year }} <span data-live-name>{{ $superblog->name }}</span></p>
            @include('templates.partials.publisher', ['magazineName' => $superblog->name, 'class' => 'mt-2 text-center font-body text-xs text-muted'])
        </footer>
    </div>
</body>
</html>
