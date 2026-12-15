@props(['url', 'title'])

{{-- Share links under an article (decided 15 December 2026). Plain links to each service's own share page, so no
     third-party script or cookie loads on the magazine; they open in a new tab. "Kopiera länk" needs JavaScript and
     stays hidden without it (app.js shows it). --}}
@php
    $encodedUrl = rawurlencode($url);
    $encodedTitle = rawurlencode($title);
    $services = [
        'Facebook' => "https://www.facebook.com/sharer/sharer.php?u={$encodedUrl}",
        'LinkedIn' => "https://www.linkedin.com/sharing/share-offsite/?url={$encodedUrl}",
        'X' => "https://x.com/intent/post?url={$encodedUrl}&text={$encodedTitle}",
    ];
    $button = 'inline-flex min-h-10 items-center rounded-[3px] border border-current/30 px-3.5 text-sm font-semibold hover:border-primary hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
@endphp
<section aria-labelledby="share-heading" {{ $attributes->merge(['class' => 'font-body']) }} data-share-links>
    <h2 id="share-heading" class="text-sm font-semibold">Dela artikeln</h2>
    <ul class="mt-2 flex flex-wrap gap-2">
        @foreach ($services as $name => $href)
            <li><a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}">{{ $name }}<span class="sr-only"> (öppnas i en ny flik)</span></a></li>
        @endforeach
        <li><a href="mailto:?subject={{ $encodedTitle }}&body={{ $encodedUrl }}" class="{{ $button }}">E-post</a></li>
        <li hidden data-copy-link-item>
            <button type="button" data-copy-link="{{ $url }}" class="{{ $button }}">
                <span data-copy-link-label>Kopiera länk</span>
            </button>
        </li>
    </ul>
    <p class="sr-only" role="status" data-copy-link-status></p>
</section>
