@extends('layouts.admin')
@use('App\Support\Theme')
{{-- Om oss, Kontakt and Integritetspolicy are articles too (App\Support\MagazinePages); a magazine has exactly one of each,
     so they cannot be duplicated or deleted, and they have no byline or customer links. --}}
@php($isPage = $article->page !== null)

@section('title', ($isCreating ? 'Skapa ny artikel' : ($article->status === 'draft' ? 'Redigera utkast' : 'Redigera artikel')).($article->title ? ' · '.$article->title : ''))

@section('content')
    @if ($article->rssItem)
        <a href="{{ route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Till Innehåll</a>
    @elseif ($isCreating)
        <a href="{{ route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Till Innehåll</a>
    @else
        <a href="{{ route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']) }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Till Innehåll</a>
    @endif
    {{-- The page's only h1. The article title below looks like the public h1 but is an input, so it is a textbox here. --}}
    <h1 class="mt-4 text-3xl font-semibold tracking-tight">{{ $isPage ? 'Redigera sida' : ($isCreating ? 'Ny manuell artikel' : ($article->status === 'draft' ? 'Redigera utkast' : 'Redigera artikel')) }}</h1>
    <p class="mt-2 text-studio-muted">{{ $superblog->name }}</p>

    @if ($errors->any())
        <div role="alert" data-article-validation-summary class="mt-6 rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-4 text-studio-bad">
            <p class="font-medium">Rätta följande:</p>
            <ul class="mt-2 list-inside list-disc">
                @foreach ($errors->getMessages() as $field => $messages)
                    @foreach ($messages as $message)
                        <li data-article-validation-error data-validation-field="{{ $field }}">{{ $message }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    @if ($documentError)
        <div class="mt-6 rounded-xl border border-studio-warn-line bg-studio-warn-bg p-5 text-sm text-studio-warn-ink" role="alert">
            {{ $documentError }} Kontakta en administratör innan du redigerar texten.
        </div>
    @endif

    <section class="mt-6 rounded-xl border border-studio-line bg-studio-panel p-5" aria-label="Artikelpublicering">
        <p class="text-sm text-studio-muted">Status: <span class="font-semibold text-studio-ink">{{ $article->status === 'published' ? 'Publicerad' : 'Utkast' }}</span></p>
        @if ($article->status === 'published' && $article->published_at)
            <p class="mt-1 text-sm text-studio-muted">Publicerad {{ $article->published_at->locale('sv')->isoFormat('D MMM YYYY, HH:mm') }}</p>
        @endif
    </section>

    @if ($article->rssItem)
        {{-- Closed by default so the editor sits near the top; open it to compare with the rewrite. --}}
        <details class="group mt-6 rounded-xl border border-studio-line bg-studio-panel p-6" aria-labelledby="original-source-heading">
            <summary class="flex cursor-pointer list-none items-center gap-2 studio-focus-ring [&::-webkit-details-marker]:hidden">
                <span aria-hidden="true" class="text-studio-muted transition-transform group-open:rotate-90">›</span>
                <h2 id="original-source-heading" class="text-lg font-semibold">Ursprungligt RSS-innehåll (skrivskyddat)</h2>
            </summary>
            <p class="mt-3 font-medium">{{ $article->rssItem->title }}</p>
            @if (in_array(strtolower((string) parse_url($article->rssItem->url, PHP_URL_SCHEME)), ['http', 'https'], true))
                <p class="mt-1 break-all text-sm"><a href="{{ $article->rssItem->url }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">{{ $article->rssItem->url }}</a></p>
            @endif
            <div class="mt-4 whitespace-pre-wrap wrap-break-word text-sm text-studio-muted">{{ $article->rssItem->content ?: $article->rssItem->summary ?: 'Det finns ingen text i det ursprungliga flödet.' }}</div>
        </details>
    @endif

    @if (in_array($article->status, ['draft', 'published'], true) && ! $documentError)
        @php($articleTheme = Theme::nameFor($superblog) ?? Theme::forTemplate($superblog->template) ?? Theme::NAMES[0])
        <form method="POST" enctype="multipart/form-data" action="{{ $isCreating ? route('admin.superblogs.articles.store', $superblog) : route('admin.superblogs.articles.update', [$superblog, $article]) }}" class="mt-6 space-y-5" data-article-editor data-editor-mode="{{ $legacyFallback ? 'legacy' : 'structured' }}" data-original-image-id="{{ $image?->getKey() ?? '' }}">
            @csrf
            @unless ($isCreating)
                @method('PUT')
            @endunless

            <input type="hidden" name="title" value="{{ old('title', $article->title) }}" data-article-title-field>
            @if ($editorDocument)
                <textarea name="document" hidden data-article-document-field>{{ json_encode($editorDocument, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</textarea>
            @else
                <textarea name="content" hidden data-article-content-field>{{ $editorHtml }}</textarea>
            @endif
            <input type="hidden" name="remove_image" value="0" data-remove-image-field>

            <div class="rounded-xl border border-studio-line bg-studio-panel p-4 sm:p-6">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-studio-line pb-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[.12em] text-studio-muted">Artikelredigerare</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full border border-studio-line px-3 py-1 text-xs text-studio-muted">{{ $isPage ? 'Sida' : ($article->source_type === 'rss' ? 'RSS-artikel' : 'Manuell artikel') }}</span>
                        @unless ($isCreating || $isPage)
                            {{-- Submits the separate form below the editor: forms cannot be nested. Copies the saved version. --}}
                            <button type="submit" form="duplicate-article" title="Skapar ett nytt utkast från den sparade versionen" class="rounded-lg border border-studio-line px-3 py-1.5 text-sm font-medium hover:border-studio-line-bright studio-focus-ring">Duplicera</button>
                            {{-- Opens the confirmation dialog below the editor; nothing is deleted without it. --}}
                            <button type="button" data-open-dialog="delete-article" aria-label="Ta bort artikeln permanent" title="Ta bort artikeln" class="inline-flex size-8.5 items-center justify-center rounded-lg border border-studio-line text-studio-bad hover:border-studio-bad/60 hover:bg-studio-bad/12 studio-focus-ring">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4" xmlns="http://www.w3.org/2000/svg"><path d="M3.5 5.5h13m-11.5 0 .7 11h8.6l.7-11M7.5 5.5V3.75h5V5.5m-4.25 3v5m3.5-5v5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>
                            </button>
                        @endunless
                    </div>
                </div>

                {{-- Sticky inside the editor card only: it follows the text while you scroll and stops at the card's end,
                     so it never covers the image or customer link sections below. --}}
                <div class="sticky top-3 z-20 mb-4 flex flex-wrap items-center gap-2 rounded-lg border border-studio-line bg-studio-bg p-2 shadow-sm" role="toolbar" aria-label="Textformatering">
                    <button type="button" data-article-command="bold" class="article-editor-tool" aria-label="Fetstil"><strong>B</strong></button>
                    <button type="button" data-article-command="italic" class="article-editor-tool" aria-label="Kursiv"><em>I</em></button>
                    {{-- One kind of link: every link in the text is a customer link, and an article may have several. --}}
                    <button type="button" data-article-insert-link class="article-editor-tool" disabled>Infoga länk</button>
                    <label class="flex items-center gap-2 rounded-lg border border-studio-line px-3 py-2 text-sm" for="article-text-size">Textstorlek
                        <select id="article-text-size" data-article-text-size class="rounded border border-studio-line bg-studio-panel px-2 py-1">
                            <option value="small">Liten</option>
                            <option value="normal" selected>Normal</option>
                            <option value="large">Stor</option>
                        </select>
                    </label>
                    <span class="mx-1 h-7 border-l border-studio-line" aria-hidden="true"></span>
                    <button type="button" data-article-add-block="paragraph" class="article-editor-tool">Stycke</button>
                    <button type="button" data-article-add-block="h2" class="article-editor-tool">Rubrik</button>
                    <button type="button" data-article-add-block="h3" class="article-editor-tool" disabled>Underrubrik</button>
                    <button type="button" data-article-add-block="bullet" class="article-editor-tool">Punktlista</button>
                    <button type="button" data-article-add-block="numbered" class="article-editor-tool">Numrerad lista</button>
                </div>

                {{-- Opened by "Infoga länk" for the selected text; the field has no name, so it is never submitted. --}}
                <div data-link-popover role="group" aria-labelledby="link-popover-heading" hidden class="mb-4 rounded-lg border border-studio-line-bright bg-studio-panel p-4 shadow-lg">
                    <p id="link-popover-heading" data-link-popover-heading class="text-sm font-semibold"></p>
                    <p class="mt-1 text-sm text-studio-muted">Länktext: <q data-link-popover-text class="break-words text-studio-ink"></q></p>
                    <label for="link-popover-url" class="mt-3 block text-sm font-medium">Webbadress</label>
                    <input id="link-popover-url" data-link-popover-url type="text" inputmode="url" maxlength="2048" autocomplete="off" aria-describedby="link-popover-error"
                           class="mt-1 h-11 w-full rounded-lg border border-studio-line bg-studio-bg px-3 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand">
                    <p id="link-popover-error" data-link-popover-error hidden role="alert" class="mt-2 text-sm text-studio-bad"></p>
                    <div class="mt-4 flex flex-wrap justify-end gap-3">
                        <button type="button" data-link-popover-cancel class="rounded-lg border border-studio-line px-3.5 py-2 text-sm font-medium hover:border-studio-line-bright studio-focus-ring">Avbryt</button>
                        <button type="button" data-link-popover-apply class="rounded-lg bg-studio-brand px-3.5 py-2 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring">Infoga länk</button>
                    </div>
                </div>

                <p data-article-link-notice class="mb-4 rounded-lg border border-studio-warn-line bg-studio-warn-bg px-3 py-2 text-sm text-studio-warn-ink" role="status" aria-live="polite" hidden></p>
                <div class="mx-auto max-w-3xl rounded-lg bg-paper p-5 font-body text-ink shadow-sm sm:p-10" data-theme="{{ $articleTheme }}" data-article-editor-preview>
                    <article>
                        <header class="pb-6">
                            <p class="text-xs uppercase tracking-[.12em] text-muted">{{ $superblog->name }}</p>
                            <div class="mt-3 flex items-start gap-2">
                                <div role="textbox" aria-label="Artikeltitel" class="min-h-12 flex-1 font-display text-4xl font-semibold tracking-tight outline-none sm:text-5xl" data-editor-title data-placeholder="Artikeltitel" contenteditable="true" aria-required="true" spellcheck="true">{{ old('title', $article->title) }}</div>
                                <span data-required-marker="title" class="mt-2 text-lg font-semibold text-studio-bad" aria-hidden="true">*</span>
                            </div>
                            <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-ink opacity-45">
                                @unless ($isPage)
                                <label for="article-author-name">Av</label>
                                <input id="article-author-name" name="author_name" type="text" maxlength="255" value="{{ old('author_name', $article->author_name ?? ($isCreating ? $superblog->editorialByline() : '')) }}" placeholder="{{ $superblog->editorialByline() }}" aria-label="Artikelns författarnamn" class="min-w-10 max-w-full field-sizing-content border-0 border-b border-transparent bg-transparent px-1 py-0.5 text-sm font-medium text-ink outline-none focus:border-primary focus:ring-0">
                                @endunless
                                <span>Skapad: {{ ($article->created_at ?? now())->locale('sv')->isoFormat('D MMM YYYY') }}</span>
                            </div>
                        </header>

                        @if ($legacyFallback && $image)
                            <figure class="mt-8" data-legacy-image-preview>
                                <img src="{{ $imageUrl }}" alt="{{ $image->alt_text ?? '' }}" class="mx-auto h-auto max-h-128 max-w-full rounded-md">
                            </figure>
                        @endif

                        @if ($legacyFallback)
                            <p class="mb-2 text-[13px] text-studio-muted" data-article-content-label>Artikeltext <span class="font-semibold text-studio-bad" aria-hidden="true">*</span></p>
                        @endif
                        <div class="article-body article-editor-body mt-8 space-y-4 leading-7" data-editor-body>
                            @if ($editorDocument)
                                {!! $editorBodyHtml !!}
                            @else
                                {!! $editorHtml !!}
                            @endif
                        </div>

                        <aside data-editor-backlinks-preview class="mt-10 rounded-md border border-line p-5" aria-labelledby="editor-sources-heading" @if (! filled($brandLink?->url)) hidden @endif>
                            <h2 id="editor-sources-heading" class="font-display text-lg font-semibold">Källor</h2>
                            <ul class="mt-3 space-y-2 text-sm">
                                <li data-editor-brand-row @if (! filled($brandLink?->url)) hidden @endif><span class="text-muted">Varumärkets webbplats:</span> <a data-editor-brand-preview href="{{ $brandLink->url ?? '' }}" rel="sponsored" class="font-medium text-primary underline underline-offset-4 hover:text-deep">{{ $brandLink->anchor_text ?? '' }}</a></li>
                            </ul>
                        </aside>
                    </article>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-studio-muted">
                    <span data-save-state role="status" aria-live="polite">Alla ändringar är sparade</span>
                    @if ($legacyFallback)
                        <span class="text-[13px]">Äldre artikel i HTML-format.</span>
                    @endif
                </div>
            </div>

            <section class="rounded-xl border border-studio-line bg-studio-panel p-5" aria-labelledby="article-image-heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="article-image-heading" class="text-sm font-semibold">Artikelbild
                        <span data-ai-image-badge @if (! $image?->ai_generated) hidden @endif class="ml-2 rounded-full bg-studio-pill px-2 py-0.5 text-xs font-medium text-studio-muted">AI-genererad bild</span>
                    </h2>
                    @php($imageButtonClasses = 'group inline-flex rounded-lg border border-studio-line bg-studio-contrast/5 px-3 py-2 text-sm font-medium hover:bg-studio-contrast/10 items-center gap-2 disabled:cursor-wait disabled:opacity-70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand')
                    <div class="flex flex-wrap gap-2">
                        {{-- A royalty-free photo first (Pexels, then Pixabay), with the AI rewrite's English search words when there are any. --}}
                        <button type="button" data-find-image data-url="{{ route('admin.superblogs.articles.find-image', $superblog) }}" data-search-query="{{ $article->image_search_query }}" class="{{ $imageButtonClasses }}">
                            <span aria-hidden="true" class="hidden size-4 animate-spin rounded-full border-2 border-current border-t-transparent group-aria-busy:inline-block motion-reduce:animate-none"></span>
                            <span data-image-button-label>{{ $image ? 'Hitta en annan fri bild' : 'Hitta fri bild' }}</span>
                        </button>
                        <button type="button" data-generate-image data-url="{{ route('admin.superblogs.articles.generate-image', $superblog) }}" class="{{ $imageButtonClasses }}">
                            {{-- Shown while app.js marks the button aria-busy. --}}
                            <span aria-hidden="true" class="hidden size-4 animate-spin rounded-full border-2 border-current border-t-transparent group-aria-busy:inline-block motion-reduce:animate-none"></span>
                            <span data-image-button-label>{{ $image ? 'Generera ny bild med AI' : 'Generera bild med AI' }}</span>
                        </button>
                    </div>
                </div>
                <input type="hidden" name="image_ai_generated" value="0" data-image-ai-generated-field>
                {{-- Filled by "Hitta fri bild" and sent with that file; app.js empties them for any other new image. --}}
                @foreach (['source_name', 'source_url', 'credit_name', 'credit_url'] as $creditField)
                    <input type="hidden" name="image_{{ $creditField }}" value="" data-image-credit-field="{{ $creditField }}">
                @endforeach
                <p data-generate-image-status aria-live="polite" class="mt-2 text-[13px] text-studio-muted" @if (! in_array($article->ai_image_status, ['queued', 'processing', 'failed'], true)) hidden @endif>
                    @if (in_array($article->ai_image_status, ['queued', 'processing'], true))
                        En bild hämtas automatiskt: en fri bild om det finns, annars en AI-bild. Ladda om sidan om en stund innan du byter bild.
                    @elseif ($article->ai_image_status === 'failed')
                        {{ $article->ai_image_error ?: 'Den automatiska bilden kunde inte skapas.' }}
                    @endif
                </p>
                {{-- The current image, so a generated or uploaded one is visible here and not only up in the text. --}}
                <figure data-image-thumbnail-wrap class="mt-4 w-full max-w-sm" @if (! $image) hidden @endif>
                    <div class="relative aspect-3/2 overflow-hidden rounded-lg border border-studio-line bg-studio-bg">
                        <img data-image-thumbnail src="{{ $image ? $imageUrl : '' }}" alt="" @if (! $image) hidden @endif class="absolute inset-0 size-full object-cover">
                        <div data-image-thumbnail-loading hidden class="absolute inset-0 grid place-items-center bg-studio-bg/85 text-sm text-studio-muted">
                            <span class="inline-flex items-center gap-2"><span aria-hidden="true" class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent motion-reduce:animate-none"></span>Skapar bild…</span>
                        </div>
                    </div>
                    <figcaption class="mt-1.5 text-[13px] text-studio-muted">
                        Visas under inledningen.
                        {{-- The credit readers see under a royalty-free photo. --}}
                        <span data-image-credit class="block" @if (! $image?->source_name) hidden @endif>{!! \App\Support\PhotoCredit::html($image) !!}</span>
                    </figcaption>
                </figure>
                @php($imageIsDecorative = old('image_decorative', $image && $image->alt_text === ''))
                <div class="mt-4 grid gap-4 sm:grid-cols-2 sm:items-start">
                    <label class="block text-sm font-medium" for="article-image">Ladda upp eller byt bild
                        <input id="article-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" data-article-image-input class="mt-2 block h-11 w-full rounded-lg border border-studio-line bg-studio-bg p-1 text-sm text-studio-ink file:mr-3 file:rounded-md file:border-0 file:bg-studio-pill file:px-3 file:py-1 file:text-sm file:font-medium file:text-studio-ink">
                    </label>
                    <label class="block text-sm font-medium" for="image-alt-text">Alternativtext <span data-image-alt-required-marker @if (! $image || $imageIsDecorative) hidden @endif class="font-semibold text-studio-bad" aria-hidden="true">*</span>
                        <input id="image-alt-text" name="image_alt_text" value="{{ old('image_alt_text', $image?->alt_text ?? '') }}" maxlength="255" data-image-alt-text class="mt-2 h-11 w-full rounded-lg border border-studio-line bg-studio-bg px-3 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand">
                        <span class="mt-1 block text-[13px] font-normal text-studio-muted">Krävs om bilden inte markeras som dekorativ.</span>
                    </label>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm text-studio-muted">
                    <input type="checkbox" name="image_decorative" value="1" @checked(old('image_decorative', $image && $image->alt_text === '')) data-image-decorative class="rounded border-studio-line text-studio-brand focus:ring-studio-brand">
                    Dekorativ bild (utan alternativtext)
                </label>
                @if ($legacyFallback)
                    <button type="button" data-remove-image @if (! $image) hidden @endif class="mt-3 rounded-lg border border-studio-line px-3 py-2 text-sm font-medium text-studio-bad hover:bg-studio-bad-bg">Ta bort bild</button>
                @endif
            </section>

            {{-- The customer links: every link placed in the text with "Infoga länk" is listed here (app.js keeps the list
                 current while editing; the server reads them from the saved text). The brand link is edited here and
                 shown under Källor. --}}
            {{-- Only for going live: a published article can be updated without them (see ensureCustomerLinksArePresent). --}}
            @php($customerLinksRequired = $article->source_type !== 'rss' && $article->status !== 'published')
            @unless ($isPage)
            <section class="rounded-xl border border-studio-line bg-studio-panel p-5" aria-labelledby="editor-backlinks-heading" @if ($customerLinksRequired) data-customer-links-required @endif>
                <h2 id="editor-backlinks-heading" class="text-sm font-semibold">Kundlänkar</h2>
                @if ($customerLinksRequired)
                    <p class="mt-1 text-sm text-studio-muted">Krävs för att publicera.</p>
                @endif
                <div class="mt-4 max-w-xl space-y-5">
                    <div>
                        <h3 class="text-sm font-medium">Länkar i texten @if ($customerLinksRequired)<span class="font-semibold text-studio-bad" aria-hidden="true">*</span>@endif <span class="font-normal text-studio-muted">(minst en)</span></h3>
                        <ul data-customer-link-list @if ($customerLinks->isEmpty()) hidden @endif class="mt-1.5 space-y-1 text-sm">
                            @foreach ($customerLinks as $customerLink)
                                <li class="wrap-break-word">”{{ $customerLink->anchor_text }}” → <span class="break-all text-studio-muted">{{ $customerLink->url }}</span></li>
                            @endforeach
                        </ul>
                        <p data-customer-link-empty @if ($customerLinks->isNotEmpty()) hidden @endif class="mt-1 text-sm text-studio-muted">Markera text och välj ”Infoga länk”.</p>
                    </div>
                    <div class="space-y-3">
                    <h3 class="text-sm font-medium">Varumärkeslänk <span class="font-normal text-studio-muted">(under Källor)</span></h3>
                    <label class="block text-sm font-medium" for="brand-url">Varumärkets webbadress <span data-required-marker="brand-url" @unless ($customerLinksRequired) hidden @endunless class="font-semibold text-studio-bad" aria-hidden="true">*</span>
                        <input id="brand-url" name="links[brand][url]" type="text" inputmode="url" maxlength="2048" value="{{ old('links.brand.url', $brandLink->url ?? '') }}" data-editor-link-url="brand" class="mt-1 h-11 w-full rounded-lg border border-studio-line bg-studio-bg px-3 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand">
                    </label>
                    <label class="block text-sm font-medium" for="brand-anchor">Varumärkets länktext <span data-required-marker="brand-anchor" @unless ($customerLinksRequired) hidden @endunless class="font-semibold text-studio-bad" aria-hidden="true">*</span>
                        <input id="brand-anchor" name="links[brand][anchor_text]" maxlength="255" value="{{ old('links.brand.anchor_text', $brandLink->anchor_text ?? '') }}" data-editor-link-anchor="brand" class="mt-1 h-11 w-full rounded-lg border border-studio-line bg-studio-bg px-3 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand">
                    </label>
                    </div>
                </div>
            </section>
            @endunless

            {{-- Search-engine title and description. The AI rewrite fills them; an empty field falls back to the title
                 and the introduction, as the placeholders show. Pages keep their own fixed metadata. --}}
            @unless ($isPage)
            <section class="rounded-xl border border-studio-line bg-studio-panel p-5" aria-labelledby="editor-seo-heading">
                <h2 id="editor-seo-heading" class="text-sm font-semibold">Sökmotorer</h2>
                <p class="mt-1 text-sm text-studio-muted">Visas i Googles sökresultat. Lämna tomt för att använda rubriken och ingressen.</p>
                <div class="mt-4 max-w-xl space-y-3">
                    <label class="block text-sm font-medium" for="meta-title">Metatitel <span class="font-normal text-studio-muted">(högst {{ \App\Models\Article::META_TITLE_MAX }} tecken)</span>
                        <input id="meta-title" name="meta_title" type="text" maxlength="{{ \App\Models\Article::META_TITLE_MAX }}" value="{{ old('meta_title', $article->meta_title) }}" placeholder="{{ $article->title }}" class="mt-1 h-11 w-full rounded-lg border border-studio-line bg-studio-bg px-3 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand">
                    </label>
                    <label class="block text-sm font-medium" for="meta-description">Metabeskrivning <span class="font-normal text-studio-muted">(högst {{ \App\Models\Article::META_DESCRIPTION_MAX }} tecken)</span>
                        <textarea id="meta-description" name="meta_description" rows="3" maxlength="{{ \App\Models\Article::META_DESCRIPTION_MAX }}" placeholder="Hämtas från ingressen" class="mt-1 w-full rounded-lg border border-studio-line bg-studio-bg px-3 py-2 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand">{{ old('meta_description', $article->meta_description) }}</textarea>
                    </label>
                    @error('meta_title')<p class="text-sm font-semibold text-studio-bad">{{ $message }}</p>@enderror
                    @error('meta_description')<p class="text-sm font-semibold text-studio-bad">{{ $message }}</p>@enderror
                </div>
            </section>
            @endunless

            <div class="sticky bottom-0 z-20 -mx-4 mt-6 flex flex-wrap justify-end gap-3 border-t border-studio-line bg-studio-bg px-4 py-3 shadow-lg sm:-mx-6 sm:px-6">
                {{-- Leaves without saving; the browser's unsaved-changes warning still asks first when there are edits. --}}
                <a href="{{ route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']) }}" data-cancel-article class="mr-auto rounded-lg px-5 py-3 text-sm font-semibold text-studio-muted hover:bg-studio-panel hover:text-studio-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Avbryt</a>
                {{-- A published article can also be saved privately: the live version stays until it is published. --}}
                <button type="submit" data-save-article class="rounded-lg border border-studio-line px-5 py-3 text-sm font-semibold text-studio-ink hover:bg-studio-panel focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">{{ $article->status === 'published' ? 'Spara ändringar' : 'Spara utkast' }}</button>
                <button type="submit" name="publish_after_save" value="1" data-save-publish-article class="rounded-lg bg-studio-brand px-5 py-3 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Spara och publicera</button>
            </div>
        </form>
        @unless ($isCreating || $isPage)
            <form id="duplicate-article" method="POST" action="{{ route('admin.superblogs.articles.duplicate', [$superblog, $article]) }}" hidden>
                @csrf
            </form>
        @endunless
    @else
        <section class="mt-6 space-y-4 rounded-xl border border-studio-line bg-studio-panel p-6" aria-label="Artikelinnehåll (skrivskyddat)">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-xl font-semibold">{{ $article->title }}</h2>
                <button type="button" data-open-dialog="delete-article" aria-label="Ta bort artikeln permanent" title="Ta bort artikeln" class="inline-flex size-8.5 shrink-0 items-center justify-center rounded-lg border border-studio-line text-studio-bad hover:border-studio-bad/60 hover:bg-studio-bad/12 studio-focus-ring">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4" xmlns="http://www.w3.org/2000/svg"><path d="M3.5 5.5h13m-11.5 0 .7 11h8.6l.7-11M7.5 5.5V3.75h5V5.5m-4.25 3v5m3.5-5v5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>
                </button>
            </div>
            <p class="text-sm text-studio-muted">/{{ $article->slug }}</p>
            <div class="whitespace-pre-wrap">{{ $article->content }}</div>
        </section>
    @endif

    @unless ($isCreating || $isPage)
        {{-- A plain form (not data-article-delete-form, which updates the list in place): after deleting, the
             controller returns to the magazine's Innehåll tab. data-leaves-editor skips the unsaved-changes warning,
             since the deletion was just confirmed. --}}
        <dialog id="delete-article" aria-labelledby="delete-article-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-studio-bad/40 bg-studio-panel p-0 text-studio-ink shadow-xl backdrop:bg-black/60">
            <div class="p-5">
                <h2 id="delete-article-heading" class="text-lg font-semibold">Ta bort artikeln permanent?</h2>
                <p class="mt-2 break-words text-sm text-studio-muted">“{{ $article->title }}” tas bort och kan inte återskapas.{{ $article->status === 'published' ? ' Den försvinner också från den publicerade sidan.' : '' }}{{ $article->source_type === 'rss' ? ' Den ursprungliga RSS-posten och RSS-källan finns kvar.' : '' }}</p>
                <form method="POST" action="{{ route('admin.superblogs.articles.destroy', [$superblog, $article, 'flik' => 'innehall']) }}" data-leaves-editor class="mt-5 flex flex-wrap items-center justify-end gap-3">
                    @csrf
                    @method('DELETE')
                    <button type="button" data-close-dialog class="rounded-lg border border-studio-line px-3.5 py-2 text-sm font-medium hover:border-studio-line-bright studio-focus-ring">Avbryt</button>
                    <button type="submit" class="rounded-lg bg-studio-bad px-3.5 py-2 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring">Ta bort permanent</button>
                </form>
            </div>
        </dialog>
    @endunless
@endsection
