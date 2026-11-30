<?php

namespace App\Contracts;

interface ArticleRewriteProvider
{
    /** @return array{title: string, introduction: string, sections: list<array<string, mixed>>} */
    public function rewrite(string $sourceTitle, string $sourceText): array;
}
