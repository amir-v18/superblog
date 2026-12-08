<?php

namespace Tests\Feature\Admin;

use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublishedArticleSnapshotMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_backfills_only_publicly_eligible_articles_without_changing_existing_data(): void
    {
        Storage::fake('article_media');
        $user = User::factory()->create(['is_super_admin' => true, 'approval_status' => 'approved']);
        $template = Template::query()->firstOrCreate(
            ['seed_key' => 'template-modern'],
            ['name' => 'Modern', 'slug' => 'modern', 'layout' => 'layouts.public', 'is_active' => true],
        );
        $superblog = Superblog::query()->create([
            'user_id' => $user->getKey(),
            'template_id' => $template->getKey(),
            'name' => 'Snapshot test',
            'slug' => 'snapshot-test',
            'status' => 'published',
        ]);
        $publishedAt = now()->subDays(3)->startOfSecond();
        $article = $superblog->articles()->create([
            'title' => 'Live title',
            'author_name' => 'Reporter',
            'slug' => 'live-title',
            'content' => '<p>Live body</p>',
            'content_format' => 'legacy_html',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => $publishedAt,
        ]);
        $article->articleLinks()->create(['type' => 'brand', 'url' => 'https://brand.example', 'anchor_text' => 'Brand']);
        $path = 'articles/'.$article->getKey().'/live-image.jpg';
        Storage::disk('article_media')->put($path, 'image bytes');
        $article->image()->create([
            'path' => $path,
            'filename' => 'live-image.jpg',
            'mime_type' => 'image/jpeg',
            'alt_text' => 'Live image',
        ]);
        $draft = $superblog->articles()->create([
            'title' => 'Draft', 'slug' => 'draft', 'content' => '<p>Draft body</p>',
            'source_type' => 'manual', 'status' => 'draft', 'is_selected_for_publication' => false,
        ]);

        // The snapshot migration predates the cleanup that dropped is_locked, so the column is put back first.
        (require database_path('migrations/2026_12_08_000001_drop_article_is_locked.php'))->down();
        $migration = require database_path('migrations/2026_11_26_000001_add_published_article_snapshots.php');
        $migration->up();

        $snapshot = $article->fresh()->published_snapshot;
        $this->assertSame('live-title', $article->fresh()->published_slug);
        $this->assertSame('Live title', $snapshot['title']);
        $this->assertSame('<p>Live body</p>', $snapshot['content']);
        $this->assertSame('legacy_html', $snapshot['content_format']);
        $this->assertSame([['type' => 'brand', 'url' => 'https://brand.example', 'anchor_text' => 'Brand']], $snapshot['article_links']);
        $this->assertSame('Live image', $snapshot['image']['alt_text']);
        $this->assertSame($publishedAt->toDateTimeString(), $article->fresh()->published_at->toDateTimeString());
        $this->assertNull($draft->fresh()->published_snapshot);
        Storage::disk('article_media')->assertExists($path);
    }

    public function test_migration_refuses_to_drop_snapshot_data_on_rollback(): void
    {
        $user = User::factory()->create(['is_super_admin' => true, 'approval_status' => 'approved']);
        $template = Template::query()->firstOrCreate(
            ['seed_key' => 'template-modern'],
            ['name' => 'Modern', 'slug' => 'modern', 'layout' => 'layouts.public', 'is_active' => true],
        );
        $superblog = Superblog::query()->create([
            'user_id' => $user->getKey(), 'template_id' => $template->getKey(),
            'name' => 'Rollback test', 'slug' => 'rollback-test', 'status' => 'draft',
        ]);
        $article = $superblog->articles()->create([
            'title' => 'Snapshot', 'slug' => 'snapshot', 'content' => '<p>Body</p>',
            'source_type' => 'manual', 'status' => 'published', 'is_selected_for_publication' => true,
            'published_at' => now(),
        ]);
        $article->forceFill(['published_slug' => 'snapshot', 'published_snapshot' => '{"version":1}'])->save();

        $migration = require database_path('migrations/2026_11_26_000001_add_published_article_snapshots.php');

        try {
            $migration->down();
            $this->fail('Rollback should refuse to delete stored public snapshots.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cannot remove published article snapshots', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('articles', 'published_snapshot'));
    }
}
