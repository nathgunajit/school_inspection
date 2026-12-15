<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use App\Models\VskCall;
use App\Verification\VerificationDefinition as VD;
use Tests\TestCase;

/**
 * 11-12-2026 (user requests, round 13): the VSK sees how far a CRCC inspecting a school is from it (now and where the
 * inspection was started); the Verify page has the video on one side and the questions on the other (the default Jitsi
 * server allows framing), the Call room checklist CQ_xx and expert questions VER_25–VER_36, answers coloured by meaning;
 * Clusters & CRCCs rows have a cluster icon, the Inspections icon by the name and the last video call's report.
 */
class VskRoundThirteenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function online(User $u): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 't-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    private function makeCall(User $vsk, User $crcc, array $x = []): VskCall
    {
        return VskCall::create($x + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(), 'room' => VskCall::newRoom(),
            'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    public function test_the_desk_shows_how_far_an_inspecting_crcc_is_from_the_school(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Ritu Away']);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['name' => 'Delta LP School', 'latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $draft = $this->startInspection($crcc, $school);
        // started about 1.5 km north of the school, and still there now
        $draft->forceFill(['start_lat' => 26.1580, 'start_lng' => 91.7362])->save();
        $this->online($crcc);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1580, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertStringContainsString('Away from Delta LP School · 1.5 km', $html); // the Active CRCC card (crcc-where)
        $this->assertStringContainsString('Started 1.5 km away', $html); // insp-distance
        $this->assertStringContainsString('insp-dist is-away', $html);
        $this->assertMatchesRegularExpression('/class="ts-away"[^>]*>.*Away · 1\.5 km/s', $html); // Today's Schools "At school"
        $this->assertStringNotContainsString('26.158', $html); // never the coordinates (rule 16)

        // the Clusters inspections popup shows the start distance too
        $this->get(route('vsk.inspections-popup', ['cluster' => $this->cluster->id]))->assertOk()->assertSee('Started 1.5 km away');
    }

    public function test_the_verify_page_has_the_video_side_the_checklist_and_coloured_answers(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $insp = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$insp->id])->save();
        $insp = $insp->fresh();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        // the default server allows framing (migration 2026_12_11_000001 / VideoCallSetting::DEFAULT_JITSI)
        $this->assertSame('https://meet.element.io', VideoCallSetting::current()->jitsiBase());
        $this->assertTrue(VideoCallSetting::current()->embeddable());

        // no call open: the video side is the CRCC with the call actions
        $html = $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()
            ->assertSee('vf-call-panel is-idle', false)->assertSee('Schedule call')->assertSee('Call checklist')
            ->assertSee('Learning levels (FLN)')->assertSee('Safety, inclusion &amp; community', false)->getContent();
        foreach (['CQ_01', 'CQ_08', 'VER_25', 'VER_30', 'VER_34', 'VER_35', 'VER_36'] as $code) {
            $this->assertStringContainsString('data-vf-extra="'.$code.'"', $html);
        }
        foreach (['class="tone-good"', 'class="tone-bad"', 'class="tone-mid"', 'choice-group seg'] as $chip) { // round 14: wizard rows
            $this->assertStringContainsString($chip, $html);
        }

        // Join & verify: the call inside the page; the Call room checklist of that call starts the CQ answers
        $call = $this->makeCall($vsk, $crcc, ['inspection_id' => $insp->id, 'school_id' => $insp->school_id, 'stage' => 'after',
            'checklist' => ['CQ_01' => ['a' => 'yes', 'r' => ''], 'CQ_02' => ['a' => 'no', 'r' => 'Two absent']]]);
        $html = $this->get(route('verifications.edit', ['inspection' => $insp, 'call' => $call->getRouteKey()]))->assertOk()
            ->assertSee('vf-call-frame', false)->getContent();
        $this->assertMatchesRegularExpression('/id="vx-CQ_01-yes"[^>]*checked/', $html);
        $this->assertMatchesRegularExpression('/id="vx-CQ_02-no"[^>]*checked/', $html);

        // the answers are saved like the VER questions (only known options)
        $this->put(route('verifications.save', $insp), ['action' => 'save', 'call' => $call->getRouteKey(), 'extra' => [
            'CQ_01' => 'yes', 'CQ_03' => 'na', 'CQ_04' => 'maybe', 'VER_25' => 'partly', 'VER_35' => ['fln', 'bogus'], 'VER_36' => 'Daily reading time.']])
            ->assertSessionHasNoErrors();
        $v = InspectionVerification::firstOrFail();
        $a = $v->extraAnswers();
        $this->assertSame(['yes', 'na', 'partly', ['fln'], 'Daily reading time.'], [$a['CQ_01'], $a['CQ_03'], $a['VER_25'], $a['VER_35'], $a['VER_36']]);
        $this->assertArrayNotHasKey('CQ_04', $a);
        $this->assertSame(['t-ok', 't-bad', 't-warn', 't-na'], [VD::tone('yes'), VD::tone('no'), VD::tone('partly'), VD::tone('na')]);

        // the verification page groups the answers and colours them
        $this->get(route('verifications.show', $v))->assertOk()->assertSee('vf-ans t-ok', false)->assertSee('vf-ans t-na', false)
            ->assertSee('Call checklist')->assertSee('Reading &amp; maths (FLN)', false);
    }

    public function test_clusters_rows_have_the_icons_and_the_last_video_call_report(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Ritu Called']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $when = now()->subDay()->setTime(11, 0);
        $call = $this->makeCall($vsk, $crcc, ['scheduled_at' => $when, 'status' => VskCall::COMPLETED, 'duration_seconds' => 900,
            'checklist' => ['CQ_01' => ['a' => 'yes', 'r' => '']]]);
        $insp = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now()])->save();
        $v = InspectionVerification::create(['inspection_id' => $insp->id, 'user_id' => $vsk->id, 'status' => InspectionVerification::SUBMITTED,
            'result' => 'verified', 'vsk_call_id' => $call->id, 'submitted_at' => now()]);

        $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()
            ->assertSee('vsk-crow-cic', false)->assertSee('bi-diagram-3-fill', false)
            // 11-12-2026 (round 16): Inspection and Call report are their own columns; the report covers the page's period
            ->assertSee('class="vsk-crow-btn is-insp"', false)->assertSee('Call report')->assertSee('last '.$when->format('d M').' · 15 min')
            ->assertSee(e(route('reports.vsk-calls', ['period' => 'custom', 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString(), 'crcc' => $crcc->id])), false)
            ->assertSee(route('verifications.show', $v), false);
    }
}
