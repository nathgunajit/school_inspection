<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use App\Models\VskCall;
use App\Support\RequestMemo;
use Tests\TestCase;

/**
 * 11-12-2026 (round 14, user requests): the call frame may pass camera / mic to the Jitsi server (they did not work: the
 * `allow` list named only this site, the frame's src); the Call room questions are wizard rows; on the Desk's Today's
 * Schools a CRCC online, at the school and inspecting is a green row with a one-tap Video call now.
 */
class VskRoundFourteenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function newCall($vsk, $crcc): VskCall
    {
        return VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    public function test_the_call_frame_lets_the_jitsi_server_use_camera_and_mic(): void
    {
        VideoCallSetting::current()->fill(['jitsi_base' => 'https://meet.example.org/', 'jitsi_embeddable' => true, 'jitsi_checked_at' => now()])->save();
        RequestMemo::forget();
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc);

        $allow = $call->frameAllow();
        foreach (['camera', 'microphone', 'display-capture', 'autoplay', 'fullscreen'] as $f) {
            $this->assertStringContainsString($f." 'self' https://meet.example.org", $allow);
        }
        $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()
            ->assertSee('allow="camera &#039;self&#039; https://meet.example.org; microphone &#039;self&#039; https://meet.example.org', false)
            ->assertSee('Camera or mic not working?');
    }

    public function test_the_call_room_questions_look_like_the_wizard_and_still_save(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc);
        $call->update(['checklist' => ['CQ_01' => ['a' => 'yes', 'r' => '']]]);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()->getContent();
        $this->assertStringContainsString('class="q-block call-cl-item is-r33 is-answered is-a-yes"', $html); // 14-12-2026 (round 33): colour cards (were is-r22)
        $this->assertStringContainsString('class="choice-group seg call-cl-ans"', $html); // round 33
        // 14-12-2026 (round 33): the answers carry an icon
        $this->assertMatchesRegularExpression('~<label for="cl-cq_01-yes" class="tone-good"><i [^>]*></i>Yes</label>~', $html);
        $this->assertMatchesRegularExpression('~<label for="cl-cq_01-no" class="tone-bad"><i [^>]*></i>No</label>~', $html);
        $this->assertStringNotContainsString('data-answer', $html);

        $this->patchJson(route('vsk-calls.checklist', $call), ['cl' => ['CQ_02' => ['a' => 'no', 'r' => 'Two absent']]])->assertOk();
        $this->assertSame(['a' => 'no', 'r' => 'Two absent'], $call->fresh()->checklist['CQ_02']);
    }

    public function test_online_at_the_school_and_inspecting_is_green_with_a_one_tap_call(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Zara Inspecting']);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['name' => 'Ex LP School', 'latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $insp = $this->startInspection($crcc, $school);
        UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 'test-'.$crcc->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $from = strpos($html, 'id="vsk-today-schools"');
        $list = substr($html, $from, strpos($html, 'id="vsk-schedule-modal"', $from) - $from);
        $this->assertMatchesRegularExpression('/vsk-tsl-row st-live is-active\s+is-live/', $list); // round 16: + the state colour
        $this->assertStringContainsString('Live · At school', $list);
        // one tap: a Now call about this school and its draft inspection; Schedule stays as an icon
        $this->assertStringContainsString('name="when" value="now"', $list);
        $this->assertStringContainsString('name="school" value="'.$school->getRouteKey().'"', $list);
        $this->assertStringContainsString('name="inspection" value="'.$insp->getRouteKey().'"', $list);
        $this->assertStringContainsString('Instant call', $list);
        $this->assertStringContainsString('vsk-ts-sched-ic', $list);
    }
}
