<?php

namespace Tests\Feature\Admin;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Manual articles need both customer links before they are published; drafts can be saved without them. */
class CustomerLinkPublicationTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    private const INTRODUCTION = 'An introduction that is comfortably longer than the fifty character minimum.';

    public function test_a_manual_article_without_customer_links_is_saved_as_a_draft_but_not_published(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Utan kundlänkar',
            'document' => $this->document(),
            'publish_after_save' => '1',
        ])->assertSessionHasErrors(['links.product.url', 'links.brand.url']);
        $this->assertSame(0, Article::query()->count(), 'A failed publish does not keep a half-saved article.');

        $this->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Utan kundlänkar',
            'document' => $this->document(),
        ])->assertSessionHasNoErrors();
        $article = Article::query()->sole();

        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertSessionHasErrors(['links.product.url', 'links.brand.url']);
        $this->assertSame('draft', $article->fresh()->status);
    }

    public function test_the_product_link_must_be_placed_in_the_text(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Produktlänk saknas i texten',
            'document' => $this->document(),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasErrors(['links.product.url'])->assertSessionDoesntHaveErrors(['links.brand.url']);
    }

    public function test_a_manual_article_with_both_customer_links_is_published(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Med kundlänkar',
            'document' => $this->document(withProductLink: true),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('published', Article::query()->sole()->status);
    }

    public function test_innehall_batch_publication_skips_a_manual_article_without_customer_links(): void
    {
        [$admin, $superblog] = $this->magazine();
        $superblog->update(['status' => 'published', 'domain' => 'kundlankar.example.test']);
        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Utkast utan länkar',
            'document' => $this->document(),
        ]);
        $article = Article::query()->sole();
        $article->update(['is_selected_for_publication' => true]);

        $this->post(route('admin.superblogs.articles.publish-selected', $superblog))->assertRedirect();

        $this->assertSame('draft', $article->fresh()->status);
    }

    /** @return array{0: User, 1: Superblog} */
    private function magazine(): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);

        return [$admin, $this->makeSuperblog($admin)];
    }

    private function links(): array
    {
        return [
            'brand' => ['url' => 'https://kund.example.test', 'anchor_text' => 'Kund AB'],
            'product' => ['url' => 'https://kund.example.test/produkt', 'anchor_text' => 'Produkten'],
        ];
    }

    private function document(bool $withProductLink = false): string
    {
        $blocks = [['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => self::INTRODUCTION]]]];
        if ($withProductLink) {
            $blocks[] = ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'runs' => [
                ['text' => 'Prova '],
                ['text' => 'Produkten', 'href' => 'https://kund.example.test/produkt'],
                ['text' => ' i dag.'],
            ]];
        }

        return json_encode(['version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }
}
