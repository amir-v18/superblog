<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Support\PublicSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Magazines are served on their own domain; the central host serves only the admin and login. */
class DomainRoutingTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_a_published_magazine_is_served_on_its_own_domain(): void
    {
        [$superblog, $article] = $this->publishedMagazineWithArticle('dagensbudbarare.se');

        $this->get('https://dagensbudbarare.se/')->assertOk()->assertSee($superblog->name)
            ->assertSee('https://dagensbudbarare.se/articles/'.$article->published_slug, false);
        $this->get('https://dagensbudbarare.se/articles/'.$article->published_slug)->assertOk()->assertSee($article->title)
            ->assertSee('<link rel="canonical" href="https://dagensbudbarare.se/articles/'.$article->published_slug.'">', false);
        $this->assertSame('https://dagensbudbarare.se', route('public.superblogs.show', $superblog));
    }

    public function test_the_www_twin_redirects_to_the_saved_domain_with_path_and_query(): void
    {
        [, $article] = $this->publishedMagazineWithArticle('dagensbudbarare.se');

        $this->get('https://www.dagensbudbarare.se/?sida=2')
            ->assertStatus(301)->assertRedirect('https://dagensbudbarare.se/?sida=2');
        $this->get('https://www.dagensbudbarare.se/articles/'.$article->published_slug)
            ->assertStatus(301)->assertRedirect('https://dagensbudbarare.se/articles/'.$article->published_slug);
    }

    public function test_a_saved_www_domain_receives_the_bare_domain(): void
    {
        $this->publishedMagazineWithArticle('www.teknikbyn.se');

        $this->get('https://teknikbyn.se/')->assertStatus(301)->assertRedirect('https://www.teknikbyn.se/');
        $this->get('https://www.teknikbyn.se/')->assertOk();
    }

    public function test_drafts_unknown_hosts_and_twins_of_drafts_give_not_found(): void
    {
        [$superblog] = $this->publishedMagazineWithArticle('dagensbudbarare.se');
        $superblog->update(['status' => 'draft']);

        $this->get('https://dagensbudbarare.se/')->assertNotFound();
        $this->get('https://www.dagensbudbarare.se/')->assertNotFound();
        $this->get('https://okand.se/')->assertNotFound();
    }

    public function test_admin_and_login_exist_only_on_the_central_host(): void
    {
        $this->publishedMagazineWithArticle('dagensbudbarare.se');
        $admin = $this->makeUser(approved: true, superAdmin: true);

        $this->get('https://dagensbudbarare.se/login')->assertNotFound();
        $this->actingAs($admin)->get('https://dagensbudbarare.se/admin')->assertNotFound();

        $central = 'https://'.PublicSite::centralHost();
        $this->actingAs($admin)->get($central.'/admin')->assertOk();
        // The central host is not a magazine: its unknown paths and the old slug URLs give 404.
        $this->get($central.'/articles/anything')->assertNotFound();
        $this->get($central.'/superblogs/dagens-budbarare')->assertNotFound();
    }

    public function test_an_article_of_another_magazine_is_not_found_on_this_domain(): void
    {
        $this->publishedMagazineWithArticle('dagensbudbarare.se');
        [, $otherArticle] = $this->publishedMagazineWithArticle('teknikbyn.se', 'teknikbyn', 'other-article');

        $this->get('https://dagensbudbarare.se/articles/'.$otherArticle->published_slug)->assertNotFound();
        $this->get('https://teknikbyn.se/articles/'.$otherArticle->published_slug)->assertOk();
    }

    public function test_the_central_host_and_its_www_twin_cannot_be_a_magazine_domain(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $bare = preg_replace('/^www\./', '', PublicSite::centralHost());

        foreach ([$bare, 'www.'.$bare] as $domain) {
            $this->actingAs($admin)->put(route('admin.superblogs.update', $superblog), [
                'name' => $superblog->name,
                'slug' => $superblog->slug,
                'domain' => $domain,
            ])->assertSessionHasErrors(['domain' => 'Den adressen används av Pressverkets admin och kan inte vara ett magasins webbadress.']);
        }

        $this->assertNull($superblog->fresh()->domain);
    }

    /** @return array{0: Superblog, 1: Article} */
    private function publishedMagazineWithArticle(string $domain, string $slug = 'dagens-budbarare', string $articleSlug = 'first-article'): array
    {
        $superblog = $slug === 'dagens-budbarare'
            ? $this->makeSuperblog($this->makeUser(approved: true, superAdmin: true))
            : $this->makeUser(approved: true, superAdmin: true)->superblogs()->create([
                'template_id' => Superblog::query()->value('template_id'),
                'name' => 'Teknikbyn',
                'slug' => $slug,
            ]);
        $superblog->update(['status' => 'published', 'domain' => $domain]);

        $article = $superblog->articles()->create([
            'title' => 'Första artikeln '.$articleSlug,
            'slug' => $articleSlug,
            'content' => '<p>Brödtext.</p>',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => Carbon::parse('2026-12-01 10:00:00'),
        ]);

        return [$superblog, $this->snapshotPublishedArticle($article)];
    }
}
