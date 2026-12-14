@use('App\Support\Theme')
@inject('articlePage', 'App\Support\ArticlePage')
@php
    // $theme: a theme name or an array of overrides with a base 'name', as in layouts.public.
    $themeName = Theme::name($theme);
    $themeStyle = Theme::cssVariables($theme);
    $sidePadding = 'px-10 max-[760px]:px-4';
    $eyebrow = 'text-[11px] font-bold tracking-[.2em] uppercase';
    $sectionHeading = 'font-display text-[64px] leading-[.95] font-semibold tracking-[-.04em] max-[760px]:text-[40px]';
    // Articles arrive newest first: the cover story, three latest stories, two large stories on the dark band and,
    // since no article on the page may be left out, the rest as cards after "Mest lästa".
    // Later pages (?sida=2 and on) show all their articles as cards.
    $isFirstPage = $articlePages->onFirstPage();
    $cover = $isFirstPage ? $articles->first() : null;
    $latest = $isFirstPage ? $articles->slice(1, 3)->values() : collect();
    $large = $isFirstPage ? $articles->slice(4, 2)->values() : collect();
    $more = $isFirstPage ? $articles->slice(6)->values() : collect();
    // Empty slots (striped areas, grey lines, hints for staff) are only drawn in the admin preview, so staff can see
    // the full layout. The live site shows only what exists.
    $showStandIns = $isPreview;
    $showCover = $cover !== null || $showStandIns;
    $latestSlots = $showStandIns ? 3 : $latest->count();
    $largeSlots = $showStandIns ? 2 : $large->count();
    $moreSlots = $showStandIns ? 3 : $more->count();
    $coverIntroduction = $cover ? $articlePage->introduction($cover) : '';
    // "Mest lästa" sits beside the picture of its first article, or that article's chart when it has no picture.
    $mostReadFirst = $manualArticles->first();
    $showMostReadPicture = $mostReadFirst !== null || ($showStandIns && $articles->isEmpty());
    $darkStripes = 'grid place-items-center bg-paper/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--paper)_8%,transparent)_9px_18px)]';
    $stripes = 'grid place-items-center bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
    $cardGrid = 'grid grid-cols-3 gap-x-5 gap-y-12 max-[760px]:grid-cols-1';
@endphp
<!DOCTYPE html>
{{-- Front page of a magazine with a full-width cover story, tall story cards and a dark band of large stories. --}}
<html lang="sv" @if ($themeName) data-theme="{{ $themeName }}" @endif @if ($themeStyle) style="{{ $themeStyle }}" @endif>
<head>
    @include('templates.partials.head')
