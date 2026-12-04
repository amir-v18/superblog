<?php

namespace Tests\Feature\Admin;

use App\Enums\ArticleContentFormat;
use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Models\RssItem;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Support\ArticleContentDocument;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesCustomerLinks;
use Tests\TestCase;

class RssArticleWorkflowTest extends TestCase
{
    use CreatesCustomerLinks, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_staff_can_create_one_draft_from_an_rss_item_without_changing_original_content(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();

        $response = $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.items.article.store', [$superblog, $source, $item]));

        $article = Article::query()->where('rss_item_id', $item->getKey())->firstOrFail();
        $response->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $article]));

        $this->assertSame($superblog->getKey(), $article->superblog_id);
        $this->assertSame($item->getKey(), $article->rss_item_id);
        $this->assertSame('rss', $article->source_type);
        $this->assertSame(ArticleContentFormat::LegacyHtml, $article->content_format);
        $this->assertSame('draft', $article->status);
        $this->assertFalse($article->is_selected_for_publication);
        $this->assertSame('queued', $article->ai_status);
        $this->assertSame('<p>Original feed content that is long enough to be published as an introduction</p>', $article->content);
        $this->assertSame('Original feed content that is long enough to be published as an introduction', $item->fresh()->content);
        $this->assertSame('A source summary', $item->fresh()->summary);

        $this->post(route('admin.superblogs.rss-sources.items.article.store', [$superblog, $source, $item]))
            ->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->assertSessionHas('status', 'Utkastet för det här RSS-inlägget finns redan.');

        $this->assertDatabaseCount('articles', 1);
        Queue::assertPushed(RewriteRssArticle::class, 1);
    }

    public function test_rss_item_with_only_a_summary_becomes_a_readable_public_article(): void
    {
        [$staff, $superblog, $source] = $this->makeAssignedSourceAndItem();
        $item = $source->rssItems()->create([
            'title' => 'A summary only story',
            'url' => 'https://news.example/summary-only',
            'summary' => 'Only the feed summary, which is long enough to become the introduction.',
        ]);

        $article = $this->createDraft($staff, $superblog, $source, $item);

        // The summary becomes the article body, while the RSS item keeps its own copy unchanged.
        $this->assertSame('<p>Only the feed summary, which is long enough to become the introduction.</p>', $article->content);
        $this->assertNull($item->fresh()->content);
        $this->assertSame('Only the feed summary, which is long enough to become the introduction.', $item->fresh()->summary);

        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertSessionHas('status', 'Artikeln har publicerats.');
        $superblog->update(['status' => 'published']);
        $article->refresh();

        $this->get(route('public.superblogs.articles.show', [$superblog, $article]))
            ->assertOk()
            ->assertSee('A summary only story')
            ->assertSee('Only the feed summary, which is long enough to become the introduction.')
            ->assertSee('<meta name="description" content="Only the feed summary, which is long enough to become the introduction.">', false);
    }

    public function test_item_page_offers_create_then_edit_for_its_article(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();

        $this->actingAs($staff)
            ->get(route('admin.superblogs.rss-sources.items.index', [$superblog, $source]))
            ->assertOk()
            ->assertSee('Skapa artikel');

        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'A draft',
            'slug' => 'a-draft',
            'content' => 'Draft body',
            'source_type' => 'rss',
        ]);

        $this->get(route('admin.superblogs.rss-sources.items.index', [$superblog, $source]))
            ->assertOk()
            ->assertSee('Redigera artikel')
            ->assertSee(route('admin.superblogs.articles.edit', [$superblog, $article]), false)
            ->assertDontSee('Skapa artikel');
    }

    public function test_central_article_page_lists_created_articles_with_editor_link_and_empty_state(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();

        $this->actingAs($staff)
            ->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee('Inga artiklar än.');

        $this->post(route('admin.superblogs.rss-sources.items.article.store', [$superblog, $source, $item]))
            ->assertRedirect();
        $article = Article::query()->where('rss_item_id', $item->getKey())->firstOrFail();

        $this->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee($article->title)
            ->assertSee($superblog->name)
            ->assertSee('Utkast')
            ->assertSee('RSS')
            ->assertSee(route('admin.superblogs.articles.edit', [$superblog, $article]), false);
    }

    public function test_central_article_page_only_lists_articles_for_accessible_superblogs(): void
    {
        $owner = $this->makeUser();
        $staff = $this->makeUser();
        $assignedBlog = $this->makeSuperblog($owner, 'assigned-blog');
        $unassignedBlog = $this->makeSuperblog($owner, 'unassigned-blog');
        $assignedBlog->staff()->attach($staff->getKey());
        $assignedArticle = $assignedBlog->articles()->create([
            'title' => 'Assigned article',
            'slug' => 'assigned-article',
            'content' => 'Body',
            'source_type' => 'manual',
        ]);
        $unassignedArticle = $unassignedBlog->articles()->create([
            'title' => 'Unassigned private article',
            'slug' => 'unassigned-private-article',
            'content' => 'Private body',
            'source_type' => 'manual',
        ]);

        $this->actingAs($staff)
            ->get(route('admin.articles.index'))
            ->assertOk()
            ->assertSee($assignedArticle->title)
            ->assertDontSee($unassignedArticle->title)
            ->assertDontSee($unassignedBlog->name);
    }

    public function test_generated_slug_is_unique_within_its_superblog(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $superblog->articles()->create([
            'title' => 'Existing use of slug',
            'slug' => 'a-source-story',
            'content' => 'Manual draft',
            'source_type' => 'manual',
        ]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.items.article.store', [$superblog, $source, $item]))
            ->assertRedirect();

        $article = Article::query()->where('rss_item_id', $item->getKey())->firstOrFail();
        $this->assertSame('a-source-story-2', $article->slug);
        $this->assertDatabaseCount('articles', 2);
    }

    public function test_unassigned_users_cannot_create_or_edit_articles(): void
    {
        [$owner, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $unassigned = $this->makeUser();
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Private draft',
            'slug' => 'private-draft',
            'content' => 'Draft body',
            'source_type' => 'rss',
        ]);

        $this->actingAs($unassigned)
            ->post(route('admin.superblogs.rss-sources.items.article.store', [$superblog, $source, $item]))
            ->assertForbidden();
        $this->get(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->assertForbidden();
        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Changed',
            'slug' => 'changed',
            'content' => 'Changed body',
        ])->assertForbidden();

        $this->assertSame('Private draft', $article->fresh()->title);
    }

    public function test_rss_items_and_articles_cannot_be_crossed_between_superblogs(): void
    {
        $admin = $this->makeUser(superAdmin: true);
        $firstBlog = $this->makeSuperblog($admin, 'first-blog');
        $secondBlog = $this->makeSuperblog($admin, 'second-blog');
        $source = $this->makeSource($secondBlog);
        $item = $source->rssItems()->create(['title' => 'Other blog item', 'url' => 'https://news.example/other']);
        $article = $secondBlog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Other blog draft',
            'slug' => 'other-blog-draft',
            'content' => 'Draft body',
            'source_type' => 'rss',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.superblogs.rss-sources.items.article.store', [$firstBlog, $source, $item]))
            ->assertNotFound();
        $this->get(route('admin.superblogs.articles.edit', [$firstBlog, $article]))
            ->assertNotFound();

        $this->assertDatabaseCount('articles', 1);
    }

    public function test_article_linked_to_an_item_from_another_superblog_cannot_be_opened_or_saved(): void
    {
        $admin = $this->makeUser(superAdmin: true);
        $articleBlog = $this->makeSuperblog($admin, 'article-blog');
        $sourceBlog = $this->makeSuperblog($admin, 'source-blog');
        $source = $this->makeSource($sourceBlog);
        $item = $source->rssItems()->create(['title' => 'Other blog source', 'url' => 'https://news.example/other-blog']);
        $article = $articleBlog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Mismatched draft',
            'slug' => 'mismatched-draft',
            'content' => 'Draft body',
            'source_type' => 'rss',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.articles.edit', [$articleBlog, $article]))
            ->assertNotFound();
        $this->put(route('admin.superblogs.articles.update', [$articleBlog, $article]), [
            'title' => 'Changed title',
            'slug' => 'changed-title',
            'content' => 'Changed body',
        ])->assertNotFound();

        $this->assertSame('Mismatched draft', $article->fresh()->title);
    }

    public function test_staff_can_edit_draft_fields_but_not_source_or_publication_state(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $article = $this->createDraft($staff, $superblog, $source, $item);

        $this->actingAs($staff)
            ->get(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->assertOk()
            ->assertSee('Ursprungligt RSS-innehåll (skrivskyddat)')
            ->assertSee('Original feed content that is long enough to be published as an introduction');

        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Edited title',
            'slug' => 'edited-title',
            'content' => 'Edited article body',
            'status' => 'published',
            'source_type' => 'manual',
            'rss_item_id' => null,
            'published_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $article]));

        $article->refresh();
        $this->assertSame('Edited title', $article->title);
        $this->assertSame('edited-title', $article->slug);
        $this->assertSame('Edited article body', $this->articleIntroduction($article));
        $this->assertSame('draft', $article->status);
        $this->assertSame('rss', $article->source_type);
        $this->assertSame($item->getKey(), $article->rss_item_id);
        $this->assertNull($article->published_at);
        $this->assertNull($article->content_modified_at);
        $this->assertSame('Original feed content that is long enough to be published as an introduction', $item->fresh()->content);
    }

    public function test_assigned_staff_can_publish_a_draft_directly_and_sets_published_at(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $article = $this->createDraft($staff, $superblog, $source, $item);
        $article->update(['is_selected_for_publication' => false]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertRedirect(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertSessionHas('status', 'Artikeln har publicerats.');

        $article->refresh();
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertNull($article->content_modified_at);
        $this->assertTrue($article->is_selected_for_publication);
        $this->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertOk()
            ->assertSee('name="selected_article_ids[]" value="'.$article->getKey().'" checked', false);
        $this->assertSame('Original feed content that is long enough to be published as an introduction', $item->fresh()->content);
    }

    public function test_individual_republication_preserves_the_first_publication_date(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $article = $this->createDraft($staff, $superblog, $source, $item);
        $firstPublishedAt = now()->subDays(6)->startOfSecond();
        $firstModifiedAt = now()->subDays(2)->startOfSecond();
        $article->forceFill([
            'published_at' => $firstPublishedAt,
            'content_modified_at' => $firstModifiedAt,
        ])->save();
        $this->travelTo(now()->addMinute()->startOfSecond());

        $this->actingAs($staff)
            ->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertRedirect();

        $this->assertSame('published', $article->fresh()->status);
        $this->assertTrue($firstPublishedAt->equalTo($article->fresh()->published_at));
        $this->assertTrue($firstModifiedAt->equalTo($article->fresh()->content_modified_at));
    }

    public function test_super_admin_can_publish_an_article(): void
    {
        $superAdmin = $this->makeUser(superAdmin: true);
        $owner = $this->makeUser();
        $superblog = $this->makeSuperblog($owner, 'admin-publish-blog');
        $article = $superblog->articles()->create([
            'title' => 'Admin draft',
            'slug' => 'admin-draft',
            'content' => '<p>Article body that is long enough to be published as an introduction.</p>'.$this->customerProductLinkHtml(),
            'source_type' => 'manual',
        ]);
        $this->addCustomerLinks($article);

        $this->actingAs($superAdmin)
            ->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertRedirect();

        $this->assertSame('published', $article->fresh()->status);
        $publishedAt = $article->fresh()->published_at;
        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Updated by super admin',
            'slug' => 'updated-by-super-admin',
            'content' => 'Updated article body',
        ])->assertRedirect();

        $this->assertSame('Updated by super admin', $article->fresh()->title);
        $this->assertSame('published', $article->fresh()->status);
        $this->assertTrue($publishedAt->equalTo($article->fresh()->published_at));
    }

    public function test_staff_cannot_publish_an_article_for_an_unassigned_superblog(): void
    {
        $owner = $this->makeUser();
        $staff = $this->makeUser();
        $superblog = $this->makeSuperblog($owner, 'unassigned-publish-blog');
        $article = $superblog->articles()->create([
            'title' => 'Private draft',
            'slug' => 'private-draft',
            'content' => 'Article body that is long enough to be published as an introduction.',
            'source_type' => 'manual',
        ]);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertForbidden();

        $this->assertSame('draft', $article->fresh()->status);
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_published_article_remains_editable_without_changing_status_or_publication_time(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $article = $this->createDraft($staff, $superblog, $source, $item);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertRedirect(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']));
        $publishedAt = $article->fresh()->published_at;
        $contentEditAt = now()->addMinute()->startOfSecond();
        $this->travelTo($contentEditAt);

        $this->get(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->assertOk()
            ->assertSee('Redigera artikel')
            ->assertSee('Spara ändringar')
            ->assertDontSee('Spara utkast')
            ->assertSee('Spara och publicera')
            ->assertDontSee('Save changes')
            ->assertDontSee('Publish now');

        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Updated published title',
            'slug' => 'updated-published-title',
            'content' => 'Updated published body that is long enough to pass the publication check',
            'status' => 'draft',
            'published_at' => null,
        ])->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->assertSessionHas('status', 'Ändringarna har sparats. Den publicerade versionen ändras först när du publicerar.');

        $article->refresh();
        $this->assertSame('Updated published title', $article->title);
        $this->assertSame('Updated published body that is long enough to pass the publication check', $this->articleIntroduction($article));
        $this->assertSame('published', $article->status);
        $this->assertTrue($publishedAt->equalTo($article->published_at));
        $this->assertNull($article->content_modified_at, 'Working edits must not change the public modified date before publication.');
        $this->assertSame('A source story', $article->published_snapshot['title']);

        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertSessionHasErrors('status');
        $this->assertSame('published', $article->fresh()->status);
        $this->assertTrue($publishedAt->equalTo($article->fresh()->published_at));
        $this->assertNull($article->fresh()->content_modified_at);

        $this->post(route('admin.superblogs.articles.publish-selected', $superblog))
            ->assertSessionHas('status');
        $this->assertSame('Updated published title', $article->fresh()->published_snapshot['title']);
        $this->assertTrue($publishedAt->equalTo($article->fresh()->published_at));
        $this->assertTrue($contentEditAt->equalTo($article->fresh()->content_modified_at));

        $slugEditAt = $contentEditAt->copy()->addMinute();
        $this->travelTo($slugEditAt);
        $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => 'Updated published title',
            'slug' => 'slug-only-change',
            'document' => $this->document('Updated published body that is long enough to pass the publication check'),
        ])->assertRedirect();

        $this->assertTrue($contentEditAt->equalTo($article->fresh()->content_modified_at));
    }

    public function test_article_validation_rejects_missing_fields(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $article = $this->createDraft($staff, $superblog, $source, $item);
        $other = $superblog->articles()->create([
            'title' => 'Another article',
            'slug' => 'taken-slug',
            'content' => 'Body',
            'source_type' => 'manual',
        ]);

        $this->actingAs($staff)
            ->from(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
                'title' => '',
                'slug' => 'taken-slug',
                'content' => '',
            ])
            ->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $article]))
            ->assertSessionHasErrors(['title', 'content']);

        $this->assertDatabaseHas('articles', ['id' => $other->getKey(), 'slug' => 'taken-slug']);
        $this->assertSame('A source story', $article->fresh()->title);
    }

    public function test_database_allows_multiple_manual_articles_with_null_rss_item_but_rejects_duplicate_source_link(): void
    {
        [$staff, $superblog, $source, $item] = $this->makeAssignedSourceAndItem();
        $article = $this->createDraft($staff, $superblog, $source, $item);

        try {
            $superblog->articles()->create([
                'rss_item_id' => $item->getKey(),
                'title' => 'Duplicate source article',
                'slug' => 'duplicate-source-article',
                'content' => 'Another body',
                'source_type' => 'rss',
            ]);
            $this->fail('The database should enforce one article per RSS item.');
        } catch (QueryException) {
            $this->assertDatabaseCount('articles', 1);
        }

        $manualOne = $superblog->articles()->create([
            'title' => 'Manual one',
            'slug' => 'manual-one',
            'content' => 'Manual content one',
            'source_type' => 'manual',
        ]);
        $manualTwo = $superblog->articles()->create([
            'title' => 'Manual two',
            'slug' => 'manual-two',
            'content' => 'Manual content two',
            'source_type' => 'manual',
        ]);

        $this->assertNull($manualOne->rss_item_id);
        $this->assertNull($manualTwo->rss_item_id);
        $this->assertDatabaseHas('articles', ['id' => $article->getKey(), 'rss_item_id' => $item->getKey()]);
    }

    private function makeAssignedSourceAndItem(): array
    {
        $owner = $this->makeUser();
        $staff = $this->makeUser();
        $superblog = $this->makeSuperblog($owner, 'article-workflow-blog');
        $superblog->staff()->attach($staff->getKey());
        $source = $this->makeSource($superblog);
        $item = $source->rssItems()->create([
            'title' => 'A source story',
            'url' => 'https://news.example/story',
            'content' => 'Original feed content that is long enough to be published as an introduction',
            'summary' => 'A source summary',
        ]);

        return [$staff, $superblog, $source, $item];
    }

    private function createDraft(User $staff, Superblog $superblog, RssSource $source, RssItem $item): Article
    {
        $this->actingAs($staff)
            ->post(route('admin.superblogs.rss-sources.items.article.store', [$superblog, $source, $item]))
            ->assertRedirect();

        $article = Article::query()->where('rss_item_id', $item->getKey())->firstOrFail();
        // Publication-flow fixtures represent an already completed rewrite; queue behavior is tested separately.
        $article->forceFill(['ai_status' => 'ready', 'is_selected_for_publication' => true])->save();

        return $article->fresh();
    }

    private function makeUser(bool $superAdmin = false): User
    {
        $user = User::factory()->create();
        $user->approval_status = 'approved';
        $user->is_super_admin = $superAdmin;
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
            'domain' => "{$slug}.test",
        ]);
    }

    private function makeSource(Superblog $superblog): RssSource
    {
        return $superblog->rssSources()->create([
            'name' => 'Source',
            'url' => 'https://feeds.example.com/feed.xml',
            'is_active' => true,
        ]);
    }

    private function articleIntroduction(Article $article): string
    {
        $document = (new ArticleContentDocument)->readFrom($article);

        return implode('', array_column($document['blocks'][0]['runs'] ?? [], 'text'));
    }

    private function document(string $introduction): string
    {
        return json_encode([
            'version' => 1,
            'blocks' => [[
                'id' => (string) Str::uuid(),
                'type' => 'introduction',
                'runs' => [['text' => $introduction]],
            ]],
        ], JSON_THROW_ON_ERROR);
    }
}
