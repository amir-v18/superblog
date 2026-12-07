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

    public function test_customer_links_match_regardless_of_scheme_www_and_trailing_slash(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Med olika stavningar',
            'document' => $this->document(withProductLink: true, productHref: 'http://WWW.kund.example.test/produkt/'),
            'links' => [
                'brand' => ['url' => 'www.kund.example.test', 'anchor_text' => 'Kund AB'],
                'product' => ['url' => 'kund.example.test/produkt', 'anchor_text' => 'Produkten'],
            ],
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();

        $article = Article::query()->sole();
        $this->assertSame('published', $article->status);
        $this->assertEqualsCanonicalizing(
            ['https://www.kund.example.test', 'https://kund.example.test/produkt'],
            $article->articleLinks()->pluck('url')->all(),
        );
        $this->assertStringContainsString('rel="sponsored"', $this->get(route('admin.superblogs.articles.edit', [$superblog, $article]))->getContent());

        // The path still matters: another page on the same site is not the product link.
        $this->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Annan sida',
            'document' => $this->document(withProductLink: true, productHref: 'https://kund.example.test/annan'),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasErrors(['links.product.url']);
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

    public function test_a_live_article_stays_live_and_can_be_updated_after_its_customer_links_are_removed(): void
    {
        [$admin, $superblog] = $this->magazine();
        $superblog->update(['status' => 'published', 'domain' => 'kundlankar.example.test']);
        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Live med kundlänkar',
            'document' => $this->document(withProductLink: true),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();
        $article = Article::query()->sole();

        // The customer leaves: links gone from the article, then an edit is published from the editor and from Innehåll.
        $article->articleLinks()->delete();
        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Live utan kundlänkar',
            'document' => $this->document(),
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('published', $article->fresh()->status);
        $this->assertSame('Live utan kundlänkar', $article->fresh()->published_snapshot['title']);

        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Uppdaterad i Innehåll',
            'document' => $this->document(),
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.superblogs.articles.publish-selected', $superblog))
            ->assertSessionHas('status', fn (string $message): bool => str_contains($message, '1 artikel uppdaterades'));
        $this->assertSame('Uppdaterad i Innehåll', $article->fresh()->published_snapshot['title']);

        // Once withdrawn, going live again needs both links.
        $article->fresh()->forceFill(['status' => 'draft'])->save();
        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertSessionHasErrors(['links.product.url', 'links.brand.url']);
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

    private function document(bool $withProductLink = false, string $productHref = 'https://kund.example.test/produkt'): string
    {
        $blocks = [['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => self::INTRODUCTION]]]];
        if ($withProductLink) {
            $blocks[] = ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'runs' => [
                ['text' => 'Prova '],
                ['text' => 'Produkten', 'href' => $productHref],
                ['text' => ' i dag.'],
            ]];
        }

        return json_encode(['version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR);
    }
}
