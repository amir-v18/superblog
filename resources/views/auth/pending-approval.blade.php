@extends('layouts.admin')

@section('title', session('account_created') ? 'Kontot är skapat' : 'Väntar på godkännande')

{{-- Same full-screen look as the login page, without the sidebar: a pending account has nothing to open there yet.
     Right after sign-up (session flash 'account_created') the page confirms that the account was created; on later
     visits it only says the account is still waiting. The three steps show where the person is either way. --}}
@section('no-sidebar', true)
@section('main-class', 'relative flex min-h-screen w-full flex-col items-center justify-center overflow-hidden bg-linear-160 from-studio-bg to-studio-side to-60% px-4 py-16')

@section('content')
    @php
        $justCreated = (bool) session('account_created');
        $firstName = str(auth()->user()->name)->before(' ')->toString();
        $steps = [
            ['label' => 'Konto skapat', 'detail' => 'Med ditt Google-konto', 'state' => 'done'],
            ['label' => 'Väntar på godkännande', 'detail' => 'En administratör granskar kontot', 'state' => 'current'],
            ['label' => 'Klart', 'detail' => 'Du får tillgång till dina magasin', 'state' => 'next'],
        ];
    @endphp

    <div aria-hidden="true" class="pointer-events-none absolute -right-30 -bottom-30 size-95 rounded-full bg-radial from-studio-brand/33 to-transparent to-70%"></div>

    <section class="relative flex w-full max-w-md flex-col items-center text-center" aria-labelledby="approval-heading">
        <p class="flex items-center gap-2.75">
            <span aria-hidden="true" class="text-[40px] leading-none text-studio-brand-text">▙</span>
            <b class="text-2xl tracking-tight">Pressverket</b>
        </p>

        @if ($justCreated)
            <span aria-hidden="true" class="mt-10 grid size-14 place-items-center rounded-full bg-studio-ok/15 text-studio-ok ring-1 ring-studio-ok/30">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="size-7"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
            </span>
            <h1 id="approval-heading" class="mt-5 text-4xl font-semibold tracking-tight">Välkommen, {{ $firstName }}!</h1>
            <p role="status" class="mt-3 max-w-sm text-sm text-studio-muted">Ditt konto är skapat. Nu behöver en administratör godkänna det innan du kan arbeta med magasinen.</p>
        @else
            <h1 id="approval-heading" class="mt-10 text-4xl font-semibold tracking-tight">Kontot väntar på godkännande</h1>
            <p class="mt-3 max-w-sm text-sm text-studio-muted">En administratör har inte godkänt kontot ännu. Titta in igen lite senare.</p>
        @endif

        <div class="mt-10 w-full rounded-2xl border border-studio-line bg-studio-panel/60 p-6 text-left backdrop-blur sm:p-8">
            <ol class="flex flex-col gap-5">
                @foreach ($steps as $step)
                    <li class="flex items-start gap-3.5" @if ($step['state'] === 'current') aria-current="step" @endif>
                        @if ($step['state'] === 'done')
                            <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full bg-studio-ok text-studio-on-bad">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="size-4"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                            </span>
                        @elseif ($step['state'] === 'current')
                            <span aria-hidden="true" class="relative grid size-7 shrink-0 place-items-center rounded-full border-2 border-studio-brand">
                                <span class="size-2.5 animate-pulse rounded-full bg-studio-brand motion-reduce:animate-none"></span>
                            </span>
                        @else
                            <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full border-2 border-studio-line text-xs font-bold text-studio-muted">{{ $loop->iteration }}</span>
                        @endif
                        <span class="min-w-0">
                            <b @class(['block text-sm', 'text-studio-muted' => $step['state'] === 'next'])>{{ $step['label'] }}<span class="sr-only">{{ ['done' => ' (klart)', 'current' => ' (pågår)', 'next' => ''][$step['state']] }}</span></b>
                            <small class="text-[13px] text-studio-muted">{{ $step['detail'] }}</small>
                        </span>
                    </li>
                @endforeach
            </ol>

            <p class="mt-6 border-t border-studio-line pt-5 text-sm text-studio-muted">Inloggad som <span class="break-all font-medium text-studio-ink">{{ auth()->user()->email }}</span></p>

            <div class="mt-5 flex flex-col gap-2.5 sm:flex-row">
                <a href="{{ route('admin.dashboard') }}" class="flex flex-1 items-center justify-center rounded-lg bg-studio-contrast px-4 py-2.5 text-sm font-semibold text-studio-bg hover:bg-studio-contrast/90 studio-focus-ring">Kolla igen</a>
                <form method="POST" action="{{ route('logout') }}" class="flex flex-1">
                    @csrf
                    <button type="submit" class="w-full rounded-lg border border-studio-line px-4 py-2.5 text-sm font-semibold text-studio-ink hover:border-studio-brand studio-focus-ring">Logga ut</button>
                </form>
            </div>
        </div>
    </section>
@endsection
