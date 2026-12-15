<?php

namespace App\Contracts;

interface StockPhotoProvider
{
    /** The service's name as shown in the credit line, e.g. "Pexels". */
    public function name(): string;

    /**
     * Landscape photos for $query, best match first; empty when the service has no key, fails or finds nothing.
     * $locale is "en" for the AI's English search words or "sv" for a Swedish title.
     *
     * @return list<array{download_url: string, page_url: string, credit_name: string, credit_url: string, alt: string}>
     */
    public function search(string $query, string $locale): array;
}
