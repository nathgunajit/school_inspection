<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 09-12-2026 (user request): the project is "Assam School Monitoring Application" everywhere; logos show it on mouse-over. */
class ProjectNameTest extends TestCase
{
    private const NAME = 'Assam School Monitoring Application';

    public function test_config_carries_the_project_name(): void
    {
        $this->assertSame(self::NAME, config('app.name'));
        $this->assertSame('Assam School Monitoring', config('app.short_name'));
    }

    public function test_login_page_shows_the_name_and_logo_titles(): void
    {
        $html = $this->get(route('login'))->assertOk()
            ->assertSee('Welcome to '.self::NAME)
            ->assertDontSee('School Education')
            ->getContent();

        $this->assertMatchesRegularExpression('/<img[^>]*reg-logo-govt[^>]*>/', $html);
        $this->assertStringContainsString('title="'.self::NAME.'" class="reg-logo-govt"', $html);
        $this->assertStringContainsString('title="'.self::NAME.'" class="reg-logo-ss', $html);
    }

    public function test_app_layout_logos_show_the_name_on_hover(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('class="brand-mark" title="'.self::NAME.'"', false)
            ->assertDontSee('School Education');
    }
}
