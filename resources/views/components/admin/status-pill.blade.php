@props(['live' => false])

{{-- Green "● Publicerad" when published, grey "Utkast" otherwise. --}}
@if ($live)
    <span {{ $attributes->merge(['class' => 'rounded-full bg-studio-live px-[9px] py-[3px] text-[13px] font-semibold text-studio-ok']) }}><span aria-hidden="true">●</span> Publicerad</span>
@else
    <span {{ $attributes->merge(['class' => 'rounded-full bg-studio-pill px-[9px] py-[3px] text-[13px] font-semibold text-studio-muted']) }}>Utkast</span>
@endif
