<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Http\Controllers\VskController;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\User;
use App\Models\UserLoginLog;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, round 7): the Desk lists only the Active CRCCs (online or inspecting today, paged), Today's
 * Schools is its own list (one row per school, filter on the server), the schedule popup has a slim header and a button
 * that says what happens, the header button is "New call".
 */
class VskRoundSevenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function online(User $u): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 'test-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    private function todayRow(User $crcc, School $school, int $pos = 1): DailySchoolList
    {
        return DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => $pos, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
    }

    /** The clusters of $this->cluster's district (a VSK user on it sees them all). */
    private function districtClusters()
    {
        $district = \App\Models\Block::whereKey($this->cluster->block_id)->value('district_id');
        // enough clusters for a second page (the test data has only a few)
        for ($n = Cluster::query()->whereIn('block_id', \App\Models\Block::where('district_id', $district)->pluck('id'))->count(); $n < VskController::ACTIVE_PAGE + 1; $n++) {
            Cluster::create(['block_id' => $this->cluster->block_id, 'code' => '99'.str_pad((string) $n, 9, '0', STR_PAD_LEFT), 'name' => 'EXTRA '.$n, 'is_active' => true]);
        }

        return Cluster::query()->whereIn('block_id', \App\Models\Block::where('district_id', $district)->pluck('id'))->with('block.district')->orderBy('id')->get();
    }

    /** The Today's Schools section of the Desk (not the popup's school list). */
    private function section(string $html): string
    {
        $from = strpos($html, 'id="vsk-today-schools"');

        return substr($html, $from, strpos($html, 'id="vsk-schedule-modal"', $from) - $from); // round 9: full width, after the right rail
    }

    public function test_only_online_or_inspecting_crccs_are_active(): void
    {
        $clusters = $this->districtClusters();
        if ($clusters->count() < 3) {
            $this->markTestSkipped('needs three clusters in one district');
        }
        $on = $this->officer(UserLevel::Cluster, $clusters[0], ['name' => 'Online Officer']);
        $insp = $this->officer(UserLevel::Cluster, $clusters[1], ['name' => 'Inspecting Officer']);
        $this->officer(UserLevel::Cluster, $clusters[2], ['name' => 'Sleeping Officer']);
        $this->online($on);
        $this->startInspection($insp, $this->schoolIn($clusters[1])); // signs in as the CRCC; no login log, so offline
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('Active CRCCs')->getContent();
        $active = substr($html, strpos($html, 'id="vsk-active"'), strpos($html, 'id="vsk-today"') - strpos($html, 'id="vsk-active"'));
        $this->assertStringContainsString('Online Officer', $active);
        $this->assertStringContainsString('Inspecting Officer', $active);
        $this->assertStringContainsString('Offline · inspecting', $active);
        $this->assertStringNotContainsString('Sleeping Officer', $active);
        $this->assertStringContainsString('1 offline', $active);
    }

    public function test_active_crccs_page_by_ten(): void // 11-12-2026: ten a page (was eight)
    {
        $clusters = $this->districtClusters();
        if ($clusters->count() < VskController::ACTIVE_PAGE + 1) {
            $this->markTestSkipped('needs ACTIVE_PAGE + 1 clusters in one district');
        }
        foreach ($clusters->take(VskController::ACTIVE_PAGE + 1)->values() as $i => $c) {
            $this->online($this->officer(UserLevel::Cluster, $c, ['name' => sprintf('Crcc %02d', $i + 1)]));
        }
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        // the popup's CRCC list names everyone: read only the Active CRCCs section
        $active = fn ($html) => substr($html, $f = strpos($html, 'id="vsk-active"'), strpos($html, 'id="vsk-today"') - $f);
        $one = $active($this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent());
        $this->assertStringContainsString(sprintf('Crcc %02d', VskController::ACTIVE_PAGE), $one);
        $this->assertStringNotContainsString(sprintf('Crcc %02d', VskController::ACTIVE_PAGE + 1), $one);
        $this->assertStringContainsString('1–'.VskController::ACTIVE_PAGE.' of '.(VskController::ACTIVE_PAGE + 1), $one);
        $two = $active($this->get(route('vsk.desk', ['ac' => 2]))->assertOk()->getContent());
        $this->assertStringContainsString(sprintf('Crcc %02d', VskController::ACTIVE_PAGE + 1), $two);
        $this->assertStringNotContainsString('Crcc 01', $two);
    }

    public function test_todays_schools_is_a_separate_list_with_a_server_filter(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        [$a, $b] = School::where('cluster_id', $this->cluster->id)->orderBy('id')->take(2)->get()->all();
        $a->forceFill(['name' => 'Alpha LP School'])->save();
        $b->forceFill(['name' => 'Beta LP School'])->save();
        $this->todayRow($crcc, $a);
        $this->todayRow($crcc, $b, 2);
        $this->startInspection($crcc, $a);
        $this->online($crcc);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $list = $this->section($html);
        $this->assertStringContainsString('Alpha LP School', $list);
        $this->assertStringContainsString('Beta LP School', $list);
        $this->assertStringContainsString('Arjun Saikia', $list);
        $this->assertStringContainsString('Not started', $list);
        $this->assertStringContainsString('vsk-tsl-row', $list);
        $this->assertStringContainsString('Schedule a video call about Beta LP School', $list);

        $started = $this->get(route('vsk.desk', ['tsf' => 'started']))->assertOk()->getContent();
        $list = $this->section($started);
        $this->assertStringContainsString('Alpha LP School', $list);
        $this->assertStringNotContainsString('Beta LP School', $list);

        $none = $this->get(route('vsk.desk', ['tsf' => 'none']))->assertOk()->getContent();
        $list = $this->section($none);
        $this->assertStringContainsString('Beta LP School', $list);
        $this->assertStringNotContainsString('>Alpha LP School<', $list);
    }

    public function test_the_popup_header_is_slim_and_the_button_says_what_happens(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('New Video Call')
            ->assertSee('id="vsk-schedule-title">Video call</h5>', false)
            ->assertSee('data-vsk-submit-label>Schedule call</span>', false)
            ->assertDontSee('Schedule video call')->getContent();
        $this->assertStringNotContainsString('<span>1</span>Who', $html);
    }
}
