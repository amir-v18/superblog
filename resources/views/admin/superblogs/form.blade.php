@extends('layouts.admin')

{{-- Create only, the no-JavaScript fallback for the "Nytt magasin" dialog: existing magazines are edited in the builder (edit.blade.php). --}}
@section('title', 'Nytt magasin')

@section('content')
    <a href="{{ route('admin.dashboard') }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Till alla magasin</a>
    <h1 class="mt-4 text-3xl font-semibold tracking-tight">Nytt magasin</h1>

    @if ($errors->any())
        <x-admin.errors class="mt-6" title="Rätta följande:" />
    @endif

    @if ($templates->isEmpty())
        <p role="status" class="mt-6 rounded-lg border border-studio-warn-line bg-studio-warn-bg p-4 text-studio-warn-ink">
            Det finns ingen aktiv mall. En mall måste finnas innan du kan skapa ett magasin.
            @can('viewAny', App\Models\Template::class)
                <a href="{{ route('admin.templates.index') }}" class="font-medium underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Hantera mallar</a>
            @endcan
        </p>
    @endif

    <form method="POST" action="{{ route('admin.superblogs.store') }}" class="mt-6 space-y-5 rounded-xl border border-studio-line bg-studio-panel p-6">
        @csrf
        <div>
            <label for="name" class="block text-sm font-medium">Namn</label>
            <input id="name" name="name" value="{{ old('name', $superblog->name) }}" required maxlength="255" placeholder="t.ex. Dagens Budbärare" class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
        </div>
        <div>
            <label for="slug" class="block text-sm font-medium">URL-slug <small class="font-normal text-studio-muted">(valfri)</small></label>
            <input id="slug" name="slug" value="{{ old('slug', $superblog->slug) }}" maxlength="255" aria-describedby="slug-help" class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
            <p id="slug-help" class="mt-1 text-sm text-studio-muted">Små bokstäver och bindestreck, till exempel dagens-budbarare. Lämna tomt så skapas den från namnet. Måste vara unik bland alla magasin.</p>
        </div>
        <div>
            <label for="domain" class="block text-sm font-medium">Webbadress <small class="font-normal text-studio-muted">(krävs för publicering)</small></label>
            <input id="domain" name="domain" value="{{ old('domain', $superblog->domain) }}" maxlength="253" placeholder="dagensbudbarare.se" aria-describedby="domain-help" class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
            <p id="domain-help" class="mt-1 text-sm text-studio-muted">Bara adressen, utan https://, port eller sökväg. Adresser med å, ä eller ö skrivs i punycode (xn--…).</p>
        </div>
        <div>
            <label for="template_id" class="block text-sm font-medium">Mall <small class="font-normal text-studio-muted">(kan inte bytas senare)</small></label>
            <select id="template_id" name="template_id" required @disabled($templates->isEmpty()) class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">
                <option value="">Välj en mall</option>
                @foreach ($templates as $template)
                    <option value="{{ $template->id }}" @selected((string) old('template_id', $superblog->template_id) === (string) $template->id)>{{ $template->name }}{{ $template->is_active ? '' : ' (inaktiv)' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="description" class="block text-sm font-medium">Beskrivning <small class="font-normal text-studio-muted">(valfri)</small></label>
            <textarea id="description" name="description" rows="5" class="mt-2 w-full rounded-lg border border-studio-line bg-studio-bg p-3 focus-visible:outline-2 focus-visible:outline-studio-brand studio-light:border-studio-field-line">{{ old('description', $superblog->description) }}</textarea>
        </div>
        <div class="flex items-center gap-4">
            <button type="submit" @disabled($templates->isEmpty()) class="rounded-lg bg-studio-brand px-4 py-2 font-medium text-studio-on-brand hover:bg-studio-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand disabled:cursor-not-allowed disabled:opacity-50">Skapa och öppna</button>
            <a href="{{ route('admin.dashboard') }}" class="text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-studio-brand">Avbryt</a>
        </div>
    </form>
@endsection
