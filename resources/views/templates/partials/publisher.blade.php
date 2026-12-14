{{-- Publisher and contact details (JUR-04), the same in every template's footer. The caller passes the magazine's
     name, and classes that match its own footer text; colours come from the footer, so every theme works.
     data-live-name lets the preview update the name while the editor types it. --}}
@php
    $publisher = config('publisher');
    $contact = array_filter([
        'email' => $publisher['email'] ?? null,
        'org_number' => $publisher['org_number'] ?? null,
    ]);
@endphp
<address class="not-italic wrap-anywhere {{ $class ?? '' }}">
    <span class="block">Utgivare: {{ $publisher['name'] }} · Ansvarig utgivare: Redaktionen på <span data-live-name>{{ $magazineName }}</span></span>
    @if ($contact)
        <span class="block">
            @isset($contact['email'])
                Kontakt: <a href="mailto:{{ $contact['email'] }}" class="underline underline-offset-2 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">{{ $contact['email'] }}</a>
            @endisset
            @if (isset($contact['email'], $contact['org_number'])) · @endif
            @isset($contact['org_number'])
                Org.nr {{ $contact['org_number'] }}
            @endisset
        </span>
    @endif
    {{-- Om oss, Kontakt and Integritetspolicy; pages without $pageLinks (none today) simply leave the row out. --}}
    @if (! empty($pageLinks))
        {{-- Inline links, so the row follows the footer's own alignment (Klassisk and Inredning centre it). --}}
        <span class="mt-1 block">
            @foreach ($pageLinks as $link)
                @unless ($loop->first) · @endunless<a href="{{ $link['url'] }}" class="underline underline-offset-2 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">{{ $link['title'] }}</a>
            @endforeach
        </span>
    @endif
</address>
