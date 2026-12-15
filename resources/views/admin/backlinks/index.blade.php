@extends('layouts.admin')

@section('title', 'Kundlänkar')

@section('content')
    @php
        $primary = 'inline-flex h-11 items-center justify-center rounded-lg bg-studio-brand px-5 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring';
        $number = fn (int $value): string => number_format($value, 0, ',', ' ');
        $maxMagazineLinks = max(1, (int) $magazines->max('links'));
        // Column headings sort the customer list; the search is kept and the list starts again at page 1.
        $sortLink = fn (string $key): string => route('admin.backlinks.index', array_filter(['sok' => $search, 'sortera' => $key === 'lankar' ? null : $key]));
        $sortHeading = 'inline-flex items-center gap-1 hover:text-studio-ink studio-focus-ring aria-[current=true]:text-studio-ink';
        // The ten magazines with the most links are always shown; the rest open with "Visa alla".
        $magazinesShown = 10;
    @endphp

    <h1 class="text-3xl font-semibold tracking-tight">Kundlänkar</h1>
    <p class="mt-2 max-w-2xl text-studio-muted">Se var kunderna länkas, hur många länkar varje magasin har och ta bort länkarna när en kund slutar.</p>

    {{-- The search names a customer by domain: an exact match opens the customer, anything else filters the list. --}}
    <form method="GET" action="{{ route('admin.backlinks.index') }}" role="search" class="mt-8 rounded-xl border border-studio-line bg-studio-panel p-5">
        <label for="sok" class="text-sm font-semibold">Sök kund</label>
        <div class="mt-2 flex flex-wrap gap-3">
            <div class="relative min-w-0 flex-1 basis-64">
                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-studio-muted" xmlns="http://www.w3.org/2000/svg"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg>
                <input id="sok" name="sok" type="search" value="{{ $search }}" placeholder="Domän eller del av den, t.ex. kund.se" autocomplete="off" aria-describedby="sok-hint"
                       class="h-11 w-full rounded-lg border border-studio-line bg-studio-bg pr-3 pl-9 text-sm studio-focus-ring">
            </div>
            <button type="submit" class="{{ $primary }}">Sök</button>
        </div>
        <p id="sok-hint" class="mt-2 text-[13px] text-studio-muted">Med och utan www räknas som samma kund. Hela domänen öppnar kunden direkt.</p>
    </form>

    <dl class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['label' => 'Kundlänkar', 'value' => $totals['links']],
            ['label' => 'Kunder', 'value' => $totals['customers']],
            ['label' => 'Magasin med kundlänkar', 'value' => $totals['magazines']],
            ['label' => 'Artiklar med kundlänkar', 'value' => $totals['articles']],
        ] as $stat)
            <div class="rounded-xl border border-studio-line bg-studio-panel px-5 py-4">
                <dt class="text-[13px] text-studio-muted">{{ $stat['label'] }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ $number($stat['value']) }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[3fr_2fr]">
        <section aria-labelledby="customers-heading" class="overflow-hidden rounded-xl border border-studio-line bg-studio-panel">
            <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-studio-line px-5 py-4">
                <h2 id="customers-heading" class="font-semibold">Kunder @if ($search === '' && $customers->total() > 0)<span class="ml-1 text-sm font-normal text-studio-muted tabular-nums">{{ $number($customers->total()) }}</span>@endif</h2>
                @if ($search !== '')
                    <p class="text-sm text-studio-muted">
                        {{ $customers->total() === 1 ? '1 kund' : $customers->total().' kunder' }} med ”{{ $search }}”
                        · <a href="{{ route('admin.backlinks.index') }}" class="font-medium text-studio-ink underline underline-offset-4 studio-focus-ring">Visa alla</a>
                    </p>
                @endif
            </div>
            @if ($customers->isEmpty())
                <p class="px-5 py-6 text-sm text-studio-muted">
                    {{ $search !== '' ? 'Ingen kund har en domän med ”'.$search.'”.' : 'Inga kundlänkar ännu. De visas här när en artikel får en länk eller varumärkeslänk.' }}
                </p>
            @else
                <table class="w-full text-left text-sm">
                    <thead class="text-xs tracking-wide text-studio-muted uppercase">
                        <tr>
                            @php
                                // Clicking the sorted column flips its direction; another column starts in its usual
                                // direction (A–Ö for Kund, largest first for the numbers).
                                $columns = [];
                                foreach ([['kund', 'Kund', 'px-5 text-left'], ['lankar', 'Länkar', 'px-3 text-right'], ['artiklar', 'Artiklar', 'px-3 text-right max-sm:hidden'], ['magasin', 'Magasin', 'px-5 text-right']] as [$key, $label, $cellClass]) {
                                    $active = $sort === $key || $sort === $key.'-omvand';
                                    $ascending = \App\Support\CustomerLinkOverview::CUSTOMER_SORTS[$active ? $sort : $key][1] === 'asc';
                                    $columns[] = [$active, $sort === $key ? $key.'-omvand' : $key, $label, $cellClass, $ascending ? '↑' : '↓', $ascending ? 'ascending' : 'descending'];
                                }
                            @endphp
                            @foreach ($columns as [$active, $target, $label, $cellClass, $arrow, $ariaSort])
                                <th scope="col" class="{{ $cellClass }} py-2.5 font-medium" @if ($active) aria-sort="{{ $ariaSort }}" @endif>
                                    <a href="{{ $sortLink($target) }}" @if ($active) aria-current="true" @endif class="{{ $sortHeading }}">{{ $label }}<span aria-hidden="true" @class(['text-[10px]', 'opacity-0' => ! $active])>{{ $arrow }}</span></a>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-studio-line border-t border-studio-line">
                        @foreach ($customers as $customer)
                            {{-- The whole row opens the customer (the link's ::after covers it); the link is what keyboards reach. --}}
                            <tr class="relative hover:bg-studio-contrast/5">
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.backlinks.index', ['doman' => $customer['host']]) }}" class="font-medium after:absolute after:inset-0 studio-focus-ring">{{ $customer['host'] }}</a>
                                </td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ $number($customer['links']) }}</td>
                                <td class="px-3 py-3 text-right text-studio-muted tabular-nums max-sm:hidden">{{ $number($customer['articles']) }}</td>
                                <td class="px-5 py-3 text-right text-studio-muted tabular-nums">{{ $number($customer['magazines']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($customers->hasPages())
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-studio-line px-5 py-3">
                        <p class="text-sm text-studio-muted tabular-nums">{{ $customers->firstItem() }}–{{ $customers->lastItem() }} av {{ $number($customers->total()) }}</p>
                        <div>{{ $customers->links('vendor.pagination.contents') }}</div>
                    </div>
                @endif
            @endif
        </section>

        <section aria-labelledby="magazines-heading" class="overflow-hidden rounded-xl border border-studio-line bg-studio-panel">
            <h2 id="magazines-heading" class="border-b border-studio-line px-5 py-4 font-semibold">Per magasin</h2>
            @if ($magazines->isEmpty())
                <p class="px-5 py-6 text-sm text-studio-muted">Du har inga magasin ännu.</p>
            @else
                <ul class="divide-y divide-studio-line">
                    @foreach ($magazines->take($magazinesShown) as $magazine)
                        @include('admin.backlinks._magazine-row')
                    @endforeach
                </ul>
                @if ($magazines->count() > $magazinesShown)
                    {{-- Works without JS; the summary line names how many more there are. --}}
                    <details class="group border-t border-studio-line">
                        <summary class="flex cursor-pointer list-none items-center justify-center gap-1.5 px-5 py-3 text-sm font-medium hover:bg-studio-contrast/5 studio-focus-ring [&::-webkit-details-marker]:hidden">
                            <span class="group-open:hidden">Visa alla {{ $magazines->count() }} magasin</span>
                            <span class="hidden group-open:inline">Visa färre</span>
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-3 transition-transform group-open:rotate-180" xmlns="http://www.w3.org/2000/svg"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </summary>
                        <ul class="divide-y divide-studio-line border-t border-studio-line">
                            @foreach ($magazines->skip($magazinesShown) as $magazine)
                                @include('admin.backlinks._magazine-row')
                            @endforeach
                        </ul>
                    </details>
                @endif
            @endif
        </section>
    </div>
@endsection
