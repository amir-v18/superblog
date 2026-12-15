{{-- Om oss and Kontakt in the header of every template (App\Support\MagazinePages), then Sök (App\Support\ArticleSearch;
     the preview links to its own search). Integritetspolicy is only linked from the footer (decided 14 December 2026).
     The caller passes classes for its own header; text style and colour come from the surrounding bar. --}}
@php($headerLinks = array_diff_key($pageLinks ?? [], ['integritetspolicy' => true]))
@if (! empty($headerLinks) || ! empty($searchUrl))
    <nav aria-label="Information" class="{{ $class ?? '' }}">
        <ul class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
            @foreach ($headerLinks as $link)
                <li><a href="{{ $link['url'] }}" class="hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">{{ $link['title'] }}</a></li>
            @endforeach
            @if (! empty($searchUrl))
                <li><a href="{{ $searchUrl }}" data-search-link class="inline-flex items-center gap-1 hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current"><svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="size-[1em]"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4" stroke-linecap="round"/></svg>Sök</a></li>
            @endif
        </ul>
    </nav>
@endif
