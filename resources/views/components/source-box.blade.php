@props(['sources' => [], 'brand' => null])

{{-- Source citations and the brand website share one concise sources section. Each source names who published it,
     links its original headline and gives its date when the feed had one. Every link leaves the magazine, so it opens
     in a new tab; noopener keeps the other site from reaching back into this page. --}}
@if (count($sources) > 0 || $brand)
    <aside aria-labelledby="sources-heading" {{ $attributes->merge(['class' => 'rounded-md border border-line p-5']) }}>
        <h2 id="sources-heading" class="font-display text-lg font-semibold">Källor</h2>
        <ul class="mt-3 space-y-2 text-sm">
            @foreach ($sources as $source)
                <li class="wrap-anywhere">
                    <span class="font-semibold">{{ $source['publisher'] }}:</span>
                    <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="relative text-primary underline underline-offset-4 hover:text-deep focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $source['name'] }}<span class="sr-only"> (öppnas i en ny flik)</span></a>
                    @if ($source['published_at'] ?? null)
                        <span class="text-muted">· <time datetime="{{ $source['published_at']->toIso8601String() }}">{{ $source['published_at']->locale('sv')->isoFormat('D MMMM YYYY') }}</time></span>
                    @endif
                </li>
            @endforeach
            @if ($brand)
                <li><span class="text-muted">Varumärkets webbplats:</span> <x-product-link :href="$brand['url']">{{ $brand['anchor_text'] }}</x-product-link></li>
            @endif
        </ul>
    </aside>
@endif
