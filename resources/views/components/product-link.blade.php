@props(['href'])

@php
    // The only place rel is set for brand and product links.
    // Open question to the client: "sponsored" or "nofollow". Change it here only.
    $rel = 'sponsored';
@endphp

{{-- Shown in Källor only. It leaves the magazine, so it opens in a new tab; noopener keeps the other site from
     reaching back into this page. --}}
<a href="{{ $href }}" target="_blank" rel="{{ $rel }} noopener" {{ $attributes->merge(['class' => 'relative font-medium text-primary underline underline-offset-4 hover:text-deep focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary']) }}>{{ $slot }}<span class="sr-only"> (öppnas i en ny flik)</span></a>
