@extends('layouts.admin')

@section('title', 'Inställningar')

@section('content')
    <h1 class="text-3xl font-semibold tracking-tight">Inställningar</h1>

    @if ($errors->any())
        <div role="alert" class="mt-6 rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-4 text-studio-bad">
            <p class="font-medium">Rätta följande:</p>
            <ul class="mt-2 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $selected = old('rss_interval', $interval === null ? 'off' : (array_key_exists($interval, $presets) ? (string) $interval : 'custom'));
        $custom = old('rss_interval_custom', $interval !== null && ! array_key_exists($interval, $presets) ? $interval : '');
        $radioClasses = 'size-4 border-studio-line text-studio-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand';
    @endphp

    <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-6 max-w-2xl rounded-xl border border-studio-line bg-studio-panel p-6">
        @csrf
        @method('PUT')
        <h2 class="text-lg font-semibold">Automatisk hämtning av RSS-flöden</h2>
        <p id="rss-help" class="mt-1 text-sm text-studio-muted">Varje ny artikel skrivs om av AI och kostar krediter.</p>

        <fieldset aria-describedby="rss-help" class="mt-5">
            <legend class="text-sm font-semibold">Hur ofta</legend>

            <div class="mt-3 space-y-2.5">
                <label class="flex items-center gap-3 text-sm">
                    <input type="radio" name="rss_interval" value="off" @checked($selected === 'off') class="{{ $radioClasses }}">
                    <span class="font-medium">Av</span>
                </label>
                @foreach ($presets as $minutes => $label)
                    <label class="flex items-center gap-3 text-sm">
                        <input type="radio" name="rss_interval" value="{{ $minutes }}" @checked($selected === (string) $minutes) class="{{ $radioClasses }}">
                        <span class="font-medium">{{ $label }}</span>
                    </label>
                @endforeach
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <label class="flex items-center gap-3">
                        <input type="radio" name="rss_interval" value="custom" @checked($selected === 'custom') class="{{ $radioClasses }}">
                        <span class="font-medium">Anpassat</span>
                    </label>
                    <label class="flex items-center gap-2 text-studio-muted">
                        <span class="sr-only">Anpassat intervall i minuter</span>
                        var
                        <input name="rss_interval_custom" type="number" inputmode="numeric" min="15" max="1440" step="1" value="{{ $custom }}" class="w-24 rounded-md border border-studio-line bg-studio-bg px-2 py-1.5 text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
                        minuter (15 min – 24 tim)
                    </label>
                </div>
            </div>
        </fieldset>

        <div class="mt-6">
            <label for="rss_daily_limit" class="block text-sm font-semibold">Max nya artiklar per flöde och dygn</label>
            <input id="rss_daily_limit" name="rss_daily_limit" type="number" inputmode="numeric" min="1" max="{{ \App\Models\AppSetting::MAX_RSS_DAILY_LIMIT }}" step="1" required value="{{ old('rss_daily_limit', $dailyLimit) }}" aria-describedby="rss-daily-limit-help" class="mt-2 w-24 rounded-md border border-studio-line bg-studio-bg px-2 py-1.5 text-sm text-studio-ink focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
            <p id="rss-daily-limit-help" class="mt-1 text-sm text-studio-muted">Nyaste först. Resten hoppas över.</p>
        </div>

        <button type="submit" class="mt-5 rounded-lg bg-studio-brand px-4 py-2 font-medium text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Spara inställningar</button>
    </form>
@endsection
