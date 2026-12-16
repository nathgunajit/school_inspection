<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\School;
use App\Models\VskCall;
use App\Support\VskCallsDue;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 16-12-2026 (round 56): the fixes of Product Details/VIDEO_CALL_TEST_REPORT.md — the call clock (heartbeat, resume, a
 * stale heartbeat), missed calls, one booking per school, the reschedule stamp, per-user cache, alerts and labels.
 */
class RoundFiftySixTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function pair(): array
    {
        return [$this->officer(UserLevel::Vsk, $this->cluster), $this->officer(UserLevel::Cluster, $this->cluster)];
    }

    private function newCall($vsk, $crcc, array $extra = []): VskCall
    {
        return VskCall::create($extra + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    private function school(): School
    {
        return School::where('cluster_id', $this->cluster->id)->where('status', 'active')->orderBy('id')->firstOrFail();
    }

    public function test_reload_resumes_the_clock_and_a_beat_keeps_it(): void
    {
        [$vsk, $crcc] = $this->pair();
        $call = $this->newCall($vsk, $crcc, ['crcc_joined_at' => now()->subMinutes(5)]);

        // opening the room is not joining
        $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk();
        $this->assertNull($call->fresh()->vsk_joined_at);

        $this->postJson(route('vsk-calls.frame', $call), ['event' => 'joined'])->assertOk();
        $this->assertNotNull($call->fresh()->started_at);
        $this->postJson(route('vsk-calls.frame', $call), ['event' => 'beat'])->assertOk();
        $this->assertNotNull($call->fresh()->heartbeat_at);

        // a reload: pagehide sends "left" (the clock stops), the next page says "joined" (it runs on)
        $this->postJson(route('vsk-calls.frame', $call), ['event' => 'left'])->assertOk()->assertJsonPath('ended', true);
        $this->postJson(route('vsk-calls.frame', $call), ['event' => 'joined'])->assertOk()->assertJsonPath('ended', false);
        $fresh = $call->fresh();
        $this->assertNull($fresh->ended_at);
        $this->assertNull($fresh->duration_seconds);
        $this->assertNotNull($fresh->started_at);
    }

    public function test_a_vanished_browser_is_counted_up_to_its_last_heartbeat(): void
    {
        [$vsk, $crcc] = $this->pair();
        $call = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subMinutes(30), 'vsk_joined_at' => now()->subMinutes(30),
            'crcc_joined_at' => now()->subMinutes(30), 'started_at' => now()->subMinutes(30), 'heartbeat_at' => now()->subMinutes(25)]);

        $this->actingAs($vsk)->patch(route('vsk-calls.update', $call), ['action' => 'complete', 'outcome' => 'Done'])->assertRedirect();
        // 30 min ago → last heartbeat 25 min ago + 60 s = about 6 minutes, not 30
        $this->assertEqualsWithDelta(360, $call->fresh()->duration_seconds, 5);
    }

    public function test_missed_calls_close_cannot_be_joined_and_leave_upcoming(): void
    {
        [$vsk, $crcc] = $this->pair();
        $old = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subHours(3)]);
        $live = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subMinutes(20)]);
        $later = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->addHour()]);

        // not closed yet: still cannot be joined, and Upcoming leaves it out (Past shows it)
        $this->assertFalse($old->canJoinNow());
        $this->actingAs($crcc)->get(route('vsk-calls.join', $old))->assertRedirect(route('vsk-calls.index'))
            ->assertSessionHas('error', \App\Http\Controllers\VskCallController::MISSED_MSG);

        $this->assertSame(1, VskCall::closeMissed());
        $this->assertSame(VskCall::MISSED, $old->fresh()->status);
        $this->assertSame(VskCall::SCHEDULED, $live->fresh()->status);
        $this->assertSame(VskCall::SCHEDULED, $later->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'vsk_call_missed', 'auditable_id' => $old->id]);

        $this->actingAs($vsk)->get(route('vsk-calls.index', ['st' => VskCall::MISSED]))->assertOk()
            ->assertSee('Missed')->assertViewHas('upcoming', fn ($u) => $u->pluck('id')->sort()->values()->all() === collect([$live->id, $later->id])->sort()->values()->all());

        // the command closes them too
        $old2 = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subHours(2)]);
        $this->artisan('vsk-calls:remind')->assertSuccessful();
        $this->assertSame(VskCall::MISSED, $old2->fresh()->status);
    }

    public function test_a_school_is_booked_once_and_gets_a_school_agenda(): void
    {
        [$vsk, $crcc] = $this->pair();
        $school = $this->school();
        $at = now()->setTime(11, 0)->addDay()->format('Y-m-d H:i');
        $post = fn () => $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'school' => $school->getRouteKey(),
            'when' => 'later', 'scheduled_at' => $at, 'platform' => 'jitsi', 'agenda' => VskCall::DEFAULT_AGENDA]);

        $post()->assertSessionHasNoErrors();
        $post()->assertSessionHasErrors('with');
        $this->assertSame(1, VskCall::where('school_id', $school->id)->count());

        $call = VskCall::where('school_id', $school->id)->firstOrFail();
        $this->assertSame('School visit: '.$school->name, $call->agenda);
        $this->assertSame('School visit', $call->subjectLabel());
        $this->assertSame('General call', $this->newCall($vsk, $crcc)->subjectLabel());
    }

    public function test_reschedule_changes_the_stamp_and_only_the_pair_is_bumped(): void
    {
        [$vsk, $crcc] = $this->pair();
        $other = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->skip(1)->firstOrFail());
        $call = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->addMinutes(30)]);

        $before = VskCallsDue::stamp(VskCallsDue::for($crcc));
        $otherVersion = VskCallsDue::version($other->id);
        $crccVersion = VskCallsDue::version($crcc->id);
        $call->update(['scheduled_at' => now()->addMinutes(45)]);
        \App\Support\RequestMemo::forget('');
        $this->assertNotSame($before, VskCallsDue::stamp(VskCallsDue::for($crcc)));
        $this->assertGreaterThan($crccVersion, VskCallsDue::version($crcc->id));
        $this->assertSame($otherVersion, VskCallsDue::version($other->id));

        // a checklist save does not reset anyone's list
        $v = VskCallsDue::version($crcc->id);
        $call->forceFill(['checklist' => ['CQ_01' => ['a' => 'yes']], 'checklist_at' => now()])->save();
        $call->beat();
        $this->assertSame($v, VskCallsDue::version($crcc->id));
    }

    public function test_live_names_the_school_and_the_crcc_is_told_the_call_is_completed(): void
    {
        [$vsk, $crcc] = $this->pair();
        $school = $this->school();
        $call = $this->newCall($vsk, $crcc, ['school_id' => $school->id]);

        $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()
            ->assertJsonPath('live.school', $school->name.' ('.$school->udise_code.')');

        $this->actingAs($vsk)->patch(route('vsk-calls.update', $call), ['action' => 'complete', 'outcome' => 'Register checked'])->assertRedirect();
        $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()->assertJsonPath('alert.kind', 'video_call_completed');
    }

    public function test_alert_text_has_no_link_and_a_12_hour_time(): void
    {
        [$vsk, $crcc] = $this->pair();
        $at = now()->setTime(15, 0)->addDay();
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later',
            'scheduled_at' => $at->format('Y-m-d H:i'), 'platform' => 'jitsi'])->assertSessionHasNoErrors();
        $n = $crcc->notifications()->latest()->firstOrFail();
        $this->assertStringNotContainsString('Link:', $n->data['body']);
        $this->assertStringContainsString('03:00 PM', $n->data['title']);
    }

    public function test_call_report_and_donut_count_missed(): void
    {
        [$vsk, $crcc] = $this->pair();
        $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subHours(3)]);
        VskCall::closeMissed();
        Cache::flush();

        $this->actingAs($vsk)->get(route('reports.vsk-calls'))->assertOk()->assertSee('1 missed');
        $html = $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#chart-key vc-missed"></i><span>Missed</span><b>1</b>#', $html);
    }
}
