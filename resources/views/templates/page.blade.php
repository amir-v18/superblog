{{-- Om oss, Kontakt or Integritetspolicy (App\Support\MagazinePages), inside the template's own article layout.
     One plain reading column, so the page works with every template and every theme. --}}
@extends($layout)

@section('title', $title.' – '.$siteName)
@section('meta_description', $description)

@section('content')
    <article class="mx-auto w-full max-w-[720px] py-4 font-body text-ink">
        <p class="mb-6 text-sm">
            <a href="{{ $homeUrl }}" class="text-muted hover:text-primary hover:underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">← Förstasidan</a>
        </p>

        <h1 class="font-display text-[clamp(32px,5vw,48px)] leading-[1.1] font-semibold tracking-[-.02em] text-balance wrap-anywhere">{{ $title }}</h1>
        {{-- In the preview: opens the page in the article editor (made from the default text the first time). --}}
        <x-preview-edit-link :is-preview="$isPreview" :href="$editUrl" :title="$title" class="mt-3" />

        {{-- Rendered by ArticleContentHtmlRenderer from the page's article document, which only allows safe markup. --}}
        <div class="article-body mt-8 space-y-4 text-[18px] leading-[1.7] wrap-anywhere">
            {!! $bodyHtml !!}
        </div>

        {{-- The contact page always names the publisher and how to reach it, whatever the admin's own text says. --}}
        @if ($slug === 'kontakt')
            @php($publisher = config('publisher'))
            <dl class="mt-10 grid gap-x-6 gap-y-2 border-t border-line pt-6 text-[16px] sm:grid-cols-[max-content_1fr]">
                <dt class="font-semibold">Utgivare</dt>
                <dd>{{ $publisher['name'] }}</dd>
                <dt class="font-semibold">Ansvarig utgivare</dt>
                <dd class="wrap-anywhere">Redaktionen på {{ $siteName }}</dd>
                @if ($publisher['email'] ?? null)
                    <dt class="font-semibold">E-post</dt>
                    <dd><a href="mailto:{{ $publisher['email'] }}" class="text-primary underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">{{ $publisher['email'] }}</a></dd>
                @endif
                @if ($publisher['org_number'] ?? null)
                    <dt class="font-semibold">Org.nr</dt>
                    <dd>{{ $publisher['org_number'] }}</dd>
                @endif
            </dl>
        @endif
    </article>
@endsection
