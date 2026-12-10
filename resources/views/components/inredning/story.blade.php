@props(['article' => null, 'superblog' => null, 'isPreview' => false, 'number' => null, 'layout' => 'card'])
@inject('articlePage', 'App\Support\ArticlePage')

@php
    // One story on the Inredning front page, in one of four layouts:
    // large: picture beside the text. text: no picture, the introduction in italics. image: picture above the text.
    // card: the plain card of the last stories and of later pages.
    // A slot without an article keeps a striped picture area and grey lines, so no title or text is ever made up.
    // Only the admin preview passes such slots; the live page leaves them out.
    $stripes = 'grid place-items-center bg-ink/10 [background-image:repeating-linear-gradient(45deg,transparent_0_9px,color-mix(in_srgb,var(--ink)_6%,transparent)_9px_18px)]';
    $style = match ($layout) {
        'large' => [
            'article' => 'grid grid-cols-[minmax(200px,.9fr)_1fr] items-center gap-[clamp(24px,4vw,58px)] max-[760px]:grid-cols-1',
            'picture' => 'aspect-[3/4]',
            'body' => '',
            'title' => 'text-[clamp(36px,4.2vw,64px)] leading-[.94] tracking-[-.04em]',
            'introduction' => 'line-clamp-5 text-[15px]',
        ],
        'text' => [
            'article' => 'flex flex-col border-b border-line pb-10',
            'picture' => null,
            'body' => '',
            'title' => 'text-[clamp(30px,3.2vw,48px)] leading-[.96] tracking-[-.035em]',
            'introduction' => 'line-clamp-3 text-[15px] italic',
        ],
        'image' => [
            'article' => 'flex flex-col',
            'picture' => 'aspect-[4/3]',
            'body' => 'mt-5',
            'title' => 'text-[clamp(30px,3.2vw,48px)] leading-[.96] tracking-[-.035em]',
            'introduction' => null,
        ],
        default => [
            'article' => 'flex flex-col',
            'picture' => 'aspect-[4/3]',
            'body' => 'mt-5',
            'title' => 'text-[28px] leading-[1.02] tracking-[-.03em]',
            'introduction' => null,
        ],
    };
    $introduction = $article && $style['introduction'] !== null ? $articlePage->introduction($article) : '';
@endphp

{{-- The title link's ::after covers the whole story, picture included, so the picture belongs to and leads to its
     article while the title stays the only link for keyboards and screen readers. --}}
<article {{ $attributes->class(['group/card relative', $style['article']]) }}>
    @if ($style['picture'] !== null)
        <div class="{{ $style['picture'] }} overflow-hidden {{ $article ? '' : $stripes }}">
            @if ($article?->image)
                <x-article-image :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="size-full object-cover" />
            @elseif ($article)
                <x-infographic-placeholder :seed="$article->getKey()" />
            @else
                <span class="text-[11px] font-semibold tracking-[.12em] text-ink/60 uppercase">Bild</span>
            @endif
        </div>
    @endif
    <div class="{{ $style['body'] }}">
        @if ($number)
            <p aria-hidden="true" class="font-display text-[15px] text-primary italic">{{ $number }}</p>
        @endif
        @if ($article && $superblog)
            <h3 class="mt-2 font-display font-normal text-balance wrap-anywhere {{ $style['title'] }}">
                <a href="{{ \App\Support\ArticlePage::url($superblog, $article, $isPreview) }}" class="after:absolute after:inset-0 after:z-1 group-hover/card:underline underline-offset-4">{{ $article->title }}</a>
            </h3>
            @if ($introduction !== '')
                <p class="mt-4 max-w-[440px] leading-relaxed {{ $style['introduction'] }}">{{ $introduction }}</p>
            @endif
            <x-article-date-lines :article="$article" class="mt-4 text-[12px] text-ink/75 wrap-anywhere" />
            <x-preview-edit-link :article="$article" :superblog="$superblog" :is-preview="$isPreview" class="mt-2" />
        @else
            <div class="mt-3 h-7 w-[90%] rounded-[3px] bg-ink/14"></div>
            <div class="mt-2 h-7 w-[60%] rounded-[3px] bg-ink/14"></div>
            <span class="mt-4 block text-[11px] text-ink/60">Tid · Författare</span>
        @endif
    </div>
</article>
