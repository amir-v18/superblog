<?php

namespace App\Contracts;

interface ArticleImageProvider
{
    /** Returns the raw bytes of one generated landscape image (JPEG, PNG or WebP). */
    public function generate(string $prompt): string;
}
