<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_on_the_central_host_shows_the_pressverket_404_with_breadcrumbs(): void
    {
        $this->get('/finns-inte')
            ->assertNotFound()
            ->assertSee('aria-label="Brödsmulor"', false)
            ->assertSeeInOrder(['Pressverket', 'Översikt', 'Sidan hittades inte'])
            ->assertSee(route('admin.dashboard'), false);
    }

    public function test_a_missing_page_on_a_magazine_domain_does_not_mention_pressverket(): void
    {
        $this->get('http://magasin.test/finns-inte')
            ->assertNotFound()
            ->assertSee('aria-label="Brödsmulor"', false)
            ->assertSee('Startsida')
            ->assertSee('href="http://magasin.test"', false)
            ->assertDontSee('Pressverket')
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_a_forbidden_admin_page_shows_the_pressverket_403(): void
    {
        $editor = User::factory()->create();
        $editor->forceFill(['approval_status' => 'approved', 'is_super_admin' => false])->save();

        $this->actingAs($editor)
            ->get(route('admin.templates.index'))
            ->assertForbidden()
            ->assertSee('Fel 403')
            ->assertSeeInOrder(['Pressverket', 'Översikt', 'Åtkomst nekad']);
    }
}
