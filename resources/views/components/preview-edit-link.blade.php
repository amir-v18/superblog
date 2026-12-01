@props(['article', 'superblog', 'isPreview' => false])

{{-- Only in the builder's authorized preview, never on public pages. target="_top" leaves the preview iframe so the
     editor opens as a full page; the edit route checks access again. --}}
@if ($isPreview)
    <a href="{{ route('admin.superblogs.articles.edit', [$superblog, $article]) }}" target="_top" data-preview-edit-link aria-label="Redigera {{ $article->title }}"
       {{ $attributes->class('inline-flex w-fit items-center gap-1 rounded-full border border-ink/25 bg-paper px-2 py-0.5 font-body text-[11px] font-semibold tracking-normal text-ink normal-case hover:border-primary hover:text-primary') }}>
        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-3" xmlns="http://www.w3.org/2000/svg"><path d="m13.5 3.5 3 3L7 16H4v-3l9.5-9.5Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6"/></svg>
        Redigera
    </a>
@endif
