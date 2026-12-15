<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** 15-12-2026 (round 40): faster loading. */
class RoundFortyTest extends TestCase
{
    public function test_route_names_are_unique_so_route_cache_works(): void
    {
        // `php artisan route:cache` (deploy.ps1) fails on two routes with one name; a nameless route in a named
        // group takes the group's name (the old /reports/coverage/settings redirect did).
        $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter();
        $this->assertSame([], $names->duplicates()->values()->all());
        $this->assertFalse(Route::has('reports.coverage.settings'));
    }

    public function test_page_specific_modules_are_not_in_the_main_bundle(): void
    {
        $app = file_get_contents(resource_path('js/app.js'));
        foreach (['date-picker', 'call-frame', 'holiday-day', 'rating-settings', 'imports', 'location-gate'] as $m) {
            $this->assertStringNotContainsString("import './{$m}'", $app, "{$m} must load through lazy-modules.js");
            $this->assertStringContainsString("import('./{$m}')", file_get_contents(resource_path('js/lazy-modules.js')));
        }
        $this->assertStringNotContainsString("from './date-picker'", file_get_contents(resource_path('js/filter-partial.js')));
    }

    public function test_the_build_purges_unused_css(): void
    {
        $this->assertStringContainsString('purge-css.mjs', file_get_contents(base_path('postcss.config.js')));
        $this->assertFileExists(base_path('deploy.ps1'));
    }
}
