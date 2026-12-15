{{-- A published magazine gets its own 404 in its template; everything else the plain error page. --}}
@php($magazinePage = \App\Support\MagazineNotFoundPage::render(request()))
@if ($magazinePage !== null)
{!! $magazinePage !!}
@else
@include('errors.not-found')
@endif
