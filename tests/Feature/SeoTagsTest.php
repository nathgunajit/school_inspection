<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use Tests\TestCase;

/** 08-12-2026 (user request): tab title "… · Assam School Monitoring Application, SSA, Govt of Assam" and SEO tags. */
class SeoTagsTest extends TestCase
{
    private const SITE = 'Assam School Monitoring Application, SSA, Govt of Assam';

    public function test_login_page_has_title_and_seo_tags(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('<title>Sign in · '.self::SITE.'</title>', false)
            ->assertSee('<meta name="description" content="', false)
            ->assertSee('<meta name="keywords" content="', false)
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertSee('<link rel="canonical" href="'.route('login').'">', false)
            ->assertSee('<meta property="og:title" content="Sign in · '.self::SITE.'">', false)
            ->assertSee('property="og:image" content="'.url('logo/SSA%20LOGO.png').'"', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false)
            ->assertSee('<meta name="author" content="Samagra Shiksha Axom (SSA), Government of Assam">', false);
    }

    public function test_signed_in_inspection_step_has_the_title(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));

        $this->actingAs($officer)->get(route('inspections.step', [$i, 4]))->assertOk()
            ->assertSee('<title>Inspection · Classroom · '.self::SITE.'</title>', false)
            ->assertSee('property="og:site_name" content="'.self::SITE.'"', false);
    }

    public function test_error_page_has_the_title(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound()->assertSee('· '.self::SITE.'</title>', false);
    }
}
