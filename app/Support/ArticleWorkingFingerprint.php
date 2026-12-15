<?php

namespace App\Support;

use App\Models\Article;

class ArticleWorkingFingerprint
{
    public function for(Article $article): string
    {
        $article->loadMissing(['articleLinks', 'image']);
        $contentFormat = $article->content_format;

        return hash('sha256', json_encode([
            'title' => $article->title,
            'slug' => $article->slug,
            'content' => $article->content,
            'content_format' => $contentFormat instanceof \BackedEnum ? $contentFormat->value : $contentFormat,
            'article_links' => $article->articleLinks->map(fn ($link): array => [$link->type, $link->url, $link->anchor_text])->values()->all(),
            'image' => $article->image ? [$article->image->path, $article->image->alt_text] : null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
