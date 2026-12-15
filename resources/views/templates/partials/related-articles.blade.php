{{-- "Läs också" under every template's article (App\Support\ArticlePage::related()): up to three other articles, manual
     ones first, with their image. A manual article without one gets the front page's chart placeholder, so it always
     has a picture. Colours come from the theme; the caller passes width and spacing. --}}
@if (! empty($relatedArticles))
    <section aria-labelledby="related-heading" class="font-body text-ink {{ $class ?? '' }}">
        <h2 id="related-heading" class="border-t border-line pt-6 font-display text-[24px] leading-tight font-semibold">Läs också</h2>
        <ul class="mt-5 grid gap-6 sm:grid-cols-3">
            @foreach ($relatedArticles as $related)
                <li>
                    <a href="{{ $related['url'] }}" class="group block focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">
                        @if ($related['image_url'])
                            <img src="{{ $related['image_url'] }}" alt="{{ $related['image_alt'] }}" loading="lazy" decoding="async" class="aspect-[3/2] w-full object-cover">
                        @elseif ($related['is_manual'])
                            <div class="aspect-[3/2] w-full" data-related-placeholder><x-infographic-placeholder :seed="$related['id']" /></div>
                        @endif
                        <span class="mt-3 block font-display text-[18px] leading-snug font-semibold text-balance wrap-anywhere group-hover:text-primary group-hover:underline underline-offset-4">{{ $related['title'] }}</span>
                    </a>
                    @if ($related['published_at'])
                        <p class="mt-1 text-sm text-muted"><time datetime="{{ $related['published_at']->toIso8601String() }}">{{ $related['published_at']->locale('sv')->isoFormat('D MMMM YYYY') }}</time></p>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
