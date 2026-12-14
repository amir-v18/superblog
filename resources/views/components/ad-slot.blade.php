@props(['isPreview' => false, 'variant' => 'modern'])

@php
    // One horizontal ad slot on the front page, in the standard leaderboard size (728 × 90, 320 × 100 on phones).
    // There is no ad provider yet, so the slot is a placeholder that only the admin preview shows; the live page
    // leaves it out, like every other empty slot. When ads arrive, their markup replaces the placeholder here and
    // the live page shows it too.
    // Complete class strings per variant, written out in full so the build finds them.
    // framed: the slot sits in a frame of dark rules and a pale field, and its text is full ink so it stays
    // readable on that field under every theme.
    $style = match ($variant) {
        'classic' => [
            'frame' => '',
            'box' => 'border-ink/30 bg-ink/[.04]',
            'shape' => '',
            'label' => 'font-caps text-[11px] tracking-[.16em] text-ink/55',
            'note' => 'text-ink/45',
        ],
        'framed' => [
            'frame' => 'border-y border-ink bg-pale p-3 md:p-5',
            'box' => 'border-ink/40 bg-paper',
            'shape' => '',
            'label' => 'text-[10px] font-bold tracking-[.16em] text-ink',
            'note' => 'text-ink',
        ],
        default => [
            'frame' => '',
            'box' => 'border-ink/30 bg-ink/[.04]',
            'shape' => 'rounded-md',
            'label' => 'text-[10px] font-bold tracking-[.16em] text-ink/55',
            'note' => 'text-ink/45',
        ],
    };
@endphp

@if ($isPreview)
    <aside aria-label="Annons" {{ $attributes->class(array_filter(['flex justify-center', $style['frame']])) }}>
        <div data-ad-slot class="grid h-[90px] w-full max-w-[728px] place-items-center gap-0.5 border-[1.5px] border-dashed {{ $style['box'] }} text-center max-[760px]:h-[100px] max-[760px]:max-w-[320px] {{ $style['shape'] }}">
            <div>
                <p class="{{ $style['label'] }} uppercase">Annonsplats</p>
                <p class="mt-1 text-[11px] {{ $style['note'] }}"><span class="max-[760px]:hidden">728 × 90</span><span class="hidden max-[760px]:inline">320 × 100</span> · visas bara i förhandsvisningen</p>
            </div>
        </div>
    </aside>
@endif
