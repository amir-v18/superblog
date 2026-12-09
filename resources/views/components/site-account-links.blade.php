@props(['variant' => 'modern'])

@php
    // "Logga in" and "Prenumerera" in the header of every magazine page. Readers have no accounts or subscriptions
    // yet, so these are only for the look: buttons that do nothing (aria-disabled, "Kommer snart" on hover) instead of
    // links to pages that do not exist. When accounts arrive, they become links here, on every template at once.
    // 'plain' is for pages without a magazine theme (the demo pages of layouts.public), where the theme colours are unset.
    $isClassic = $variant === 'classic';
    $base = 'cursor-default whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 '
        .($variant === 'plain' ? 'focus-visible:outline-slate-900' : 'focus-visible:outline-primary');
    [$login, $subscribe] = match ($variant) {
        'classic' => [
            'font-caps text-xs tracking-[.14em] uppercase hover:text-primary @max-[640px]:text-[10px]',
            'border border-ink px-2.5 py-0.5 font-caps text-xs tracking-[.14em] uppercase hover:bg-ink hover:text-paper @max-[640px]:text-[10px]',
        ],
        'plain' => [
            'rounded-full px-3 py-1.5 text-[13px] font-semibold normal-case tracking-normal hover:bg-slate-100',
            'rounded-full bg-slate-900 px-3.5 py-1.5 text-[13px] font-semibold normal-case tracking-normal text-white hover:opacity-90',
        ],
        default => [
            'rounded-full px-3 py-1.5 text-[13px] font-semibold normal-case tracking-normal hover:bg-ink/6',
            'rounded-full bg-primary px-3.5 py-1.5 text-[13px] font-semibold normal-case tracking-normal text-paper hover:opacity-90',
        ],
    };
@endphp

<div {{ $attributes->class(['flex shrink-0 items-center', $isClassic ? 'gap-3' : 'gap-1.5']) }}>
    <button type="button" aria-disabled="true" title="Kommer snart" data-account-link="login" class="{{ $base }} {{ $login }}">Logga in</button>
    <button type="button" aria-disabled="true" title="Kommer snart" data-account-link="subscribe" class="{{ $base }} {{ $subscribe }}">Prenumerera</button>
</div>
