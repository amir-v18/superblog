<?php

namespace Tests\Feature\Admin;

use App\Models\Article;
use App\Models\Superblog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class CustomerLinkOverviewTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    public function test_the_overview_counts_links_per_customer_and_per_magazine(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $first = $this->makeSuperblog($admin);
        $second = $admin->superblogs()->create(['template_id' => $first->template_id, 'name' => 'Andra magasinet', 'domain' => 'andra.test']);

        // kund.se: two links in one article (www is the same customer) and one in the second magazine.
        $this->article($first, 'Lampor i höst', [['product', 'https://www.kund.se/lampa'], ['brand', 'https://kund.se']]);
        $this->article($second, 'Stolar', [['product', 'https://kund.se/stol']]);
        $this->article($first, 'Annan kund', [['product', 'https://annan.se/x']]);

        $html = $this->actingAs($admin)->get(route('admin.backlinks.index'))->assertOk()
            ->assertSee('Sök kund')
            ->assertSeeInOrder(['Kundlänkar', '4', 'Kunder', '2', 'Magasin med kundlänkar', '2', 'Artiklar med kundlänkar', '3'])
            ->getContent();

        // Customers, most links first: kund.se has 3 links in 2 articles in 2 magazines.
        $this->assertMatchesRegularExpression('#kund\.se</a>\s*</td>\s*<td[^>]*>3</td>\s*<td[^>]*>2</td>\s*<td[^>]*>2</td>#', $html);
        $this->assertTrue(strpos($html, '>kund.se</a>') < strpos($html, '>annan.se</a>'));
        // Per magazine: the first magazine has 3 links from 2 customers.
        $this->assertMatchesRegularExpression('#'.preg_quote($first->name, '#').'</p>.*?>3</span> <span class="text-studio-muted">länkar</span>\s*<span[^>]*>2 kunder</span>#s', $html);
    }

    public function test_searching_filters_customers_and_a_full_domain_opens_the_customer(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $article = $this->article($superblog, 'Lampor i höst', [['product', 'https://kund.se/lampa'], ['brand', 'https://kund.se']]);
        $this->article($superblog, 'Annat', [['product', 'https://annan.se/x']]);

        $this->actingAs($admin)->get(route('admin.backlinks.index', ['sok' => 'kun']))->assertOk()
            ->assertSee('1 kund med ”kun”', false)->assertSee('>kund.se</a>', false)->assertDontSee('>annan.se</a>', false);
        $this->get(route('admin.backlinks.index', ['sok' => 'saknas']))->assertSee('Ingen kund har en domän med ”saknas”.', false);

        $this->get(route('admin.backlinks.index', ['sok' => 'https://www.KUND.se/']))
            ->assertRedirect(route('admin.backlinks.index', ['doman' => 'kund.se']));

        // The customer page: per magazine and article, with each link's text and place, then the removal.
        $this->get(route('admin.backlinks.index', ['doman' => 'kund.se']))->assertOk()
            ->assertSee('<h1 class="mt-1 text-3xl font-semibold tracking-tight break-all">kund.se</h1>', false)
            ->assertSee('2</span> gånger i 1 artikel', false)
            ->assertSee(route('admin.superblogs.articles.edit', [$superblog, $article]), false)
            ->assertSeeInOrder(['I texten', '”Lampan”', 'Källor', '”Kund AB”'], false)
            ->assertSee('Har kunden slutat?')
            ->assertSee('<dialog id="remove-customer-links"', false);
    }

    public function test_editors_only_see_their_assigned_magazines_and_the_old_address_redirects(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $assigned = $this->makeSuperblog($admin);
        $other = $admin->superblogs()->create(['template_id' => $assigned->template_id, 'name' => 'Inte mitt magasin']);
        $editor = $this->makeUser(approved: true);
        $assigned->staff()->attach($editor->getKey());
        $this->article($assigned, 'Min artikel', [['product', 'https://kund.se/a']]);
        $this->article($other, 'Deras artikel', [['product', 'https://hemlig.se/b']]);

        $this->actingAs($editor)->get(route('admin.backlinks.index'))->assertOk()
            ->assertSee('>kund.se</a>', false)->assertDontSee('hemlig.se')->assertDontSee('Inte mitt magasin');
        $this->get(route('admin.backlinks.index', ['doman' => 'hemlig.se']))->assertSee('Inga länkar till hemlig.se i dina magasin.');

        $this->get('/admin/backlankar')->assertRedirect('/admin/kundlankar');
        $this->get(route('admin.dashboard'))->assertSee('Kundlänkar')->assertDontSee('Ta bort kundlänkar');
    }

    public function test_a_long_customer_list_is_paged_and_sortable_and_only_ten_magazines_show_at_first(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $first = $this->makeSuperblog($admin);
        foreach (range(1, 11) as $number) {
            $admin->superblogs()->create(['template_id' => $first->template_id, 'name' => sprintf('Magasin %02d', $number)]);
        }
        // 30 customers; kund-01.se has the most links, kund-30.se the fewest.
        foreach (range(1, 30) as $number) {
            $this->article($first, "Artikel {$number}", array_fill(0, 31 - $number, ['product', sprintf('https://kund-%02d.se/x', $number)]));
        }

        $pageOne = $this->actingAs($admin)->get(route('admin.backlinks.index'))->assertOk()
            ->assertSee('1–25 av 30')->assertSee('>kund-01.se</a>', false)->assertDontSee('>kund-26.se</a>', false)
            ->assertSee('Visa alla 12 magasin')
            ->getContent();
        $this->assertStringContainsString('href="'.e(route('admin.backlinks.index', ['sida' => 2])).'"', $pageOne);
        $this->assertStringNotContainsString('data-pagination-section', $pageOne, 'Ordinary page links, not the Innehåll list loader.');

        $this->get(route('admin.backlinks.index', ['sida' => 2]))->assertSee('26–30 av 30')->assertSee('>kund-30.se</a>', false);
        // A page past the end shows the last page.
        $this->get(route('admin.backlinks.index', ['sida' => 9]))->assertSee('26–30 av 30');

        // Sorting by name keeps the search and the sort in the page links.
        $sorted = $this->get(route('admin.backlinks.index', ['sortera' => 'kund', 'sok' => 'kund']))->assertOk()
            ->assertSee('aria-sort="ascending"', false)
            ->getContent();
        $this->assertTrue(strpos($sorted, '>kund-01.se</a>') < strpos($sorted, '>kund-02.se</a>'));
        $this->assertStringContainsString(e(route('admin.backlinks.index', ['sok' => 'kund', 'sortera' => 'kund', 'sida' => 2])), $sorted);
        // Clicking "Kund" again sorts Ö–A, and from there back to A–Ö.
        $this->assertMatchesRegularExpression('#href="'.preg_quote(e(route('admin.backlinks.index', ['sok' => 'kund', 'sortera' => 'kund-omvand'])), '#').'"\s+aria-current="true"#', $sorted);
        $reversed = $this->get(route('admin.backlinks.index', ['sortera' => 'kund-omvand']))->assertOk()
            ->assertSee('aria-sort="descending"', false)
            ->getContent();
        $this->assertTrue(strpos($reversed, '>kund-30.se</a>') < strpos($reversed, '>kund-29.se</a>'));
        $this->assertMatchesRegularExpression('#href="'.preg_quote(e(route('admin.backlinks.index', ['sortera' => 'kund'])), '#').'"\s+aria-current="true"#', $reversed);

        // The number columns flip too: Länkar again gives fewest links first.
        $byLinks = $this->get(route('admin.backlinks.index'))->getContent();
        $this->assertMatchesRegularExpression('#href="'.preg_quote(e(route('admin.backlinks.index', ['sortera' => 'lankar-omvand'])), '#').'"\s+aria-current="true"#', $byLinks);
        $fewest = $this->get(route('admin.backlinks.index', ['sortera' => 'lankar-omvand']))->assertOk()
            ->assertSee('aria-sort="ascending"', false)->assertSee('>kund-30.se</a>', false)->assertDontSee('>kund-01.se</a>', false)
            ->getContent();
        $this->assertMatchesRegularExpression('#href="'.preg_quote(e(route('admin.backlinks.index')), '#').'"\s+aria-current="true"#', $fewest);
    }

    /** @param list<array{0: string, 1: string}> $links type and URL */
    private function article(Superblog $superblog, string $title, array $links): Article
    {
        $article = $superblog->articles()->create([
            'title' => $title, 'slug' => Str::slug($title).'-'.Str::random(4), 'content' => '<p>Text.</p>',
            'source_type' => 'manual', 'status' => 'draft',
        ]);
        foreach ($links as [$type, $url]) {
            $article->articleLinks()->create(['type' => $type, 'url' => $url, 'anchor_text' => $type === 'brand' ? 'Kund AB' : 'Lampan']);
        }

        return $article;
    }
}
