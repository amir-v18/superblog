@props(['id', 'label', 'icon', 'count' => null, 'hasCurrent' => false, 'href' => null, 'current' => false, 'alert' => 0, 'alertLabel' => null])

@php
    // Outline icons drawn with currentColor, so they follow the heading's colour in both admin modes.
    $iconPaths = [
        // Globe: live on the web.
        'published' => '<circle cx="10" cy="10" r="7"/><path d="M3 10h14M10 3c2 2.2 2.8 4.5 2.8 7s-.8 4.8-2.8 7c-2-2.2-2.8-4.5-2.8-7S8 5.2 10 3Z"/>',
        // Hammer: being built.
        'drafts' => '<path d="m11.5 6.5-7 7a1.4 1.4 0 0 0 2 2l7-7"/><path d="m10 5 2.5-2.5 5 5L15 10l-1.5-1.5-1 1-3-3 1-1Z"/>',
        // Gear: settings.
        'settings' => '<circle cx="10" cy="10" r="2.5"/><path d="M10 2.5v2M10 15.5v2M2.5 10h2M15.5 10h2M4.7 4.7l1.4 1.4M13.9 13.9l1.4 1.4M4.7 15.3l1.4-1.4M13.9 6.1l1.4-1.4"/>',
    ];
    $panelId = 'nav-group-'.$id;
    $headingText = 'text-[13px] font-semibold text-studio-side-muted hover:text-studio-side-ink';
@endphp

{{-- One collapsible sidebar group. With $href the icon and name are a link to the group's own page, and only the
     count and arrow on the right open or close the list; without it the whole heading opens and closes it. Every
     group starts closed (decided 7 December 2026); app.js reopens the ones the viewer opened before. Without JS the
     noscript rule in the layout shows all lists. --}}
<div data-nav-group="{{ $id }}" @if ($hasCurrent) data-nav-group-current @endif>
    <div class="flex items-center rounded-[7px] bg-studio-contrast/5 hover:bg-studio-contrast/10">
        @if ($href)
            <a href="{{ $href }}" @if ($current) aria-current="page" @endif class="flex min-w-0 flex-1 items-center gap-2.5 rounded-[7px] px-2.5 py-2 {{ $headingText }} aria-[current=page]:text-studio-contrast studio-focus-ring">
                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg">{!! $iconPaths[$icon] !!}</svg>
                <span class="truncate">{{ $label }}</span>
            </a>
        @endif
        <button type="button" data-nav-toggle aria-expanded="false" aria-controls="{{ $panelId }}"
                @if ($href) aria-label="Visa eller dölj {{ $label }}" @endif
                @class(['group/toggle flex items-center gap-2 rounded-[7px] px-2.5 py-2 studio-focus-ring', $headingText, 'w-full gap-2.5' => ! $href])>
            @unless ($href)
                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg">{!! $iconPaths[$icon] !!}</svg>
                <span class="flex-1 text-left">{{ $label }}</span>
            @endunless
            @if ($alert > 0)
                {{-- Something inside needs attention (e.g. accounts waiting for approval). Shown on the heading only
                     while the group is closed; once open, the item inside shows the same badge. --}}
                <span data-nav-alert class="rounded-full bg-studio-brand px-1.75 py-px text-[13px] font-bold text-studio-on-brand tabular-nums group-aria-expanded/toggle:hidden">{{ $alert }}@if ($alertLabel)<span class="sr-only"> {{ $alertLabel }}</span>@endif</span>
            @endif
            @if ($count !== null)
                {{-- A plain, quiet number (how many magazines), not a pill, so it never reads as a notification. --}}
                <span class="text-xs font-normal text-studio-side-muted tabular-nums opacity-80">{{ $count }}</span>
            @endif
            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-2.5 shrink-0 opacity-60 transition-transform group-aria-expanded/toggle:rotate-90" xmlns="http://www.w3.org/2000/svg"><path d="m7.5 4.5 5.5 5.5-5.5 5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
    </div>
    <div id="{{ $panelId }}" data-nav-panel hidden class="flex flex-col gap-1 pt-1 pb-1.5">
        {{ $slot }}
    </div>
</div>