</head>
<body @if ($isPreview) data-admin-preview-superblog-id="{{ $superblog->getKey() }}" @endif class="flex min-h-screen flex-col bg-paper font-body leading-[1.45] text-ink antialiased">
    {{-- Left out, since there is no data for them: a menu, search, sections, reading times, photo credits, quotes,
         a newsletter and reader accounts. --}}
    <header class="border-b border-ink/30">
        <div class="flex min-h-10 flex-wrap items-center justify-center gap-x-8 gap-y-1 border-b border-ink/20 py-2 {{ $eyebrow }} {{ $sidePadding }}">
            <time datetime="{{ now()->toDateString() }}">{{ now()->locale('sv')->isoFormat('dddd D MMMM YYYY') }}</time>
            @include('templates.partials.page-nav', ['class' => ''])
        </div>
        {{-- The magazine name is the page's single H1. The dot is decoration, so screen readers skip it. A single word
             wider than the screen is broken, here and in the footer, so the page never scrolls sideways. --}}
        <h1 class="py-6 text-center font-logo text-[56px] leading-none font-black tracking-[-.06em] uppercase wrap-anywhere max-[760px]:text-[38px] {{ $sidePadding }}"><span data-live-name>{{ $superblog->name }}</span><span aria-hidden="true" class="text-accent">.</span></h1>
        @if ($isFirstPage)
            <x-news-ticker :articles="$tickerArticles ?? collect()" :superblog="$superblog" :is-preview="$isPreview" class="{{ $sidePadding }}" />
        @endif
    </header>

    <main class="flex-1">
        @if ($isFirstPage)
            @if ($showCover)
                {{-- The cover story over its picture. The shade is in the theme's dark color and is thickest where the
                     text sits, so the text stays readable whatever the picture. --}}
                <section aria-label="Omslagsartikel" class="group/card relative isolate flex min-h-[640px] flex-col justify-end overflow-hidden bg-deep text-paper max-[760px]:min-h-[520px]">
                    <div class="absolute inset-0 -z-10 {{ $cover ? '' : $darkStripes }}">
                        @if ($cover?->image)
                            <x-article-image :article="$cover" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
                        @elseif ($cover)
                            <x-infographic-placeholder :seed="$cover->getKey()" />
                        @else
                            <span class="text-[11px] font-semibold tracking-[.12em] text-paper/80 uppercase">Omslagsbild</span>
                        @endif
                    </div>
                    <div aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-deep from-30% via-deep/85 to-deep/25"></div>
                    <div class="max-w-[960px] py-12 {{ $sidePadding }}">
                        <p class="flex items-center gap-3 {{ $eyebrow }}"><span aria-hidden="true" class="size-2 rounded-full bg-accent"></span>Senaste artikeln</p>
                        @if ($cover)
                            <h2 class="mt-5 font-display text-[clamp(44px,7vw,104px)] leading-[.9] font-semibold tracking-[-.05em] text-balance wrap-anywhere">
                                <a href="{{ \App\Support\ArticlePage::url($superblog, $cover, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-8">{{ $cover->title }}</a>
                            </h2>
                            <div class="mt-8 flex flex-wrap items-end justify-between gap-x-10 gap-y-4 border-t border-paper/40 pt-5">
                                @if ($coverIntroduction !== '')
                                    <p class="line-clamp-4 max-w-xl text-[17px] leading-relaxed text-paper">{{ $coverIntroduction }}</p>
                                @endif
                                <x-article-date-lines :article="$cover" class="text-xs text-paper wrap-anywhere" />
                            </div>
                            <x-preview-edit-link :article="$cover" :superblog="$superblog" :is-preview="$isPreview" class="mt-4" />
                        @else
                            <div class="mt-5 h-16 w-[80%] rounded-[3px] bg-paper/20"></div>
                            <div class="mt-3 h-16 w-[50%] rounded-[3px] bg-paper/20"></div>
                            <p class="mt-8 border-t border-paper/40 pt-5 text-[11px] text-paper/80">Här visas din första artikel</p>
                        @endif
                    </div>
                </section>
            @endif

            @if ($latestSlots > 0)
                <section aria-labelledby="latest-heading" class="py-24 max-[760px]:py-16 {{ $sidePadding }}">
                    <h2 id="latest-heading" class="mb-10 border-b border-ink pb-5 {{ $sectionHeading }}">Senaste</h2>
                    {{-- The middle card sits lower than the other two on wide screens. --}}
                    <div class="{{ $cardGrid }}">
                        @for ($slot = 0; $slot < $latestSlots; $slot++)
                            <x-aventyr.card :article="$latest->get($slot)" :superblog="$superblog" :is-preview="$isPreview"
                                            :number="str_pad((string) ($slot + 1), 2, '0', STR_PAD_LEFT)" :class="$slot === 1 ? 'min-[761px]:mt-20' : null" />
                        @endfor
                    </div>
                </section>
            @endif

            {{-- Between the latest stories and the dark band, on page 1 only. --}}
            <x-ad-slot :is-preview="$isPreview" variant="framed" />

            @if ($largeSlots > 0)
                <section aria-labelledby="large-heading" class="bg-deep py-24 text-paper max-[760px]:py-16 {{ $sidePadding }}">
                    <div class="mb-12 border-b border-paper/30 pb-6">
                        <h2 id="large-heading" class="{{ $sectionHeading }}">Mer att läsa</h2>
                    </div>
                    <div class="grid grid-cols-2 gap-5 max-[760px]:grid-cols-1">
                        @for ($slot = 0; $slot < $largeSlots; $slot++)
                            @php($story = $large->get($slot))
                            {{-- The second card sits lower on wide screens. Its title sits on a shade in the theme's dark color. --}}
                            <article @class(['group/card relative isolate flex aspect-[4/3] flex-col justify-end overflow-hidden max-[760px]:aspect-[4/5]', 'min-[761px]:mt-24' => $slot === 1])>
                                <div class="absolute inset-0 -z-10 {{ $story ? '' : $darkStripes }}">
                                    @if ($story?->image)
                                        <x-article-image :article="$story" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover transition duration-700 group-hover/card:scale-105 motion-reduce:transition-none motion-reduce:group-hover/card:scale-100" />
                                    @elseif ($story)
                                        <x-infographic-placeholder :seed="$story->getKey()" />
                                    @else
                                        <span class="text-[11px] font-semibold tracking-[.12em] text-paper/80 uppercase">Bild</span>
                                    @endif
                                </div>
                                <div aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-t from-deep from-25% via-deep/80 to-deep/10"></div>
                                <div class="p-8 max-[760px]:p-6">
                                    @if ($story)
                                        <h3 class="font-display text-[44px] leading-[1] font-semibold tracking-[-.04em] text-balance max-[760px]:text-[32px]">
                                            <a href="{{ \App\Support\ArticlePage::url($superblog, $story, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $story->title }}</a>
                                        </h3>
                                        <x-article-date-lines :article="$story" class="mt-4 text-xs text-paper wrap-anywhere" />
                                        <x-preview-edit-link :article="$story" :superblog="$superblog" :is-preview="$isPreview" class="mt-3" />
                                    @else
                                        <div class="h-10 w-[85%] rounded-[3px] bg-paper/20"></div>
                                        <div class="mt-2 h-10 w-[55%] rounded-[3px] bg-paper/20"></div>
                                        <span class="mt-4 block text-[11px] text-paper/80">Tid · Författare</span>
                                    @endif
                                </div>
                            </article>
                        @endfor
                    </div>
                </section>
            @endif

            {{-- "Mest lästa" is always there; while it has no articles, the live site says so in one line. --}}
            <section aria-labelledby="most-read-heading" @class(['grid', 'grid-cols-2 max-[1000px]:grid-cols-1' => $showMostReadPicture])>
                @if ($mostReadFirst)
                    {{-- The picture of the first article in the list links to that article, like its title. The caption
                         sits on a solid paper-colored box, so it is readable on any picture under every theme. The
                         number is for the eye only; screen readers get the picture's alt text and the title. --}}
                    <a href="{{ \App\Support\ArticlePage::url($superblog, $mostReadFirst, $isPreview) }}"
                       class="group/picture relative isolate flex min-h-[560px] items-end overflow-hidden focus-visible:outline-3 focus-visible:-outline-offset-4 focus-visible:outline-primary max-[1000px]:min-h-[320px]">
                        <div class="absolute inset-0 -z-10">
                            @if ($mostReadFirst->image)
                                <x-article-image :article="$mostReadFirst" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
                            @else
                                <x-infographic-placeholder :seed="$mostReadFirst->getKey()" />
                            @endif
                        </div>
                        <div class="m-6 flex max-w-[calc(100%-3rem)] items-baseline gap-3 bg-paper px-4 py-3 text-ink max-[760px]:m-4 max-[760px]:max-w-[calc(100%-2rem)]">
                            <span aria-hidden="true" class="text-[11px] font-bold text-primary">01</span>
                            <span class="min-w-0 font-display text-[18px] leading-snug font-semibold wrap-anywhere group-hover/picture:underline underline-offset-4">{{ $mostReadFirst->title }}</span>
                        </div>
                    </a>
                @elseif ($showMostReadPicture)
                    {{-- Admin preview of an empty magazine: no article to link to yet. --}}
                    <div class="min-h-[560px] max-[1000px]:min-h-[320px] {{ $stripes }}">
                        <span class="text-[11px] font-semibold tracking-[.12em] text-ink/60 uppercase">Bild</span>
                    </div>
                @endif
                <div class="flex flex-col justify-center py-20 max-[760px]:py-14 {{ $sidePadding }}">
                    <h2 id="most-read-heading" class="{{ $sectionHeading }}">Mest lästa artiklar just nu</h2>
                    @if ($manualArticles->isNotEmpty())
                        <ol class="mt-10 border-t border-ink">
                            @foreach ($manualArticles as $article)
                                <li class="group/card relative grid grid-cols-[38px_1fr] items-baseline gap-3 border-b border-ink/30 py-5">
                                    <span aria-hidden="true" class="text-[11px] font-bold">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <div>
                                        <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="font-display text-[24px] leading-tight font-semibold after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $article->title }}</a>
                                        <x-article-date-lines :article="$article" class="mt-1.5 text-[11px] text-ink/75 wrap-anywhere" />
                                        <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="mt-2" />
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @elseif (! $showStandIns)
                        <p class="mt-6 text-sm text-ink/75">De mest lästa artiklarna visas här snart.</p>
                    @elseif ($articles->isEmpty())
                        <div class="mt-10 border-t border-ink">
                            @foreach (range(1, 5) as $rank)
                                <div class="grid grid-cols-[38px_1fr] items-center gap-3 border-b border-ink/30 py-5">
                                    <span aria-hidden="true" class="text-[11px] font-bold opacity-50">{{ str_pad((string) $rank, 2, '0', STR_PAD_LEFT) }}</span>
                                    <div>
                                        <div class="h-5 w-[80%] rounded-[3px] bg-ink/14"></div>
                                        <div class="mt-2 h-3 w-[40%] rounded-[3px] bg-ink/14"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="mt-6 text-sm text-ink/75">Manuella artiklar visas här när de publiceras.</p>
                    @endif
                </div>
            </section>

            @if ($moreSlots > 0)
                {{-- The rest simply continue after "Mest lästa", without a heading of their own on screen. A heading
                     that only screen readers get keeps their titles from reading as part of "Mest lästa". --}}
                <section aria-labelledby="more-heading" class="pt-4 pb-20 max-[760px]:pb-14 {{ $sidePadding }}">
                    <h2 id="more-heading" class="sr-only">Fler artiklar</h2>
                    <div class="{{ $cardGrid }}">
                        @for ($slot = 0; $slot < $moreSlots; $slot++)
                            <x-aventyr.card :article="$more->get($slot)" :superblog="$superblog" :is-preview="$isPreview" />
                        @endfor
                    </div>
                </section>
            @endif
        @else
            {{-- Later pages: the older articles as cards, newest first. The magazine name stays the page's H1. --}}
            <section aria-labelledby="older-heading" class="py-16 {{ $sidePadding }}">
                <div class="mb-10 border-b border-ink pb-5">
                    <p class="{{ $eyebrow }} text-primary">Sida {{ $articlePages->currentPage() }}</p>
                    <h2 id="older-heading" class="mt-2 {{ $sectionHeading }}">Äldre artiklar</h2>
                </div>
                <div class="{{ $cardGrid }}">
                    @foreach ($articles as $article)
                        <x-aventyr.card :article="$article" :superblog="$superblog" :is-preview="$isPreview" />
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

    <footer class="bg-deep text-paper">
        <div class="grid gap-3 pt-16 pb-10 {{ $sidePadding }}">
            <p class="font-logo text-[56px] leading-none font-black tracking-[-.06em] uppercase wrap-anywhere max-[760px]:text-[38px]"><span data-live-name>{{ $superblog->name }}</span><span aria-hidden="true" class="text-accent">.</span></p>
            <small class="border-t border-paper/25 pt-6 text-[11px] font-bold tracking-[.18em] text-paper/85 uppercase wrap-anywhere">&copy; {{ now()->year }} <span data-live-name>{{ $superblog->name }}</span></small>
            @include('templates.partials.publisher', ['magazineName' => $superblog->name, 'class' => 'text-[12px] text-paper/85'])
        </div>
    </footer>
</body>
</html>
