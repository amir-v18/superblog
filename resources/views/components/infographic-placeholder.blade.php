@props(['seed' => 0])

{{-- Stands in for the picture of a real article that has no image yet: an abstract chart in the magazine's own theme
     colors (primary, accent, ink, paper), so the card still looks finished. It shows no numbers or words, so nothing
     is made up. The seed (the article's id) picks the chart type and its shape, so neighbouring cards differ but a
     card looks the same on every visit. Decorative only, hence aria-hidden. --}}
@php
    $value = fn (int $index, int $min, int $max): int => $min + crc32($seed.':'.$index) % ($max - $min + 1);
    $variant = crc32('variant:'.$seed) % 3;
    $highlight = $value(99, 0, 6);
@endphp
<div aria-hidden="true" {{ $attributes->class('relative size-full overflow-hidden bg-[color-mix(in_srgb,var(--primary)_8%,var(--paper))]') }}>
    <svg viewBox="0 0 160 100" preserveAspectRatio="xMidYMid slice" class="size-full" xmlns="http://www.w3.org/2000/svg">
        @for ($x = 8; $x < 160; $x += 16)
            <line x1="{{ $x }}" y1="0" x2="{{ $x }}" y2="100" class="stroke-ink/7" stroke-width=".4" />
        @endfor
        @for ($y = 10; $y < 100; $y += 16)
            <line x1="0" y1="{{ $y }}" x2="160" y2="{{ $y }}" class="stroke-ink/7" stroke-width=".4" />
        @endfor

        @if ($variant === 0)
            {{-- Bar chart: seven columns on a baseline, one of them in the accent color. --}}
            @foreach (range(0, 6) as $bar)
                @php
                    $height = $value($bar, 16, 62);
                @endphp
                <rect x="{{ 24 + $bar * 17 }}" y="{{ 82 - $height }}" width="10" height="{{ $height }}" rx="1.5"
                      class="{{ $bar === $highlight ? 'fill-accent' : 'fill-primary/70' }}" />
            @endforeach
            <line x1="16" y1="82.5" x2="144" y2="82.5" class="stroke-ink/40" stroke-width=".8" />
        @elseif ($variant === 1)
            {{-- Area chart: a filled line through eight points, the last one marked. --}}
            @php
                $points = collect(range(0, 7))->map(fn (int $step): array => [16 + $step * 18.3, $value($step, 24, 72)]);
                $line = $points->map(fn (array $point): string => $point[0].','.$point[1])->implode(' ');
                [$lastX, $lastY] = $points->last();
            @endphp
            <polygon points="16,84 {{ $line }} {{ $lastX }},84" class="fill-primary/15" />
            <polyline points="{{ $line }}" fill="none" class="stroke-primary" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" />
            @foreach ($points as [$pointX, $pointY])
                <circle cx="{{ $pointX }}" cy="{{ $pointY }}" r="1.8" class="fill-paper stroke-primary" stroke-width="1" />
            @endforeach
            <circle cx="{{ $lastX }}" cy="{{ $lastY }}" r="4" class="fill-accent" />
            <line x1="12" y1="84.5" x2="148" y2="84.5" class="stroke-ink/40" stroke-width=".8" />
        @else
            {{-- Donut with two segments and three legend-like bars beside it. --}}
            @php
                $first = $value(1, 30, 55);
                $second = $value(2, 15, 30);
            @endphp
            <g transform="rotate(-90 50 50)">
                <circle cx="50" cy="50" r="24" fill="none" class="stroke-ink/10" stroke-width="10" />
                <circle cx="50" cy="50" r="24" fill="none" class="stroke-primary" stroke-width="10" pathLength="100" stroke-dasharray="{{ $first }} 100" />
                <circle cx="50" cy="50" r="24" fill="none" class="stroke-accent" stroke-width="10" pathLength="100" stroke-dasharray="{{ $second }} 100" stroke-dashoffset="-{{ $first }}" />
            </g>
            @foreach (range(0, 2) as $row)
                <circle cx="94" cy="{{ 34 + $row * 16 }}" r="3" class="{{ ['fill-primary', 'fill-accent', 'fill-ink/15'][$row] }}" />
                <rect x="102" y="{{ 32 + $row * 16 }}" width="{{ $value(10 + $row, 18, 44) }}" height="4" rx="2" class="fill-ink/20" />
            @endforeach
        @endif
    </svg>
</div>
