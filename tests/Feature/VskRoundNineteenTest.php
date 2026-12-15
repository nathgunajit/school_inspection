<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VskCall;
use Tests\TestCase;

/**
 * 11-12-2026 (round 19, user requests): the VSK's Join is "Video Call"; Video Calls has filters (search, CRCC, From–To)
 * and Upcoming / Past tabs; the CRCC's Today's Schools rows are coloured by state.
 */
class VskRoundNineteenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function newCall($vsk, $crcc, array $extra = []): VskCall
    {
        return VskCall::create($extra + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    private function online($user): void
    {
        UserLoginLog::create(['user_id' => $user->id, 'mobile' => $user->mobile, 'status' => 'success', 'session_id' => 'test-'.$user->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    public function test_the_vsk_sees_video_call_and_the_crcc_join(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->newCall($vsk, $crcc);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<i class="bi bi-camera-video-fill"></i></span><span class="vc-t">Video Call</span></a>', $html); // 14-12-2026 (round 25): <x-call-btn>
        $this->assertStringNotContainsString('Join &amp; verify', $html);
        $this->assertStringContainsString('Video Call opens', $html);
        $this->assertStringContainsString('<span class="vc-t">Video Call</span></a>', $this->get(route('vsk.desk'))->getContent());

        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertSee('<span class="vc-t">Join</span></a>', false);
    }

    public function test_video_calls_filters_and_tabs(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        [$s1, $s2] = [$this->schoolIn($this->cluster), \App\Models\School::where('cluster_id', $this->cluster->id)->where('status', 'active')->orderByDesc('id')->firstOrFail()];
        if ($s1->id === $s2->id) {
            $this->markTestSkipped('needs two schools in a cluster');
        }
        $this->newCall($vsk, $crcc, ['school_id' => $s1->id, 'agenda' => 'Agenda one']);
        $this->newCall($vsk, $crcc, ['school_id' => $s2->id, 'scheduled_at' => now()->addDays(8)->setTime(11, 0), 'agenda' => 'Agenda two']);
        $this->newCall($vsk, $crcc, ['status' => VskCall::COMPLETED, 'scheduled_at' => now()->subDays(3), 'outcome' => 'Done three days ago']);
        $this->newCall($vsk, $crcc, ['status' => VskCall::CANCELLED, 'scheduled_at' => now()->subDays(20), 'outcome' => 'Cancelled long ago']);
        $this->actingAs($vsk);

        $html = $this->get(route('vsk-calls.index'))->assertOk()->assertSee('id="calls-filter"', false)->getContent();
        $this->assertStringContainsString('data-up="today"', $html);
        $this->assertStringContainsString('data-st="cancelled"', $html);
        $this->assertStringContainsString(e($s1->name), $html);
        $this->assertStringContainsString(e($s2->name), $html);

        // search by school name keeps that call only
        $html = $this->get(route('vsk-calls.index', ['q' => $s2->name]))->assertOk()->getContent();
        $up = substr($html, strpos($html, 'id="calls-upcoming"'), strpos($html, 'id="calls-past"') - strpos($html, 'id="calls-upcoming"'));
        $this->assertStringContainsString(e($s2->name), $up);
        $this->assertStringNotContainsString('Agenda one', $up);

        // Upcoming: today only
        $this->assertStringNotContainsString('Agenda two', $this->get(route('vsk-calls.index', ['up' => 'today']))->getContent());

        // Past: cancelled only; From–To
        $past = fn ($q) => substr($c = $this->get(route('vsk-calls.index', $q))->getContent(), strpos($c, 'id="calls-past"'));
        $p = $past(['st' => 'cancelled']);
        $this->assertStringContainsString('Cancelled long ago', $p);
        $this->assertStringNotContainsString('Done three days ago', $p);
        $p = $past(['from' => now()->subDays(5)->toDateString(), 'to' => now()->toDateString()]);
        $this->assertStringContainsString('Done three days ago', $p);
        $this->assertStringNotContainsString('Cancelled long ago', $p);

        // CRCC filter: another CRCC's key keeps nothing; this CRCC keeps the calls
        $other = $this->officer(UserLevel::Cluster, Cluster::where('id', '!=', $this->cluster->id)->where('block_id', $this->cluster->block_id)->first() ?? $this->cluster);
        $this->assertStringContainsString('Agenda one', $this->get(route('vsk-calls.index', ['crcc' => $crcc->getRouteKey()]))->getContent());
        if ($other->id !== $crcc->id) {
            $this->assertStringNotContainsString('Agenda one', $this->get(route('vsk-calls.index', ['crcc' => $other->getRouteKey()]))->getContent());
        }
    }

    public function test_the_crcc_school_list_rows_are_coloured(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $this->startInspection($crcc, $school);
        $this->online($crcc);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('vsk-tdl-item st-live', false);
        $this->get(route('vsk.clusters'))->assertOk()->assertSee('vsk-tdl-legend', false)->assertSee('vsk-tdl-item st-live', false);
    }
}
