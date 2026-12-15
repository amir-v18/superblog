<?php

namespace Tests\Feature\Admin;

use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class CreateSuperblogModalTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    public function test_modal_is_on_every_admin_page_for_admins_but_not_for_staff(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $staff = $this->makeUser(approved: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->staff()->attach($staff);

        foreach ([
            route('admin.dashboard'),
            route('admin.templates.index'),
            route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']),
            route('admin.superblogs.rss-sources.index', $superblog),
        ] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('id="create-superblog"', false);
        }

        // Staff may open the same magazine pages, but not create Superblogs.
        foreach ([
            route('admin.dashboard'),
            route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']),
            route('admin.superblogs.rss-sources.index', $superblog),
        ] as $url) {
            $this->actingAs($staff)->get($url)
                ->assertOk()
                ->assertDontSee('id="create-superblog"', false)
                ->assertDontSee('+ Nytt magasin');
        }
    }

    public function test_a_failed_modal_submit_on_the_builder_stays_in_the_modal(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        $response = $this->actingAs($admin)
            ->from(route('admin.superblogs.edit', $superblog))
            ->followingRedirects()
            ->post(route('admin.superblogs.store'), [
                '_form' => 'create-superblog',
                'name' => 'Nytt magasin från modalen',
                'template_id' => $superblog->template_id,
                'domain' => 'ogiltig',
            ])
            ->assertOk()
            ->assertSee('data-open-on-load', false)
            // The modal gets the typed values back; the builder keeps the saved ones.
            ->assertSee('id="create-domain" name="domain" value="ogiltig"', false)
            ->assertSee('id="domain" name="domain" value=""', false)
            // The error sits under the modal's domain field and is announced with it.
            ->assertSee('aria-describedby="create-domain-error"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('<p id="create-domain-error" class="mt-2 text-[13px] font-semibold text-studio-bad">Ange en giltig webbadress utan https://, till exempel exempel.se.</p>', false);

        $content = $response->getContent();
        $this->assertSame(1, substr_count($content, 'value="Nytt magasin från modalen"'));
        $this->assertSame(1, substr_count($content, 'value="Dagens Budbärare"'));
        // Shown exactly once: under the modal's field, with no error list in the modal or above the builder form.
        $this->assertSame(1, substr_count($content, 'Ange en giltig webbadress utan https://, till exempel exempel.se.'));
        $this->assertSame(0, substr_count($content, 'Rätta följande:'));
        $this->assertSame(1, substr_count($content, 'aria-invalid="true"'));
        $this->assertDatabaseCount('superblogs', 1);
    }

    public function test_modal_shows_one_card_per_active_template(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // Created first and alphabetically first, so only the registry can put Modern ahead of it.
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');
        $modern = $this->makeTemplate('Modern magasin', 'modern');
        $tech = $this->makeTemplate('Tech', 'tech', active: false);
        $editorial = $this->makeTemplate('Editorial Default', 'editorial-default', active: false);

        $modal = $this->modal($admin);
        $form = $this->modalForm($admin);

        $this->assertStringContainsString('Mallen kan inte bytas senare.', $form);
        $this->assertStringNotContainsString('mallen kan bytas senare', $modal);

        // One radio per active template, inside the form, so the choice is sent with it. Inactive ones are left out.
        $this->assertSame(2, substr_count($form, 'name="template_id"'));
        foreach ([$tech, $editorial] as $inactive) {
            $this->assertStringNotContainsString('value="'.$inactive->id.'"', $form);
            $this->assertStringNotContainsString($inactive->name, $modal);
        }

        // Cards follow the registry's order, not the name order.
        $this->assertLessThan(
            strpos($form, 'value="'.$classic->id.'"'),
            strpos($form, 'value="'.$modern->id.'"'),
        );

        // Modern is preselected, Klassisk tidning is not.
        $this->assertStringContainsString('value="'.$modern->id.'" required checked', $form);
        $this->assertStringNotContainsString('value="'.$classic->id.'" required checked', $form);

        // Descriptions come from the database.
        $this->assertStringContainsString('Stor huvudartikel med bild, mest läst och ljusa kort. Lugnt och luftigt.', $form);
        $this->assertStringContainsString('Nyhetsblad med spalter, dubbla linjer, titelblock och retroannonser.', $form);

        // Thumbnails: both templates in their own themes, so no card falls back to grey.
        $this->assertStringContainsString('data-theme="bondebladet"', $form);
        $this->assertStringContainsString('data-theme="budbararen"', $form);
        $this->assertSame(2, substr_count($form, 'data-theme='));
        $this->assertSame(0, substr_count($form, 'border-b border-studio-line bg-studio-bg'));

        // Three columns as in the design, even with two templates.
        $this->assertStringContainsString('grid gap-3 sm:grid-cols-3', $form);
    }

    public function test_the_rutor_card_follows_modern_and_classic_in_its_own_theme(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // Created first and alphabetically first, so only the registry can put it last.
        $rutor = $this->makeTemplate('Aaa Rutor', 'rutor');
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');
        $modern = $this->makeTemplate('Modern magasin', 'modern');

        $form = $this->modalForm($admin);

        $this->assertSame(3, substr_count($form, 'name="template_id"'));
        $this->assertLessThan(strpos($form, 'value="'.$rutor->id.'"'), strpos($form, 'value="'.$classic->id.'"'));
        $this->assertLessThan(strpos($form, 'value="'.$classic->id.'"'), strpos($form, 'value="'.$modern->id.'"'));
        // Modern stays the preselected default.
        $this->assertStringContainsString('value="'.$modern->id.'" required checked', $form);
        $this->assertStringNotContainsString('value="'.$rutor->id.'" required checked', $form);
        $this->assertStringContainsString('Rutnät med stor huvudartikel, nyhetsband i färg och mest läst i ett mörkt band.', $form);
        $this->assertStringContainsString('data-theme="neutral"', $form);
        $this->assertSame(3, substr_count($form, 'data-theme='));
    }

    public function test_the_aventyr_card_follows_rutor_in_its_own_theme(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // Created first and alphabetically first, so only the registry can put it last.
        $aventyr = $this->makeTemplate('Aaa Äventyr', 'aventyr');
        $rutor = $this->makeTemplate('Rutor', 'rutor');
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');
        $modern = $this->makeTemplate('Modern magasin', 'modern');

        $form = $this->modalForm($admin);

        $this->assertSame(4, substr_count($form, 'name="template_id"'));
        $this->assertTrue(
            strpos($form, 'value="'.$modern->id.'"') < strpos($form, 'value="'.$classic->id.'"')
            && strpos($form, 'value="'.$classic->id.'"') < strpos($form, 'value="'.$rutor->id.'"')
            && strpos($form, 'value="'.$rutor->id.'"') < strpos($form, 'value="'.$aventyr->id.'"'),
        );
        // Modern stays the preselected default.
        $this->assertStringContainsString('value="'.$modern->id.'" required checked', $form);
        $this->assertStringNotContainsString('value="'.$aventyr->id.'" required checked', $form);
        $this->assertStringContainsString('Omslag i full bredd, höga artikelkort och mest läst bredvid en stor bild.', $form);
        $this->assertStringContainsString('data-theme="skog"', $form);
        $this->assertSame(4, substr_count($form, 'data-theme='));
    }

    public function test_the_inredning_card_follows_aventyr_in_its_own_theme(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // Created first and alphabetically first, so only the registry can put it last.
        $inredning = $this->makeTemplate('Aaa Inredning', 'inredning');
        $aventyr = $this->makeTemplate('Äventyr', 'aventyr');
        $rutor = $this->makeTemplate('Rutor', 'rutor');
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');
        $modern = $this->makeTemplate('Modern magasin', 'modern');

        $form = $this->modalForm($admin);

        $this->assertSame(5, substr_count($form, 'name="template_id"'));
        $positions = array_map(fn ($template) => strpos($form, 'value="'.$template->id.'"'), [$modern, $classic, $rutor, $aventyr, $inredning]);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        // Modern stays the preselected default.
        $this->assertStringContainsString('value="'.$modern->id.'" required checked', $form);
        $this->assertStringNotContainsString('value="'.$inredning->id.'" required checked', $form);
        $this->assertStringContainsString('Lugnt magasin med centrerad huvudartikel, numrerade artiklar och mest läst i ett mörkt band.', $form);
        $this->assertStringContainsString('data-theme="papper"', $form);
        $this->assertSame(5, substr_count($form, 'data-theme='));
    }

    public function test_descriptions_come_from_the_registry_and_a_missing_one_gets_no_empty_line(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $this->makeTemplate('Modern magasin', 'modern');
        $this->makeTemplate('Klassisk tidning', 'classic');
        config(['templates.list.template-classic.description' => null]);

        $form = $this->modalForm($admin);

        $this->assertStringContainsString(e(config('templates.list.template-modern.description')), $form);

        $this->assertSame(1, substr_count($form, '<small class="px-3 pb-3 text-xs leading-[1.4] text-studio-muted">'));
    }

    public function test_first_card_is_preselected_when_the_default_is_inactive(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $modern = $this->makeTemplate('Modern magasin', 'modern', active: false);
        $other = $this->makeTemplate('Allmän', 'allman');
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');

        $form = $this->modalForm($admin);

        // Classic is in the registry and comes before templates missing from it, so it is the first card and chosen.
        $this->assertStringNotContainsString('value="'.$modern->id.'"', $form);
        $this->assertStringContainsString('value="'.$classic->id.'" required checked', $form);
        $this->assertStringNotContainsString('value="'.$other->id.'" required checked', $form);
    }

    public function test_the_preselected_template_comes_from_the_registry(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $modern = $this->makeTemplate('Modern magasin', 'modern');
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');
        config(['templates.default' => 'template-classic']);

        $form = $this->modalForm($admin);

        $this->assertStringContainsString('value="'.$classic->id.'" required checked', $form);
        $this->assertStringNotContainsString('value="'.$modern->id.'" required checked', $form);
    }

    public function test_the_chosen_template_is_saved(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $this->makeTemplate('Modern magasin', 'modern');
        $classic = $this->makeTemplate('Klassisk tidning', 'classic');

        $this->actingAs($admin)->post(route('admin.superblogs.store'), [
            '_form' => 'create-superblog',
            'name' => 'Allmänna Tidningen',
            'template_id' => $classic->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('superblogs', ['name' => 'Allmänna Tidningen', 'template_id' => $classic->id]);
    }

    public function test_a_new_magazine_starts_in_its_templates_theme(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $templates = [
            'Klassisk' => [$this->makeTemplate('Klassisk tidning', 'classic'), 'budbararen'],
            'Modern' => [$this->makeTemplate('Modern magasin', 'modern'), 'bondebladet'],
            'Rutor' => [$this->makeTemplate('Rutor', 'rutor'), 'neutral'],
            'Äventyr' => [$this->makeTemplate('Äventyr', 'aventyr'), 'skog'],
            'Inredning' => [$this->makeTemplate('Inredning', 'inredning'), 'papper'],
            // Not in config/templates.php, so it has no theme of its own.
            'Egen' => [$this->makeTemplate('Egen mall', 'egen-mall'), Theme::DEFAULT],
        ];

        foreach ($templates as $name => [$template, $theme]) {
            $this->actingAs($admin)->post(route('admin.superblogs.store'), [
                '_form' => 'create-superblog',
                'name' => "{$name} Nyheter",
                'template_id' => $template->id,
            ])->assertSessionHasNoErrors();

            $superblog = Superblog::where('name', "{$name} Nyheter")->firstOrFail();
            $this->assertSame(['theme' => ['name' => $theme]], $superblog->settings, $name);
        }
    }

    public function test_duplicate_name_error_is_shown_under_the_name_field(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        $content = $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->followingRedirects()
            ->post(route('admin.superblogs.store'), [
                '_form' => 'create-superblog',
                'name' => 'Dagens Budbärare',
                'template_id' => $superblog->template_id,
            ])
            ->assertOk()
            ->assertSee('data-open-on-load', false)
            ->assertSee('aria-invalid="true" aria-describedby="create-name-error"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('#<p id="create-name-error" class="[^"]*">Det finns redan ett magasin med det namnet\.</p>#', $content);
        $this->assertDatabaseCount('superblogs', 1);
    }

    /** The modal on the dashboard. It sits after </main>, so the dashboard cards are left out. */
    private function modal(User $admin): string
    {
        $content = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();

        return Str::after($content, '</main>');
    }

    /** The modal's form, where the template cards are. */
    private function modalForm(User $admin): string
    {
        return Str::between($this->modal($admin), '<form', '</form>');
    }

    private function makeTemplate(string $name, string $slug, bool $active = true): Template
    {
        $template = Template::create([
            'name' => $name,
            'is_active' => $active,
        ]);

        $seedKey = match ($slug) {
            'modern' => 'template-modern',
            'classic' => 'template-classic',
            'rutor' => 'template-rutor',
            'aventyr' => 'template-aventyr',
            'inredning' => 'template-inredning',
            default => null,
        };

        if ($seedKey !== null) {
            $template->forceFill(['seed_key' => $seedKey])->save();
        }

        return $template;
    }

    public function test_a_failed_builder_save_does_not_fill_or_open_the_modal(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        $response = $this->actingAs($admin)
            ->from(route('admin.superblogs.edit', $superblog))
            ->followingRedirects()
            ->put(route('admin.superblogs.update', $superblog), [
                'name' => 'Nytt namn i byggaren',
                'slug' => 'dagens-budbarare',
                'template_id' => $superblog->template_id,
                'domain' => 'ogiltig',
            ])
            ->assertOk()
            ->assertDontSee('data-open-on-load', false)
            ->assertSee('id="domain" name="domain" value="ogiltig"', false)
            ->assertSee('id="create-domain" name="domain" value=""', false);

        $content = $response->getContent();
        $this->assertSame(1, substr_count($content, 'value="Nytt namn i byggaren"'));
        $this->assertSame(1, substr_count($content, 'Rätta följande:'));
    }
}
