<?php

namespace Tests\Feature\Admin;

use App\Enums\ArticleContentFormat;
use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Support\RssFeedDnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RssFetchingAndItemsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_fetch_imports_original_content_and_repeated_fetch_does_not_duplicate_items(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'fetch-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $this->allowPublicFeedHost();
        Http::fake(['*' => Http::response($this->feed(), 200)]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertRedirect(route('admin.superblogs.rss-sources.index', $superblog))
            ->assertSessionHas('status', 'Hämtningen är klar. 1 ny artikel lades till i Innehåll.')
            ->assertSessionHas('status_link_url', route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertSessionHas('status_link_label', 'Visa i Innehåll');

        $item = $source->rssItems()->firstOrFail();
        $this->assertSame('A story', $item->title);
        $this->assertSame('The original feed body', $item->content);
        $this->assertSame('A short summary', $item->summary);
        $this->assertNotNull($source->fresh()->last_fetched_at);

        $article = Article::query()->where('rss_item_id', $item->getKey())->firstOrFail();
        $this->assertSame($superblog->getKey(), $article->superblog_id);
        $this->assertSame('rss', $article->source_type);
        $this->assertSame(ArticleContentFormat::LegacyHtml, $article->content_format);
        $this->assertSame('draft', $article->status);
        $this->assertFalse($article->is_selected_for_publication);
        $this->assertSame('queued', $article->ai_status);
        $this->assertSame('<p>The original feed body</p>', $article->content);
        $this->assertSame('The original feed body', $item->fresh()->content);

        // A user's Innehåll choice belongs to the Article and must survive a later refetch.
        $article->update(['is_selected_for_publication' => false]);

        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertSessionHas('status', 'Hämtningen är klar. 0 nya artiklar lades till i Innehåll.');

        $this->assertDatabaseCount('rss_items', 1);
        $this->assertDatabaseCount('articles', 1);
        $this->assertFalse($article->fresh()->is_selected_for_publication);
        Queue::assertPushed(RewriteRssArticle::class, 1);
    }

    public function test_fetch_quantity_limits_new_items_and_existing_items_do_not_use_the_limit(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'quantity-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $this->allowPublicFeedHost();
        Http::fake(['*' => Http::response($this->feedWithItems(4), 200)]);

        $this->actingAs($staff)
            ->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'floden']))
            ->assertOk()
            ->assertSee('Hämta högst antal artiklar för News feed')
            ->assertSee('value="5"', false)
            ->assertSee('max="500"', false);

        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]), ['quantity' => 2])
            ->assertSessionHas('status', 'Hämtningen är klar. 2 nya artiklar lades till i Innehåll.');
        $this->assertDatabaseCount('rss_items', 2);
        $this->assertDatabaseCount('articles', 2);
        Queue::assertPushed(RewriteRssArticle::class, 2);

        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]), ['quantity' => 2])
            ->assertSessionHas('status', 'Hämtningen är klar. 2 nya artiklar lades till i Innehåll.');

        $this->assertDatabaseCount('rss_items', 4);
        $this->assertDatabaseCount('articles', 4);
        Queue::assertCount(4);
    }

    public function test_invalid_fetch_quantities_are_rejected_before_a_feed_request(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'invalid-quantity-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        Http::preventStrayRequests();

        foreach ([0, 501, 'five'] as $quantity) {
            $this->actingAs($staff)
                ->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]), ['quantity' => $quantity])
                ->assertSessionHasErrors('quantity');
        }

        $this->assertDatabaseCount('rss_items', 0);
        Http::assertNothingSent();
    }

    public function test_automatic_rss_article_creation_sanitizes_a_copy_and_keeps_the_source_snapshot(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'rss-sanitizer-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $originalContent = '<p>Feed <strong>bold</strong><script>alert("xss")</script><a href="javascript:alert(1)">link</a></p>';
        $this->allowPublicFeedHost();
        Http::fake(['*' => Http::response($this->feed($originalContent), 200)]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertSessionHasNoErrors();

        $item = $source->rssItems()->firstOrFail();
        $article = Article::query()->where('rss_item_id', $item->getKey())->firstOrFail();

        $this->assertSame($originalContent, $item->content);
        $this->assertSame('<p>Feed <strong>bold</strong><a>link</a></p>', $article->content);
    }

    public function test_invalid_or_private_feed_targets_are_rejected_without_a_request(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'private-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog, 'http://127.0.0.1/feed.xml');
        Http::preventStrayRequests();

        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertRedirect(route('admin.superblogs.rss-sources.index', $superblog))
            ->assertSessionHas('error', 'Flödets adress pekar på ett privat eller reserverat nätverk. Använd en offentlig adress.');

        $metadataHost = $this->makeSource($superblog, 'http://metadata.google.internal/latest/meta-data/');
        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $metadataHost]))
            ->assertSessionHas('error', 'Flödets adress är inte tillåten. Använd en offentlig adress som börjar med http:// eller https://.');

        $this->mock(RssFeedDnsResolver::class)
            ->shouldReceive('resolve')
            ->with('private.example.com')
            ->andReturn(['169.254.169.254']);
        $privateDns = $this->makeSource($superblog, 'https://private.example.com/feed.xml');
        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $privateDns]))
            ->assertSessionHas('error', 'Flödets adress pekar på ett privat eller reserverat nätverk. Använd en offentlig adress.');

        Http::assertNothingSent();
    }

    public function test_malformed_feed_and_network_failure_show_safe_errors(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'failure-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $this->allowPublicFeedHost();
        Http::fake(['*' => Http::response('<rss><channel><item>', 200)]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertSessionHas('error', 'Flödet innehåller felaktig XML. Kontrollera adressen eller kontakta den som publicerar flödet.');

        Http::fake(['*' => Http::failedConnection()]);

        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertSessionHas('error', 'Flödet kunde inte hämtas: adressen svarade inte. Kontrollera adressen och försök igen.');
        $this->assertDatabaseCount('rss_items', 0);
    }

    public function test_large_and_non_feed_responses_are_rejected(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'large-feed-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $this->allowPublicFeedHost();
        Http::fake([
            '*' => Http::sequence()
                ->push('', 200, ['Content-Length' => '2097153'])
                ->push('<html><body>not a feed</body></html>', 200),
        ]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertSessionHas('error', 'Flödet kunde inte hämtas: det är större än tillåtna 2 MB. Kontrollera att adressen pekar på ett RSS-flöde.');

        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))
            ->assertSessionHas('error', 'Adressen svarar inte med ett RSS- eller Atom-flöde. Kontrollera att du har angett flödets adress.');
        $this->assertDatabaseCount('rss_items', 0);
    }

    public function test_users_cannot_fetch_or_view_items_for_unassigned_or_other_superblogs(): void
    {
        $owner = $this->makeUser();
        $staff = $this->makeUser();
        $allowed = $this->makeSuperblog($owner, 'allowed-rss-blog');
        $other = $this->makeSuperblog($owner, 'other-rss-blog');
        $allowed->staff()->attach($staff->getKey());
        $source = $this->makeSource($other);
        $item = $source->rssItems()->create(['title' => 'Private story', 'url' => 'https://news.example/story']);

        $this->actingAs($staff)
            ->get(route('admin.superblogs.rss-sources.items.index', [$allowed, $source]))
            ->assertNotFound();
        $this->post(route('admin.superblogs.rss-sources.fetch', [$allowed, $source]))
            ->assertNotFound();
        $this->get(route('admin.superblogs.rss-sources.items.index', [$other, $source]))
            ->assertForbidden();
        $this->delete(route('admin.superblogs.rss-sources.items.destroy', [$other, $source, $item]))
            ->assertForbidden();
        $this->get(route('admin.superblogs.rss-sources.items.clear', [$other, $source]))
            ->assertForbidden();
        $this->delete(route('admin.superblogs.rss-sources.items.clear.destroy', [$other, $source]))
            ->assertForbidden();

        $this->assertDatabaseHas('rss_items', ['id' => $item->getKey()]);
    }

    public function test_item_deletion_preserves_published_article_and_only_detaches_the_rss_item(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'items-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $item = $source->rssItems()->create([
            'title' => 'Story title',
            'url' => 'https://news.example/story?a=1&b=2',
            'summary' => 'Story summary',
        ]);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Article title',
            'slug' => 'article-title',
            'content' => 'Transformed article',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDay(),
        ]);
        $originalAttributes = $article->fresh()->getAttributes();

        $this->actingAs($staff)
            ->get(route('admin.superblogs.rss-sources.items.index', [$superblog, $source]))
            ->assertOk()
            ->assertSee('Story title')
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false)
            ->assertSee('Story summary');

        $this->get(route('admin.superblogs.rss-sources.items.delete', [$superblog, $source, $item]))
            ->assertOk()
            ->assertSee('En artikel som skapats från den finns kvar.');

        $this->delete(route('admin.superblogs.rss-sources.items.destroy', [$superblog, $source, $item]))
            ->assertRedirect(route('admin.superblogs.rss-sources.items.index', [$superblog, $source]))
            ->assertSessionHas('status', 'RSS-posten har tagits bort. En artikel som skapats från den finns kvar.');

        $this->assertDatabaseMissing('rss_items', ['id' => $item->getKey()]);
        $this->assertArticleWasOnlyDetached($article, $originalAttributes);
        $this->assertDatabaseHas('rss_sources', ['id' => $source->getKey()]);
    }

    public function test_clearing_items_preserves_published_articles_and_other_source_data(): void
    {
        $staff = $this->makeUser(isAdmin: true);
        $superblog = $this->makeSuperblog($staff, 'clear-items-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $otherSource = $this->makeSource($superblog, 'https://feeds.example.com/other.xml');
        $item = $source->rssItems()->create(['title' => 'Selected', 'url' => 'https://news.example/selected']);
        $otherItem = $otherSource->rssItems()->create(['title' => 'Other', 'url' => 'https://news.example/other']);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Derived article',
            'slug' => 'derived-article',
            'content' => 'Article content',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDay(),
        ]);
        $originalAttributes = $article->fresh()->getAttributes();
        $otherArticle = $superblog->articles()->create([
            'rss_item_id' => $otherItem->getKey(),
            'title' => 'Other article',
            'slug' => 'other-article',
            'content' => 'Other article content',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDays(2),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.superblogs.rss-sources.items.clear', [$superblog, $source]))
            ->assertOk()
            ->assertSee('Alla RSS-poster som sparats för flödet tas bort permanent')
            ->assertSee('Artiklar som skapats från dem finns kvar');

        $this->delete(route('admin.superblogs.rss-sources.items.clear.destroy', [$superblog, $source]))
            ->assertRedirect(route('admin.superblogs.rss-sources.items.index', [$superblog, $source]))
            ->assertSessionHas('status', '1 RSS-post togs bort. Artiklar som skapats från den finns kvar.');

        $this->assertDatabaseMissing('rss_items', ['id' => $item->getKey()]);
        $this->assertDatabaseHas('rss_items', ['id' => $otherItem->getKey()]);
        $this->assertDatabaseHas('rss_sources', ['id' => $source->getKey()]);
        $this->assertArticleWasOnlyDetached($article, $originalAttributes);
        $this->assertDatabaseHas('articles', ['id' => $otherArticle->getKey(), 'rss_item_id' => $otherItem->getKey()]);
    }

    private function assertArticleWasOnlyDetached(Article $article, array $originalAttributes): void
    {
        $expectedAttributes = $originalAttributes;
        $expectedAttributes['rss_item_id'] = null;

        $this->assertSame($expectedAttributes, $article->fresh()->getAttributes());
    }

    private function allowPublicFeedHost(): void
    {
        $resolver = $this->mock(RssFeedDnsResolver::class);
        $resolver->shouldReceive('resolve')->andReturn(['93.184.216.34']);
    }

    private function feed(string $content = 'The original feed body'): string
    {
        return <<<XML
            <?xml version="1.0"?>
            <rss version="2.0"><channel><title>Feed</title><item>
                <guid>story-1</guid><title>A story</title><link>https://news.example/story</link>
                <pubDate>Tue, 20 Oct 2026 12:00:00 GMT</pubDate>
                <description>A short summary</description><content:encoded xmlns:content="http://purl.org/rss/1.0/modules/content/"><![CDATA[{$content}]]></content:encoded>
            </item></channel></rss>
            XML;
    }

    private function feedWithItems(int $count): string
    {
        $items = [];
        for ($number = 1; $number <= $count; $number++) {
            $items[] = '<item><guid>story-'.$number.'</guid><title>Story '.$number.'</title><link>https://news.example/story-'.$number.'</link><description>Summary '.$number.'</description></item>';
        }

        return '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title>'.implode('', $items).'</channel></rss>';
    }

    private function makeUser(bool $isAdmin = false): User
    {
        $user = User::factory()->create();
        $user->approval_status = 'approved';
        $user->is_super_admin = $isAdmin;
        $user->has_all_superblogs_access = false;
        $user->save();

        return $user;
    }

    private function makeSuperblog(User $owner, string $slug): Superblog
    {
        $template = Template::create([
            'name' => "Template {$slug}",
            'slug' => "template-{$slug}",
            'layout' => 'layouts.public',
            'is_active' => true,
        ]);

        return $owner->superblogs()->create([
            'template_id' => $template->getKey(),
            'name' => str($slug)->replace('-', ' ')->title()->toString(),
            'slug' => $slug,
        ]);
    }

    private function makeSource(Superblog $superblog, string $url = 'https://feeds.example.com/feed.xml'): RssSource
    {
        return $superblog->rssSources()->create(['name' => 'News feed', 'url' => $url, 'is_active' => true]);
    }
}
