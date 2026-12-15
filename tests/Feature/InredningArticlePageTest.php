<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Media;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticleContentDocument;
use App\Support\PublicSite;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * The Inredning article page: the article text as rendered for every template, with the shared sources box, links
 * and byline, inside the Inredning frame, name and footer.
 */
class InredningArticlePageTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_a_published_rss_article_has_the_inredning_page_with_its_seo_byline_and_sources(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $article = $this->rssArticle($superblog);

        $html = $this->publicArticle($superblog, $article);

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('RSS story title</h1>', $html);
        $this->assertStringContainsString('<title>RSS story title</title>', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('<meta name="description" content="Första stycket i artikeln om hösten.">', $html);
        $this->assertStringContainsString('<link rel="canonical"', $html);
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringNotContainsString('<meta name="robots"', $html);
        $this->assertStringContainsString('data-theme="papper"', $html);

        // An RSS article without its own byline is the magazine's, never the feed author's.
        $this->assertStringContainsString('Av <span class="text-ink">Redaktionen på '.e($superblog->name).'</span>', $html);
        $this->assertStringNotContainsString('Flödets författare', $html);
        $this->assertStringContainsString('AI-bearbetad från källmaterial', $html);
        $this->assertStringContainsString('<aside aria-labelledby="sources-heading"', $html);
        $this->assertStringContainsString('https://news.example.test/original-story', $html);

        // The name and "← Förstasidan" lead back to the magazine's front page.
        $this->assertSame(2, substr_count($html, 'href="'.PublicSite::homeUrl($superblog).'"'));
        $this->assertStringNotContainsString('<script>alert', $html);
        foreach (['data-account-link', 'data-preview-edit-link', 'Logga in', 'Prenumerera', 'Instagram', 'Advertisement'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    public function test_several_links_in_the_text_and_the_brand_link_use_the_shared_parts(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $productUrl = 'https://kund.example.test/produkt';
        $article = $this->manualArticle($superblog, 'Linked story', '<p>Inledning med en <a href="https://example.test/en">första länk</a>, en <a href="https://example.test/tva">andra länk</a> och <a href="'.$productUrl.'">Produkten</a>.</p><h2>Mer</h2><ul><li><a href="https://example.test/tre">tredje länk</a></li></ul>', publish: false);
        $article->articleLinks()->createMany([
            ['type' => 'brand', 'url' => 'https://kund.example.test', 'anchor_text' => 'Kund AB'],
            ['type' => 'product', 'url' => $productUrl, 'anchor_text' => 'Produkten'],
        ]);
        $article = $this->snapshotPublishedArticle($article->fresh());

        $html = $this->publicArticle($superblog, $article);
        $body = $this->part($html, '<div class="article-body');

        // The text is printed as rendered, so every link keeps its place and the shared body style.
        foreach (['https://example.test/en">första länk</a>', 'https://example.test/tva">andra länk</a>', 'https://example.test/tre">tredje länk</a>'] as $link) {
            $this->assertStringContainsString($link, $body);
        }
        $this->assertStringContainsString('<a href="'.$productUrl.'" rel="sponsored">Produkten</a>', $body);
        $this->assertStringContainsString('<h2>Mer</h2>', $body);

        $sources = $this->part($html, '<aside aria-labelledby="sources-heading"');
        $this->assertStringContainsString('Varumärkets webbplats:', $sources);
        // It leaves the magazine, so it opens in a new tab with noopener; screen readers hear that it does.
        $this->assertMatchesRegularExpression('#<a href="https://kund.example.test" target="_blank" rel="sponsored noopener"[^>]*>Kund AB<span class="sr-only"> \(öppnas i en ny flik\)</span></a>#', $sources);
        $this->assertStringNotContainsString('AI-bearbetad', $html);
    }

    public function test_the_image_is_shown_once_above_the_text_or_inside_it(): void
    {
        [, $superblog] = $this->inredningMagazine('published');

        // An older article: its image goes above the text.
        $older = $this->manualArticle($superblog, 'Older story', '<p>Text.</p>', publish: false);
        $this->addImage($older, 'En sjö i dimma');
        $html = $this->publicArticle($superblog, $this->snapshotPublishedArticle($older->fresh()));
        $this->assertStringContainsString('<figure class="mt-12">', $html);
        $this->assertSame(1, substr_count($html, 'alt="En sjö i dimma"'));

        // A structured article with the image in its text: no second copy above it.
        $structured = $this->manualArticle($superblog, 'Structured story', '', publish: false);
        $image = $this->addImage($structured, 'Ett fält i solnedgång');
        app(ArticleContentDocument::class)->storeOn($structured, ['version' => 1, 'blocks' => [
            ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => 'En ingress som är lång nog att publiceras som inledning.']]],
            ['id' => (string) Str::uuid(), 'type' => 'image', 'media_id' => $image->getKey(), 'caption' => ''],
        ]]);
        $structured->save();
        $html = $this->publicArticle($superblog, $this->snapshotPublishedArticle($structured->fresh()));
        $this->assertStringNotContainsString('<figure class="mt-12">', $html);
        $this->assertSame(1, substr_count($html, 'alt="Ett fält i solnedgång"'));
    }

    public function test_a_found_photo_shows_its_credit_under_the_image_above_the_text(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $article = $this->manualArticle($superblog, 'Photo story', '<p>Text.</p>', publish: false);
        $this->addImage($article, 'En färja i hamn')->update(['source_name' => 'Pexels', 'credit_name' => 'Anna Berg']);

        $html = $this->publicArticle($superblog, $this->snapshotPublishedArticle($article->fresh()));
        $figure = $this->part($html, '<figure class="mt-12">');

        // Only the source is named under the photo, linked to Pexels (no photo page stored here); the photographer stays unseen.
        $this->assertStringContainsString('<small data-photo-credit>Foto: <a href="https://www.pexels.com" target="_blank" rel="nofollow noopener">Pexels</a></small>', $figure);
        $this->assertStringNotContainsString('Anna Berg', $html);
        $this->assertStringNotContainsString('data-ai-image-label', $figure);

        // An uploaded image has no credit.
        $upload = $this->manualArticle($superblog, 'Upload story', '<p>Text.</p>', publish: false);
        $this->addImage($upload, 'En egen bild');
        $html = $this->publicArticle($superblog, $this->snapshotPublishedArticle($upload->fresh()));
        $this->assertStringNotContainsString('data-photo-credit', $html);
    }

    public function test_the_byline_is_never_made_up_and_long_names_can_break(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $superblog->update(['name' => str_repeat('Långtmagasinsnamn', 6)]);
        $longAuthor = 'Redaktionen på '.str_repeat('Långtmagasinsnamn', 6);
        $article = $this->manualArticle($superblog, 'Bylined story', '<p>Text.</p>', author: $longAuthor);

        $html = $this->publicArticle($superblog, $article);

        $this->assertStringContainsString('<span class="min-w-0 wrap-anywhere">Av <span class="text-ink">'.$longAuthor.'</span></span>', $html);
        $this->assertMatchesRegularExpression('/<h1 class="[^"]*wrap-anywhere[^"]*">/', $html);
        $this->assertMatchesRegularExpression('/<p class="[^"]*wrap-anywhere[^"]*">\s*<a href="[^"]*"[^>]*>'.$superblog->name.'<\/a>/', $html);
        $this->assertMatchesRegularExpression('/<p class="[^"]*wrap-anywhere[^"]*">'.$superblog->name.'<\/p>/', $html);
        $this->assertMatchesRegularExpression('/<small class="[^"]*wrap-anywhere[^"]*">/', $html);

        // Without a byline the page shows what the article page data gives, and nothing else.
        $plain = $this->manualArticle($superblog, 'Plain story', '<p>Text.</p>');
        $html = $this->publicArticle($superblog, $plain);
        $this->assertSame(1, substr_count($html, 'Av <span class="text-ink">'));
        $this->assertStringContainsString('Av <span class="text-ink">Redaktionen på '.e($superblog->name).'</span>', $html);
    }

    public function test_the_preview_article_page_is_hidden_from_search_and_stays_in_the_preview(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('draft');
        $article = $this->manualArticle($superblog, 'Draft story', '<p>Text.</p>', status: 'draft');

        $html = $this->actingAs($admin)->get(route('admin.superblogs.preview.article', [$superblog, $article]))
            ->assertOk()
            ->assertViewIs('templates.inredning.article')
            ->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('data-preview-edit-link', $html);
        $this->assertStringContainsString('href="'.route('admin.superblogs.articles.edit', [$superblog, $article]).'"', $html);
        $this->assertSame(2, substr_count($html, 'href="'.route('admin.superblogs.preview', $superblog).'"'));
    }

    public function test_a_published_article_shows_its_published_version_not_a_later_draft(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $article = $this->manualArticle($superblog, 'Live title', '<p>Den publicerade texten.</p>');
        $article->update(['title' => 'Draft title', 'content' => '<p>Ett opublicerat utkast.</p>']);
        $this->assertSame('Draft title', $article->fresh()->title);

        $html = $this->publicArticle($superblog, $article->fresh());

        $this->assertStringContainsString('Live title</h1>', $html);
        $this->assertStringContainsString('Den publicerade texten.', $html);
        $this->assertStringNotContainsString('Draft title', $html);
        $this->assertStringNotContainsString('opublicerat utkast', $html);
    }

    public function test_every_theme_draws_the_article_page(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $article = $this->manualArticle($superblog, 'Themed story', '<p>Text.</p>');

        foreach (Theme::NAMES as $theme) {
            $superblog->update(['settings' => ['theme' => ['name' => $theme]]]);

            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->publicArticle($superblog, $article));
        }
    }

    /** @return array{User, Superblog} */
    private function inredningMagazine(string $status): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-inredning'])->save();
        $superblog->update(['status' => $status, 'domain' => 'inredning.test']);

        return [$admin, $superblog];
    }

    private function manualArticle(Superblog $superblog, string $title, string $content, string $status = 'published', ?string $author = null, bool $publish = true): Article
    {
        $article = $superblog->articles()->create([
            'title' => $title,
            'slug' => Str::slug($title),
            'author_name' => $author,
            'content' => $content,
            'source_type' => 'manual',
            'status' => $status,
            'is_selected_for_publication' => true,
            'published_at' => $status === 'published' ? now()->subHour() : null,
        ]);

        return $publish ? $this->snapshotPublishedArticle($article) : $article;
    }

    private function rssArticle(Superblog $superblog): Article
    {
        $source = $superblog->rssSources()->create(['name' => 'Exempelflöde', 'url' => 'https://feeds.example.test/rss.xml', 'is_active' => true]);
        $item = $source->rssItems()->create([
            'title' => 'Originalrubrik',
            'url' => 'https://news.example.test/original-story',
            'author' => 'Flödets författare',
            'content' => 'Originaltext.',
        ]);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'RSS story title',
            'slug' => 'rss-story-title',
            'content' => '<p>Första stycket i artikeln om hösten.</p><p>Andra stycket.</p><script>alert("x")</script>',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subHour(),
        ]);

        return $this->snapshotPublishedArticle($article);
    }

    private function addImage(Article $article, string $alt): Media
    {
        return $article->image()->create([
            'path' => "articles/{$article->getKey()}/cover.jpg",
            'filename' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'alt_text' => $alt,
        ]);
    }

    private function publicArticle(Superblog $superblog, Article $article): string
    {
        return $this->get(route('public.superblogs.articles.show', [$superblog, $article]))
            ->assertOk()
            ->assertViewIs('templates.inredning.article')
            ->getContent();
    }

    /** One part of the page, from its opening tag to the matching closing tag of the same name. */
    private function part(string $html, string $opening): string
    {
        $tag = substr(strtok($opening, ' '), 1);
        $this->assertSame(1, preg_match('#'.preg_quote($opening, '#').'.*?</'.$tag.'>#s', $html, $match), "Missing {$opening}");

        return $match[0];
    }
}
