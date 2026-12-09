@props(['isPreview' => false, 'variant' => 'modern'])

@php
    // One horizontal ad slot on the front page, in the standard leaderboard size (728 × 90, 320 × 100 on phones).
    // There is no ad provider yet, so the slot is a placeholder that only the admin preview shows; the live page
    // leaves it out, like every other empty slot. When ads arrive, their markup replaces the placeholder here and
    // the live page shows it too.
    $isClassic = $variant === 'classic';
@endphp

@if ($isPreview)
    <aside aria-label="Annons" {{ $attributes->class('flex justify-center') }}>
        <div data-ad-slot class="grid h-[90px] w-full max-w-[728px] place-items-center gap-0.5 border-[1.5px] border-dashed border-ink/30 bg-ink/[.04] text-center max-[760px]:h-[100px] max-[760px]:max-w-[320px] {{ $isClassic ? '' : 'rounded-md' }}">
            <div>
                <p class="{{ $isClassic ? 'font-caps text-[11px] tracking-[.16em]' : 'text-[10px] font-bold tracking-[.16em]' }} text-ink/55 uppercase">Annonsplats</p>
                <p class="mt-1 text-[11px] text-ink/45"><span class="max-[760px]:hidden">728 × 90</span><span class="hidden max-[760px]:inline">320 × 100</span> · visas bara i förhandsvisningen</p>
            </div>
        </div>
    </aside>
@endif
