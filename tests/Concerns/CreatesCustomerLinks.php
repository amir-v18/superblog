<?php

namespace Tests\Concerns;

use App\Models\Article;
use Illuminate\Support\Str;

/**
 * Manual articles need a brand link and a product link that is placed in the body before they can be published.
 */
trait CreatesCustomerLinks
{
    private const CUSTOMER_BRAND_URL = 'https://kund.example.test';

    private const CUSTOMER_PRODUCT_URL = 'https://kund.example.test/produkt';

    /** @return array{brand: array{url: string, anchor_text: string}, product: array{url: string, anchor_text: string}} */
    private function customerLinks(): array
    {
        return [
            'brand' => ['url' => self::CUSTOMER_BRAND_URL, 'anchor_text' => 'Kundens varumärke'],
            'product' => ['url' => self::CUSTOMER_PRODUCT_URL, 'anchor_text' => 'Kundens produkt'],
        ];
    }

    private function addCustomerLinks(Article $article): Article
    {
        $links = $this->customerLinks();
        $article->articleLinks()->createMany([
            ['type' => 'brand', ...$links['brand']],
            ['type' => 'product', ...$links['product']],
        ]);

        return $article;
    }

    private function customerProductLinkHtml(): string
    {
        return '<p>Läs mer om <a href="'.self::CUSTOMER_PRODUCT_URL.'">Kundens produkt</a>.</p>';
    }

    /** @return array<string, mixed> */
    private function customerProductLinkBlock(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => 'paragraph',
            'runs' => [
                ['text' => 'Läs mer om '],
                ['text' => 'Kundens produkt', 'href' => self::CUSTOMER_PRODUCT_URL],
                ['text' => '.'],
            ],
        ];
    }
}
