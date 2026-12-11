{{-- One magazine in "Per magasin" on Kundlänkar; needs $magazine, $number and $maxMagazineLinks. --}}
<li class="px-5 py-3">
    <div class="flex items-baseline justify-between gap-3">
        <div class="min-w-0">
            <p class="truncate font-medium">{{ $magazine['superblog']->name }}</p>
            <p class="truncate text-[13px] text-studio-muted">{{ $magazine['superblog']->domain ?: 'Ingen domän ännu' }}</p>
        </div>
        <p class="shrink-0 text-right text-sm">
            <span class="font-semibold tabular-nums">{{ $number($magazine['links']) }}</span> <span class="text-studio-muted">{{ $magazine['links'] === 1 ? 'länk' : 'länkar' }}</span>
            <span class="block text-[13px] text-studio-muted">{{ $magazine['customers'] === 1 ? '1 kund' : $number($magazine['customers']).' kunder' }}</span>
        </p>
    </div>
    {{-- Share of the magazine with the most links, so the busiest magazines stand out at a glance. --}}
    <div aria-hidden="true" class="mt-2 h-1.5 overflow-hidden rounded-full bg-studio-contrast/8">
        <div class="h-full rounded-full bg-studio-brand" style="width: {{ round($magazine['links'] / $maxMagazineLinks * 100, 1) }}%"></div>
    </div>
</li>
