<?php

namespace Tests\Feature\Admin;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Manual articles need a brand link and a link in the text before they are published; drafts can be saved without them. */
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

    public function test_a_link_in_the_text_is_required(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Ingen länk i texten',
            'document' => $this->document(),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasErrors(['links.product.url'])->assertSessionDoesntHaveErrors(['links.brand.url']);
    }

    public function test_a_manual_article_with_a_brand_link_and_a_link_in_the_text_is_published(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Med kundlänkar',
            'document' => $this->document(withProductLink: true),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();

        $article = Article::query()->sole();
        $this->assertSame('published', $article->status);
        // The link in the text was saved as a customer link, with its own link text.
        $this->assertSame(
            [['type' => 'product', 'url' => 'https://kund.example.test/produkt', 'anchor_text' => 'Produkten']],
            $article->articleLinks()->where('type', 'product')->get(['type', 'url', 'anchor_text'])->toArray(),
        );
    }

    public function test_every_link_in_the_text_is_a_customer_link_and_an_article_may_have_several(): void
    {
        [$admin, $superblog] = $this->magazine();
        $document = fn (array $links): string => json_encode(['version' => 1, 'blocks' => [
            ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => self::INTRODUCTION]]],
            ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'runs' => $links],
        ]], JSON_THROW_ON_ERROR);

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Flera länkar',
            'document' => $document([
                ['text' => 'Prova '],
                // Formatting splits one link into several runs; it is still one link.
                ['text' => 'den mjuka ', 'href' => 'https://kund.example.test/lampa'],
                ['text' => 'lampan', 'href' => 'https://kund.example.test/lampa', 'marks' => ['bold']],
                ['text' => ' eller '],
                ['text' => 'stolen', 'href' => 'https://annan-kund.example.test/stol'],
                ['text' => '.'],
            ]),
            'links' => $this->links(),
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();

        $article = Article::query()->sole();
        $this->assertSame('published', $article->status);
        $this->assertSame([
            ['url' => 'https://kund.example.test/lampa', 'anchor_text' => 'den mjuka lampan'],
            ['url' => 'https://annan-kund.example.test/stol', 'anchor_text' => 'stolen'],
        ], $article->articleLinks()->where('type', 'product')->orderBy('id')->get(['url', 'anchor_text'])->toArray());
        // Both render as sponsored links.
        $editor = $this->get(route('admin.superblogs.articles.edit', [$superblog, $article]))->getContent();
        $this->assertStringContainsString('href="https://kund.example.test/lampa" rel="sponsored"', $editor);
        $this->assertStringContainsString('href="https://annan-kund.example.test/stol" rel="sponsored"', $editor);

        // Removing a link from the text removes its customer link on the next save.
        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Flera länkar',
            'document' => $document([
                ['text' => 'Prova '],
                ['text' => 'stolen', 'href' => 'https://annan-kund.example.test/stol'],
                ['text' => '.'],
            ]),
        ])->assertSessionHasNoErrors();
        $this->assertSame(['https://annan-kund.example.test/stol'], $article->articleLinks()->where('type', 'product')->pluck('url')->all());
    }

    public function test_the_brand_link_field_accepts_an_address_without_https(): void
    {
        [$admin, $superblog] = $this->magazine();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Utan https',
            'document' => $this->document(withProductLink: true),
            'links' => ['brand' => ['url' => 'www.kund.example.test', 'anchor_text' => 'Kund AB']],
            'publish_after_save' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('https://www.kund.example.test', Article::query()->sole()->articleLinks()->where('type', 'brand')->value('url'));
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
