@extends('layouts.admin')

@section('title', 'Personal')

@section('content')
    @php
        $statusLabels = ['pending' => 'Väntar', 'approved' => 'Godkänd', 'rejected' => 'Avvisad'];
        $outlineBad = 'inline-flex h-10 w-full items-center justify-center rounded-lg border border-studio-bad/40 px-3 text-sm font-medium text-studio-bad hover:bg-studio-bad-bg studio-focus-ring';
        $primary = 'inline-flex h-10 w-full items-center justify-center rounded-lg bg-studio-brand px-3 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring';
        $dialogClasses = 'm-auto w-[calc(100%-2rem)] max-w-md rounded-xl border bg-studio-panel p-0 text-studio-ink shadow-xl backdrop:bg-black/60';
        $cancelClasses = 'rounded-lg border border-studio-line px-3.5 py-2 text-sm font-medium hover:border-studio-line-bright studio-focus-ring';
    @endphp

    <a href="{{ route('admin.dashboard') }}" class="text-sm underline underline-offset-4 studio-focus-ring">Tillbaka till översikten</a>
    <h1 class="mt-4 text-3xl font-semibold tracking-tight">Personal</h1>
    <p class="mt-2 text-studio-muted">Godkänn konton, ändra roller och tilldela magasin.</p>

    @if ($errors->any())
        <div role="alert" class="mt-6 rounded-lg border border-studio-bad/40 bg-studio-bad-bg p-4 text-studio-bad">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="mt-8 rounded-xl border border-studio-line bg-studio-panel p-6" aria-labelledby="staff-heading">
        <h2 id="staff-heading" class="text-lg font-semibold">Konton</h2>
        <ul class="mt-4 divide-y divide-studio-line">
            @forelse ($staff as $member)
                <li class="py-4">
                    <div class="flex flex-col items-start gap-4">
                        <div class="min-w-0">
                            <h3 class="font-medium">{{ $member->name }} @if (auth()->user()->is($member)) <span class="text-sm text-studio-muted">(du)</span> @endif</h3>
                            <p class="break-all text-sm text-studio-muted">{{ $member->email }}</p>
                            <p class="mt-1 text-sm font-medium {{ $member->approval_status === 'pending' ? 'text-studio-pending' : ($member->approval_status === 'approved' ? 'text-studio-ok' : 'text-studio-bad') }}">{{ $statusLabels[$member->approval_status] ?? $member->approval_status }} · {{ $member->is_super_admin ? 'Administratör' : 'Redaktör' }}</p>
                        </div>
                        @unless (auth()->user()->is($member))
                            <div class="flex w-full flex-wrap items-center justify-start gap-2">
                                @if ($member->is_super_admin)
                                    {{-- Without JS the button submits directly; with JS it opens the dialog below. --}}
                                    <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="w-40">
                                        @csrf
                                        <input type="hidden" name="action" value="demote_admin">
                                        <button type="submit" data-open-dialog="demote-staff-{{ $member->id }}" class="{{ $outlineBad }}">Gör till redaktör</button>
                                    </form>
                                    <dialog id="demote-staff-{{ $member->id }}" aria-labelledby="demote-staff-{{ $member->id }}-heading" class="{{ $dialogClasses }} border-studio-bad/40">
                                        <div class="p-5">
                                            <h4 id="demote-staff-{{ $member->id }}-heading" class="text-lg font-semibold">Gör {{ $member->name }} till redaktör?</h4>
                                            <p class="mt-2 text-sm text-studio-muted">Kontot förlorar administratörsbehörigheten och kommer bara åt de magasin det är tilldelat.</p>
                                            <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="mt-5 flex flex-wrap items-center justify-end gap-3">
                                                @csrf
                                                <input type="hidden" name="action" value="demote_admin">
                                                <button type="button" data-close-dialog class="{{ $cancelClasses }}">Avbryt</button>
                                                <button type="submit" class="rounded-lg bg-studio-bad px-3.5 py-2 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring">Gör till redaktör</button>
                                            </form>
                                        </div>
                                    </dialog>
                                @else
                                    @if ($member->approval_status !== 'approved')
                                        <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="w-40">
                                            @csrf
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="{{ $primary }}">Godkänn</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="w-40">
                                            @csrf
                                            <input type="hidden" name="action" value="promote_admin">
                                            <button type="submit" data-open-dialog="promote-staff-{{ $member->id }}" class="{{ $primary }}">Gör till administratör</button>
                                        </form>
                                        <dialog id="promote-staff-{{ $member->id }}" aria-labelledby="promote-staff-{{ $member->id }}-heading" class="{{ $dialogClasses }} border-studio-line">
                                            <div class="p-5">
                                                <h4 id="promote-staff-{{ $member->id }}-heading" class="text-lg font-semibold">Gör {{ $member->name }} till administratör?</h4>
                                                <p class="mt-2 text-sm text-studio-muted">Kontot får tillgång till alla magasin, personal, mallar och publicering av hela magasin.</p>
                                                <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="mt-5 flex flex-wrap items-center justify-end gap-3">
                                                    @csrf
                                                    <input type="hidden" name="action" value="promote_admin">
                                                    <button type="button" data-close-dialog class="{{ $cancelClasses }}">Avbryt</button>
                                                    <button type="submit" class="rounded-lg bg-studio-brand px-3.5 py-2 text-sm font-semibold text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring">Gör till administratör</button>
                                                </form>
                                            </div>
                                        </dialog>
                                    @endif
                                    @if ($member->approval_status !== 'rejected')
                                        <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="w-40">
                                            @csrf
                                            <input type="hidden" name="action" value="reject">
                                            <button type="submit" data-open-dialog="reject-staff-{{ $member->id }}" class="{{ $outlineBad }}">Avvisa</button>
                                        </form>
                                        <dialog id="reject-staff-{{ $member->id }}" aria-labelledby="reject-staff-{{ $member->id }}-heading" class="{{ $dialogClasses }} border-studio-bad/40">
                                            <div class="p-5">
                                                <h4 id="reject-staff-{{ $member->id }}-heading" class="text-lg font-semibold">Avvisa {{ $member->name }}?</h4>
                                                <p class="mt-2 text-sm text-studio-muted">Kontot kan inte längre använda admin. Du kan godkänna det igen senare.</p>
                                                <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="mt-5 flex flex-wrap items-center justify-end gap-3">
                                                    @csrf
                                                    <input type="hidden" name="action" value="reject">
                                                    <button type="button" data-close-dialog class="{{ $cancelClasses }}">Avbryt</button>
                                                    <button type="submit" class="rounded-lg bg-studio-bad px-3.5 py-2 text-sm font-semibold text-studio-on-bad hover:bg-studio-bad/85 studio-focus-ring">Avvisa</button>
                                                </form>
                                            </div>
                                        </dialog>
                                    @else
                                        <span aria-hidden="true" class="h-10 w-40"></span>
                                    @endif
                                    @if ($member->superblogs_count === 0)
                                        <a href="{{ route('admin.staff.confirm-delete', $member) }}" aria-label="Ta bort {{ $member->name }}"
                                            class="inline-flex h-10 w-40 items-center justify-center gap-2 rounded-lg border border-studio-bad/50 px-3 text-sm font-medium text-studio-bad hover:bg-studio-bad-bg studio-focus-ring">
                                            <svg aria-hidden="true" class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6" />
                                            </svg>
                                            <span>Ta bort konto</span>
                                        </a>
                                    @else
                                        <span title="Magasin som kontot äger måste flyttas innan det kan tas bort." class="flex h-10 w-40 items-center justify-center px-2 text-center text-xs text-studio-muted">Flytta ägarskap först</span>
                                    @endif
                                @endif
                            </div>
                        @endunless
                    </div>

                    @if ($member->is_super_admin)
                        <p class="mt-4 text-sm text-studio-muted">Administratör: kommer åt alla magasin.</p>
                    @else
                        @php
                            $assignedCount = $member->assignedSuperblogs->count();
                            $assignmentErrors = $errors->has('assignments') || $errors->has('assignments.*');
                            // Opens again after a failed save for this account, so the error and the choices stay together.
                            $openAssignments = $assignmentErrors && (int) old('staff_id') === $member->id;
                        @endphp
                        <details class="mt-4 rounded-lg border border-studio-line" @if ($openAssignments) open @endif>
                            <summary class="cursor-pointer rounded-lg px-4 py-3 text-sm font-medium studio-focus-ring">
                                @if ($assignedCount === 0)
                                    Inga magasin tilldelade
                                @else
                                    Magasin: {{ $assignedCount }} av {{ $superblogs->count() }} tilldelade
                                @endif
                            </summary>
                            <div class="border-t border-studio-line p-4">
                                @if ($member->has_all_superblogs_access)
                                    <p class="text-sm text-studio-warn-ink">Kontot har en äldre behörighet till alla magasin. När du sparar nedan ersätts den av de valda magasinen.</p>
                                @endif

                                @if ($superblogs->isEmpty())
                                    <p class="text-sm text-studio-muted">Det finns inga magasin att tilldela ännu.</p>
                                @else
                                    <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="mt-3 first:mt-0">
                                        @csrf
                                        <input type="hidden" name="action" value="assign">
                                        <input type="hidden" name="staff_id" value="{{ $member->id }}">
                                        @foreach ($superblogs as $superblog)
                                            <input type="hidden" name="assignments[]" value="{{ $superblog->id }}">
                                        @endforeach
                                        <button type="submit" class="rounded-lg border border-studio-line bg-studio-panel px-3 py-2 text-sm font-medium hover:border-studio-line-hover studio-focus-ring">Tilldela alla magasin</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="mt-3">
                                        @csrf
                                        <input type="hidden" name="action" value="assign">
                                        <input type="hidden" name="staff_id" value="{{ $member->id }}">
                                        <fieldset>
                                            <legend class="sr-only">Välj magasin för {{ $member->name }}</legend>
                                            <div class="flex flex-col gap-2">
                                                @foreach ($superblogs as $superblog)
                                                    <label class="flex items-center gap-2 text-sm">
                                                        <input type="checkbox" name="assignments[]" value="{{ $superblog->id }}" @checked($member->assignedSuperblogs->contains('id', $superblog->id))>
                                                        <span>{{ $superblog->name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </fieldset>
                                        <button type="submit" class="mt-4 rounded-lg bg-studio-brand px-3 py-2 text-sm font-medium text-studio-on-brand hover:bg-studio-brand-hover studio-focus-ring">Spara magasin</button>
                                    </form>
                                @endif
                            </div>
                        </details>
                    @endif
                </li>
            @empty
                <li class="py-4 text-sm text-studio-muted">Inga konton hittades.</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $staff->links() }}</div>
    </section>
@endsection
