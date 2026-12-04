<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailyDisplaySetting;
use App\Models\School;
use Tests\TestCase;

/** 04-12-2026 (user request): Today's schools 5 per page; Continue where you left off at most 5. */
class DashboardListLimitsTest extends TestCase
{
    private function moreSchools(Cluster $cluster, int $n): void
    {
        $base = School::where('cluster_id', $cluster->id)->orderBy('id')->firstOrFail();
        for ($k = 1; $k <= $n; $k++) {
            $base->replicate()->fill(['udise_code' => '18777777'.str_pad((string) $k, 3, '0', STR_PAD_LEFT), 'name' => 'Paged School '.$k])->save();
        }
    }

    public function test_todays_schools_show_five_per_page(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $this->moreSchools($cluster, 12);
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        DailyDisplaySetting::state()->update(['daily_limit' => 12]); // above the form's limit of 10, as carried-forward schools can be
        $crcc = $this->officer(UserLevel::Cluster, $cluster);

        $page1 = $this->actingAs($crcc)->get(route('dashboard'))->assertOk()
            ->assertSee('0 of 12 visited')->assertSee('ts_page=2', false)->assertSee('id="today-schools"', false);
        $this->assertSame(5, substr_count(explode('Today\'s plan', explode('id="today-schools"', $page1->getContent())[1])[0], 'class="plan-no'));

        $page3 = $this->get(route('dashboard', ['ts_page' => 3]))->assertOk()->assertSee('0 of 12 visited');
        $panel = explode('id="today-schools"', $page3->getContent())[1];
        $this->assertSame(2, substr_count(explode('Recent submissions', $panel)[0], 'class="plan-no'));
        $this->assertStringContainsString('>11</span>', $panel); // numbering goes on from pages 1 and 2
    }

    public function test_continue_where_you_left_off_shows_at_most_five(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $this->moreSchools($cluster, 6);
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        School::where('cluster_id', $cluster->id)->orderBy('id')->take(7)->get()->each(fn ($s) => $this->startInspection($officer, $s));

        $html = $this->actingAs($officer)->get(route('dashboard'))->assertOk()
            ->assertSee(route('inspections.mine', ['status' => 'draft']), false)->getContent();
        $this->assertSame(5, substr_count($html, 'class="dash-ring"'));
    }
}
