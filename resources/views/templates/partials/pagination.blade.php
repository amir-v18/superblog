{{-- Homepage page links in the site's theme colours. Plain links, so they work without JavaScript and can be
     followed by search engines. Same page-number pattern as the admin pagination. --}}
@if ($paginator->hasPages())
    @php
        $lastPage = $paginator->lastPage();
        $currentPage = $paginator->currentPage();

        if ($lastPage <= 7) {
            $pageNumbers = range(1, $lastPage);
        } elseif ($currentPage <= 4) {
            $pageNumbers = [1, 2, 3, 4, 'ellipsis', $lastPage];
        } elseif ($currentPage >= $lastPage - 2) {
            $pageNumbers = [1, 'ellipsis', $lastPage - 2, $lastPage - 1, $lastPage];
        } else {
            $pageNumbers = [1, 'ellipsis', $currentPage - 1, $currentPage, $currentPage + 1, 'ellipsis', $lastPage];
        }

        $item = 'inline-flex min-h-9 min-w-9 items-center justify-center rounded-[3px] border px-2.5 text-sm';
    @endphp

    <nav aria-label="Sidor" class="flex flex-wrap items-center justify-center gap-1.5 font-body">
        @if ($paginator->onFirstPage())
            <span aria-disabled="true" class="{{ $item }} border-ink/15 text-ink/40">‹ Föregående</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $item }} border-ink/25 hover:border-primary hover:text-primary">‹ Föregående</a>
        @endif

        @foreach ($pageNumbers as $page)
            @if ($page === 'ellipsis')
                <span aria-hidden="true" class="px-1 text-ink/50">…</span>
            @elseif ($page === $currentPage)
                <span aria-current="page" class="{{ $item }} border-primary bg-primary font-bold text-paper">{{ $page }}</span>
            @else
                <a href="{{ $paginator->url($page) }}" aria-label="Sida {{ $page }}" class="{{ $item }} border-ink/25 hover:border-primary hover:text-primary">{{ $page }}</a>
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $item }} border-ink/25 hover:border-primary hover:text-primary">Nästa ›</a>
        @else
            <span aria-disabled="true" class="{{ $item }} border-ink/15 text-ink/40">Nästa ›</span>
        @endif
    </nav>
@endif
