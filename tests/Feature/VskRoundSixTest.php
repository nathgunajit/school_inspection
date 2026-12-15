<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\SchoolDisplaySetting;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, round 6): verification = the questions only; To verify off the Desk; CRCCs / Logged in on the
 * Desk; a CRCC's GPS becomes the location of a school without one; a No Internet school needs no GPS; the VSK Near map
 * (school pins only); no This week card for VSK; Instant call for a CRCC online within the radius.
 */
class VskRoundSixTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function submitted(): Inspection
    {
        $i = $this->startInspection($this->officer(UserLevel::Cluster, $this->cluster), $this->schoolIn($this->cluster));
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$i->id])->save();

        return $i->fresh();
    }

    public function test_the_verify_form_asks_only_the_questions_and_submits_with_them(): void
    {
        $insp = $this->submitted();
        $insp->answers()->updateOrCreate(['question_code' => 'CND_01'], ['step' => 1, 'value' => 'pucca']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()
            // 10-12-2026 (round 10): one simple form, no tabs
            ->assertSee('id="vf-questions"', false)->assertSee('id="vf-result"', false)
            ->assertDontSee('name="item[CND_01][status]"', false)->assertDontSee('data-vf-all-correct', false)->getContent();
        $this->assertSame(0, substr_count($html, 'data-vf-tab='));

        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'result' => 'verified',
            'extra' => ['VER_01' => 'yes', 'VER_02' => 'partly', 'VER_03' => 'no', 'VER_07' => 'yes', 'VER_08' => 'yes', 'VER_09' => 'yes', 'VER_10' => 'yes', 'VER_15' => 'no', 'VER_20' => 'yes', 'VER_21' => 'yes', 'VER_22' => 'yes', 'VER_23' => 'yes', 'VER_14' => 'satisfactory']])
            ->assertRedirect()->assertSessionHas('success');
        $v = InspectionVerification::firstOrFail();
        $this->assertSame(InspectionVerification::SUBMITTED, $v->status);
        $this->assertSame('satisfactory', $v->extraAnswers()['VER_14']);
    }

    public function test_the_desk_has_no_to_verify_and_shows_crccs_and_logged_in(): void
    {
        $insp = $this->submitted();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()
            ->assertSee('<span>CRCCs</span>', false)->assertSee('<span>Logged in</span>', false)->assertSee('<span>Near now</span>', false) /* round 15: Near now is a counter and a tab */
            ->assertDontSee('id="vsk-to-verify"', false)->assertDontSee('Pending verification')->assertDontSee('Verify next')
            ->assertDontSee(route('verifications.edit', $insp), false);
        $this->get(route('vsk.clusters'))->assertOk()->assertSee('Registered CRCCs')->assertDontSee('Inspections to verify');
    }

    public function test_a_crcc_gives_a_school_without_a_location_their_gps_and_other_levels_stay_blocked(): void
    {
        SchoolDisplaySetting::current()->update(['radius_check' => true, 'radius_m' => 500]);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => null, 'longitude' => null])->save();
        $block = $this->officer(UserLevel::Block, $this->cluster);
        $this->actingAs($block)->post(route('inspections.start', $school), ['lat' => 26.4, 'lng' => 90.27, 'accuracy' => 10])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'no map location in the School Master'));
        $this->assertNull($school->fresh()->latitude);

        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        // too rough a position: refused, nothing saved
        $this->actingAs($crcc)->post(route('inspections.start', $school), ['lat' => 26.4, 'lng' => 90.27, 'accuracy' => 400])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'no map location yet'));
        $this->assertNull($school->fresh()->latitude);

        $this->post(route('inspections.start', $school), ['lat' => 26.4, 'lng' => 90.27, 'accuracy' => 12])->assertRedirect();
        $s = $school->fresh();
        $this->assertSame([26.4, 90.27, 'captured', $crcc->id], [$s->latitude, $s->longitude, $s->location_source, $s->location_captured_by]);
        $this->assertSame(1, Inspection::where('school_id', $school->id)->count());
        $this->assertTrue(AuditLog::where('action', 'school_location_captured')->exists());
        $this->get(route('schools.show', $s))->assertOk()->assertSee('Captured by CRCC');

        // an admin edit makes it the School Master's again
        $s->update(['latitude' => 26.41]);
        $this->assertSame('master', $s->fresh()->location_source);
    }

    public function test_a_no_internet_school_starts_without_gps(): void
    {
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.4, 'longitude' => 90.27])->save();
        $earlier = $this->startInspection($this->officer(UserLevel::Block, $this->cluster), $school);
        $earlier->answers()->updateOrCreate(['question_code' => 'NET_01'], ['step' => 1, 'value' => 'yes']);
        $earlier->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now()])->save();

        SchoolDisplaySetting::current()->update(['radius_check' => true, 'radius_m' => 500]);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->post(route('inspections.start', $school))->assertRedirect();
        $this->assertSame(1, Inspection::where('school_id', $school->id)->where('officer_id', $crcc->id)->count());
    }

    public function test_the_near_map_shows_a_crcc_on_the_school_pin_without_their_coordinates(): void
    {
        \App\Models\SchoolDisplaySetting::current()->update(['radius_m' => 200]); // 14-12-2026 (round 31): the Inspection Rules distance
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.4, 'longitude' => 90.27])->save();
        \App\Models\DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        \App\Models\UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 'test-'.$crcc->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.4005, 'lng' => 90.27, 'accuracy' => 10, 'located_at' => now()]);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $this->actingAs($vsk)->get(route('vsk.map'))->assertOk()->assertSee('id="vskMap"', false)->assertSee('Near now');
        $data = $this->getJson(route('vsk.map-data'))->assertOk()->json();
        $pin = collect($data['schools'])->firstWhere('udise', $school->udise_code);
        $this->assertTrue($pin['near']);
        $this->assertSame($crcc->name, $pin['crccs'][0]['name']);
        $this->assertGreaterThan(0, $pin['crccs'][0]['near_m']);
        $this->assertStringNotContainsString('26.4005', json_encode($data)); // the CRCC's own position is never sent
        $this->assertSame($crcc->name, $data['near'][0]['name']);

        // the Desk: Instant call for the CRCC online within the radius
        $this->get(route('vsk.desk'))->assertOk()->assertSee('Instant call ·');
    }

    public function test_inspections_in_my_area_has_no_this_week_card_for_vsk(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->actingAs($vsk)->get(route('inspections.area'))->assertOk()
            ->assertDontSee('data-recent="week"', false)->assertSee('data-recent="month"', false)->assertSee('Date from')->assertSee('name="from"', false);
        $this->actingAs($this->admin())->get(route('inspections.area'))->assertOk()->assertSee('data-recent="week"', false);
    }

    public function test_call_now_is_hidden_for_an_offline_crcc(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $html = view('vsk.partials.call-now', ['with' => $crcc, 'target' => '#x', 'online' => false])->render();
        $this->assertStringNotContainsString('Video call now', $html);
        $html = view('vsk.partials.call-now', ['with' => $crcc, 'target' => '#x', 'online' => true, 'near' => ['school' => 'A', 'm' => 80]])->render();
        $this->assertStringContainsString('Instant call · 80 m', $html);
    }
}
