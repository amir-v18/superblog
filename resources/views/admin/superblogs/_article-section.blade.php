<section id="{{ $group['key'] }}-articles-section" data-article-section="{{ $group['key'] }}" data-page-name="{{ $group['key'] === 'manual' ? 'manual_page' : 'rss_page' }}" data-current-page="{{ $group['articles']->currentPage() }}" aria-labelledby="{{ $group['key'] }}-articles-heading" class="mt-6">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <h3 id="{{ $group['key'] }}-articles-heading" class="mr-auto text-sm font-semibold">{{ $group['label'] }}</h3>
        @if ($group['articles']->isNotEmpty())
            {{-- Shown by app.js; they change only the boxes on this page and count as unsaved changes. --}}
            <div hidden data-selection-bulk class="flex items-center gap-1">
                <button type="button" data-selection-bulk-action="check" class="rounded-md px-2 py-1 text-[13px] font-semibold text-studio-brand-text hover:bg-studio-brand/10 studio-focus-ring">Markera alla klara</button>
                <button type="button" data-selection-bulk-action="uncheck" class="rounded-md px-2 py-1 text-[13px] font-semibold text-studio-muted hover:bg-studio-contrast/7 hover:text-studio-ink studio-focus-ring">Avmarkera alla</button>
            </div>
        @endif
    </div>

    @if ($group['articles']->isEmpty())
        <p class="mt-3 rounded-lg border border-dashed border-studio-line p-4 text-sm text-studio-muted">
            @if ($group['key'] === 'manual')
                Inga manuella artiklar ännu.
            @else
                Inga RSS-artiklar ännu. De visas här när RSS-flöden har hämtats.
            @endif
        </p>
    @else
        @php
            // Both sections post to the one selection form in edit.blade.php, so saving keeps the other section's checks.
            $selectionFormId = 'article-selection-form';
            $manualPage = request()->query('manual_page', 1);
            $rssPage = request()->query('rss_page', 1);
        @endphp

        <ul class="mt-3 flex flex-col gap-2.5">
            @foreach ($group['articles'] as $article)
                <li class="rounded-lg border border-studio-line bg-studio-panel p-3">
                    <input form="{{ $selectionFormId }}" type="hidden" name="visible_article_ids[]" value="{{ $article->id }}">
                    {{-- Checkbox, then title and status, then delete last: the title alone names the checkbox, and the
                         first tab stop in a row is the selection, not the permanent delete. --}}
                    <div class="flex items-start gap-3">
                        @php($aiBlocked = $article->source_type === 'rss' && in_array($article->ai_status, ['queued', 'processing', 'failed'], true))
                        <input form="{{ $selectionFormId }}" type="checkbox" name="selected_article_ids[]" value="{{ $article->id }}" @checked($article->is_selected_for_publication) @disabled($aiBlocked) aria-labelledby="article-title-{{ $article->id }}" class="mt-1 size-4 shrink-0 accent-studio-brand disabled:cursor-not-allowed disabled:opacity-50">
                        <div class="min-w-0 flex-1">
                            <a id="article-title-{{ $article->id }}" href="{{ route('admin.superblogs.articles.edit', [$superblog, $article]) }}" class="wrap-break-word font-medium underline decoration-studio-line underline-offset-4 hover:decoration-current">{{ $article->title }}</a>
                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-studio-muted">
                                <span>{{ $article->source_type === 'rss' ? 'RSS' : 'Manuell' }}</span>
                                @if ($article->status === 'published')
                                    <span class="inline-flex items-center gap-1.5 font-medium text-studio-ok"><span aria-hidden="true" class="text-sm">✓</span>Publicerad</span>
                                @elseif (in_array($article->ai_status, ['queued', 'processing', 'ready', 'failed'], true))
                                    {{-- No live region per row: app.js announces status changes once, in the section's summary region. --}}
                                    <div data-ai-status-container data-article-id="{{ $article->id }}" data-ai-status="{{ $article->ai_status }}" class="flex min-w-0 flex-wrap items-center gap-2">
                                        <span data-ai-state="queued" @if ($article->ai_status !== 'queued') hidden @endif class="inline-flex items-center gap-1.5 text-studio-pending">
                                            <span aria-hidden="true" class="size-2 rounded-full bg-current animate-pulse"></span>AI väntar
                                        </span>
                                        <span data-ai-state="processing" @if ($article->ai_status !== 'processing') hidden @endif class="inline-flex items-center gap-1.5 text-studio-brand-text">
                                            <span aria-hidden="true" class="inline-block size-3 animate-spin rounded-full border-2 border-current border-r-transparent"></span>AI skriver om artikeln…
                                        </span>
                                        <span data-ai-state="ready" @if ($article->ai_status !== 'ready') hidden @endif class="inline-flex items-center gap-1.5 font-medium text-studio-ok">
                                            <span aria-hidden="true" class="text-sm">✓</span>AI redo för granskning
                                        </span>
                                        <span data-ai-state="failed" @if ($article->ai_status !== 'failed') hidden @endif class="inline-flex items-center gap-1.5 font-medium text-studio-bad">
                                            <span aria-hidden="true" class="text-sm">!</span>AI-omskrivningen misslyckades
                                        </span>
                                        <div data-ai-state="processing" @if ($article->ai_status !== 'processing') hidden @endif role="progressbar" aria-label="AI skriver om artikeln" aria-valuetext="Bearbetning pågår" class="ai-status-progress h-1.5 w-32 overflow-hidden rounded-full bg-studio-line">
                                            <span class="ai-status-indeterminate-bar block h-full w-2/5 rounded-full bg-studio-brand"></span>
                                        </div>
                                        <p data-ai-error @if ($article->ai_status !== 'failed') hidden @endif class="basis-full text-studio-bad">{{ $article->ai_error ?: 'Försök igen eller kontakta en admin.' }}</p>
                                        <form data-ai-retry-form method="POST" action="{{ route('admin.superblogs.articles.retry-ai', [$superblog, $article]) }}" @if ($article->ai_status !== 'failed') hidden @endif>
                                            @csrf
                                            <button type="submit" class="rounded-md border border-studio-line px-2.5 py-1 text-xs font-semibold text-studio-ink hover:border-studio-line-bright studio-focus-ring">Försök igen</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <button type="button" data-open-dialog="delete-article-{{ $article->id }}" aria-label="Ta bort {{ $article->title }} permanent" class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-studio-bad hover:bg-studio-bad/12 studio-focus-ring">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4" xmlns="http://www.w3.org/2000/svg"><path d="M3.5 5.5h13m-11.5 0 .7 11h8.6l.7-11M7.5 5.5V3.75h5V5.5m-4.25 3v5m3.5-5v5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>
                        </button>
                    </div>

                    <dialog id="delete-article-{{ $article->id }}" aria-labelledby="delete-article-heading-{{ $article->id }}" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-studio-bad/40 bg-studio-panel p-0 text-studio-ink shadow-xl backdrop:bg-black/60">
                        <div class="p-5">
                            <h4 id="delete-article-heading-{{ $article->id }}" class="text-lg font-semibold">Ta bort artikeln permanent?</h4>
                            <p class="mt-2 break-words text-sm text-studio-muted">“{{ $article->title }}” tas bort och kan inte återskapas. {{ $article->source_type === 'rss' ? 'Den ursprungliga RSS-posten och RSS-källan finns kvar.' : '' }}</p>
                            <form method="POST" action="{{ route('admin.superblogs.articles.destroy', [$superblog, $article, 'flik' => 'innehall', 'manual_page' => $manualPage, 'rss_page' => $rssPage]) }}" data-article-delete-form class="mt-5 flex flex-wrap items-center justify-end gap-3">
                                @csrf
                                @method('DELETE')
                                <button type="button" data-close-dialog class="rounded-lg border border-studio-line px-3.5 py-2 text-sm font-medium hover:border-studio-line-bright studio-focus-ring">Avbryt</button>
                                <button type="submit" class="rounded-lg bg-studio-bad px-3.5 py-2 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring">Ta bort permanent</button>
                            </form>
                        </div>
                    </dialog>
                </li>
            @endforeach
        </ul>

        @if ($group['articles']->hasPages())
            <div class="mt-3 w-full min-w-0 max-w-full overflow-hidden">{{ $group['articles']->links('vendor.pagination.contents', ['sectionKey' => $group['key']]) }}</div>
        @endif

    @endif
</section>
