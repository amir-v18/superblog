<?php

namespace App\Services;

use App\Contracts\ArticleRewriteProvider;
use App\Models\Article;
use App\Support\ArticleContentDocument;
use App\Support\ArticleHtmlSanitizer;
use App\Support\ArticleRewriteContract;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArticleRewriteService
{
    public function __construct(
        private readonly ArticleRewriteProvider $provider,
        private readonly ArticleHtmlSanitizer $htmlSanitizer,
        private readonly ArticleContentDocument $documents,
    ) {}

    /** @return array{title: string, image_keywords: string, document: array{version: int, blocks: list<array<string, mixed>>}} */
    public function rewrite(string $sourceTitle, string $sourceHtml): array
    {
        $plainText = trim(html_entity_decode(strip_tags($this->htmlSanitizer->sanitize($sourceHtml)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plainText === '') {
            throw ValidationException::withMessages(['ai' => 'RSS-källan innehåller ingen läsbar artikeltext.']);
        }

        $output = $this->provider->rewrite($sourceTitle, $plainText);
        $title = trim((string) ($output['title'] ?? ''));
        $introduction = trim((string) ($output['introduction'] ?? ''));
        if ($title === '' || $introduction === '') {
            throw ValidationException::withMessages(['ai' => 'Omskrivningen saknar rubrik eller introduktion.']);
        }

        $blocks = [$this->textBlock('introduction', $introduction)];
        foreach (($output['sections'] ?? []) as $section) {
            $heading = trim((string) ($section['heading'] ?? ''));
            if ($heading === '') {
                throw ValidationException::withMessages(['ai' => 'Omskrivningen innehåller en tom huvudrubrik.']);
            }
            $blocks[] = $this->headingBlock(2, $heading);
            $this->appendContentBlocks($blocks, $section);

            foreach (($section['subsections'] ?? []) as $subsection) {
                $subheading = trim((string) ($subsection['heading'] ?? ''));
                if ($subheading === '') {
                    throw ValidationException::withMessages(['ai' => 'Omskrivningen innehåller en tom underrubrik.']);
                }
                $blocks[] = $this->headingBlock(3, $subheading);
                $this->appendContentBlocks($blocks, $subsection);
            }
        }

        return [
            'title' => $title,
            'meta_title' => ArticleRewriteContract::metaText($output['meta_title'] ?? null, Article::META_TITLE_MAX),
            'meta_description' => ArticleRewriteContract::metaText($output['meta_description'] ?? null, Article::META_DESCRIPTION_MAX),
            // English search words for a royalty-free photo; empty when the provider gave none.
            'image_keywords' => Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($output['image_keywords'] ?? '')) ?? ''), 100, ''),
            'document' => $this->documents->validate(['version' => ArticleContentDocument::VERSION, 'blocks' => $blocks]),
        ];
    }

    /** @param list<array<string, mixed>> $blocks @param array<string, mixed> $section */
    private function appendContentBlocks(array &$blocks, array $section): void
    {
        foreach (($section['paragraphs'] ?? []) as $paragraph) {
            $paragraph = trim((string) $paragraph);
            if ($paragraph !== '') {
                $blocks[] = $this->textBlock('paragraph', $paragraph);
            }
        }

        foreach (['bullet_items' => 'bullet', 'numbered_items' => 'numbered'] as $field => $style) {
            $items = array_values(array_filter(array_map(fn ($item): string => trim((string) $item), $section[$field] ?? []), fn (string $item): bool => $item !== ''));
            if ($items !== []) {
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'list',
                    'style' => $style,
                    'items' => array_map(fn (string $item): array => ['id' => (string) Str::uuid(), 'runs' => [['text' => $item]]], $items),
                ];
            }
        }
    }

    /** @return array<string, mixed> */
    private function textBlock(string $type, string $text): array
    {
        return ['id' => (string) Str::uuid(), 'type' => $type, 'runs' => [['text' => $text]]];
    }

    /** @return array<string, mixed> */
    private function headingBlock(int $level, string $text): array
    {
        return ['id' => (string) Str::uuid(), 'type' => 'heading', 'level' => $level, 'runs' => [['text' => $text]]];
    }
}
