<?php

namespace App\Support;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use Illuminate\Validation\ValidationException;

/** The rules an article must meet before it goes live, shared by every publication path. */
class ArticlePublicationCheck
{
    public const MIN_INTRODUCTION_LENGTH = 50;

    public function __construct(
        private readonly ArticleHtmlSanitizer $htmlSanitizer,
        private readonly ArticleContentStructure $contentStructure,
        private readonly ArticleContentDocument $documents,
        private readonly ArticleContentHtmlRenderer $renderer,
    ) {}

    /**
     * Every path that takes an article live runs these checks: the editor's publish buttons, Publicera and
     * automatic publishing of RSS articles. A failed check throws a ValidationException naming the problem.
     */
    public function ensure(Article $article): void
    {
        if ($article->source_type === 'rss' && ! in_array($article->ai_status, ['not_required', 'ready'], true)) {
            throw ValidationException::withMessages(['ai' => 'Artikeln kan inte publiceras innan AI-omskrivningen är klar.']);
        }

        // An image the editor added in this same save replaces the pending automatic one.
        if ($article->aiPipelineStatus() === 'image' && ! $article->image()->exists()) {
            throw ValidationException::withMessages(['ai' => 'AI-bilden skapas fortfarande. Vänta en stund och försök igen.']);
        }

        if ($article->content_format === ArticleContentFormat::BlocksV1) {
            $document = $this->documents->readFrom($article);
            $this->validateImageReferences($article, $document ?? []);
            // A page (Om oss, Kontakt, Integritetspolicy) has no card or search snippet, so its first paragraph may be short.
            if ($article->page === null) {
                $this->ensureIntroductionIsLongEnough($this->renderer->introductionText($document ?? []));
            }
            $this->ensureCustomerLinksArePresent($article, $this->documentHrefs($document ?? []));

            return;
        }

        $safeContent = $this->htmlSanitizer->sanitize($article->content);
        if (! $this->htmlSanitizer->hasText($safeContent)) {
            throw ValidationException::withMessages(['content' => 'Artikeltexten måste innehålla läsbar text.']);
        }
        $this->ensureValidContentStructure($article, $safeContent);
        $this->ensureIntroductionIsLongEnough($this->htmlSanitizer->firstParagraphText($safeContent));
        preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/i', $safeContent, $matches);
        $this->ensureCustomerLinksArePresent($article, array_map(fn (string $href): string => html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[2]));
    }

    /**
     * Manual articles are customer content: they need a brand link (Källor) and a product/service link placed in
     * the text before they go live (decided 4 December 2026). Checked on every path that takes an article live.
     * An article that is already live may be updated without them, for example after a customer's links were
     * removed: it stays published until someone withdraws it (decided 7 December 2026).
     *
     * @param  list<string>  $bodyHrefs
     */
    private function ensureCustomerLinksArePresent(Article $article, array $bodyHrefs): void
    {
        if ($article->source_type !== 'manual' || $article->status === 'published') {
            return;
        }

        $links = $article->articleLinks()->get();
        $filled = fn ($link): bool => $link && trim((string) $link->url) !== '' && trim((string) $link->anchor_text) !== '';
        $errors = [];

        // At least one customer link must be in the text; an article may have several.
        $inText = $links->filter(fn ($link): bool => in_array($link->type, ['product', 'service'], true) && $filled($link))
            ->contains(fn ($link): bool => collect($bodyHrefs)->contains(fn ($href): bool => CustomerUrl::same((string) $href, (string) $link->url)));
        if (! $inText) {
            $errors['links.product.url'] = 'Lägg till minst en kundlänk i texten innan artikeln publiceras: markera text och välj ”Infoga länk”.';
        }

        if (! $filled($links->firstWhere('type', 'brand'))) {
            $errors['links.brand.url'] = 'Ange varumärkets webbadress och länktext under Kundlänkar innan artikeln publiceras.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array{version?: int, blocks?: list<array<string, mixed>>}  $document
     * @return list<string>
     */
    private function documentHrefs(array $document): array
    {
        $hrefs = [];
        foreach ($document['blocks'] ?? [] as $block) {
            $runs = $block['runs'] ?? [];
            foreach ($block['items'] ?? [] as $item) {
                $runs = [...$runs, ...($item['runs'] ?? [])];
            }
            foreach ($runs as $run) {
                if (isset($run['href'])) {
                    $hrefs[] = (string) $run['href'];
                }
            }
        }

        return $hrefs;
    }

    /**
     * The introduction becomes the meta description and the card teaser, so a published article needs a real one
     * (decided 3 December 2026). Checked on every publication path, including updates of live articles.
     */
    private function ensureIntroductionIsLongEnough(string $introduction): void
    {
        $length = mb_strlen(trim(preg_replace('/\s+/u', ' ', $introduction) ?? ''));

        if ($length < self::MIN_INTRODUCTION_LENGTH) {
            throw ValidationException::withMessages(['introduction' => 'Inledningen måste vara minst '.self::MIN_INTRODUCTION_LENGTH." tecken innan artikeln publiceras (nu {$length})."]);
        }
    }

    private function ensureValidContentStructure(Article $article, string $content): void
    {
        $message = $this->contentStructure->error($content);

        if ($message !== null) {
            throw ValidationException::withMessages(['content' => 'Artikel ”'.$article->title.'”: '.$message]);
        }
    }

    /** @param  array<string, mixed>  $document */
    private function validateImageReferences(Article $article, array $document): void
    {
        foreach ($this->documents->validate($document)['blocks'] as $block) {
            if ($block['type'] === 'image'
                && ! $article->image()->whereKey($block['media_id'])->exists()) {
                throw ValidationException::withMessages(['document' => 'Bilden måste tillhöra den här artikeln.']);
            }
        }
    }
}
