<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\VskCall;
use App\Services\DailySchoolListService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 14-12-2026 (VSK round 22): the Clusters & CRCCs Period select, the Call room questions (remark off by default), no Not
 * Found when a call is ended or gone, and Today's Schools made without the CRCC and never left empty.
 */
class VskRoundTwentyTwoTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]); // not depend on the weekday
    }

    private function newCall($vsk, $crcc, array $extra = []): VskCall
    {
        return VskCall::create($extra + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    public function test_clusters_period_is_one_select_monthly_recommended(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()
            ->assertSee('name="period"', false)->assertSee('<option value="" selected>Monthly (recommended)</option>', false)
            ->assertSee('Custom range')->assertDontSee('vcr-periods', false)->getContent();
        // 15-12-2026 (round 42): the From / To boxes are in the form, hidden and disabled until Custom is picked (data-reveal)
        $this->assertStringContainsString('data-reveal="#vsk-dates" data-reveal-value="custom"', $html);
        $this->assertMatchesRegularExpression('/id="vsk-dates"\s+hidden/', $html);
        $this->assertMatchesRegularExpression('/name="from"[^>]*disabled/', $html);
        $this->assertLessThan(strpos($html, 'value="today"'), strpos($html, 'Monthly (recommended)'), 'Monthly first');

        $this->get(route('vsk.clusters', ['period' => 'custom']))->assertOk()
            ->assertSee('<option value="custom" selected>Custom range</option>', false)->assertSee('name="from"', false)->assertSee('name="to"', false);
    }

    public function test_call_room_remark_is_off_until_asked_and_a_saved_one_shows(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc, ['checklist' => ['CQ_02' => ['a' => 'no', 'r' => 'Two absent']]]);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()->assertSee('data-cl-remark-toggle', false)
            ->assertSee('data-cl-ring', false)->getContent(); // 14-12-2026 (round 33): the ring replaced the bar
        $this->assertMatchesRegularExpression('#id="cl-cq_01-r"[^>]*disabled#', $html);
        $this->assertMatchesRegularExpression('#id="cl-cq_01-rbox"\s+hidden#', $html);
        $this->assertDoesNotMatchRegularExpression('#id="cl-cq_02-r"[^>]*disabled#', $html);
        $this->assertStringContainsString('value="Two absent"', $html);
    }

    public function test_room_end_complete_and_cancel_land_on_real_pages(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc, ['vsk_joined_at' => now()->subMinutes(4)]);
        $room = route('vsk-calls.room', $call);

        // End: back in the Call room, whatever the previous URL was
        $this->actingAs($vsk)->from(route('vsk-calls.live'))->patch(route('vsk-calls.update', $call), ['action' => 'end', 'return' => 'room'])->assertRedirect($room);
        // Completed: the Video Calls list
        $this->from($room)->patch(route('vsk-calls.update', $call), ['action' => 'complete', 'outcome' => 'Discussed', 'return' => 'room'])
            ->assertRedirect(route('vsk-calls.index'));
        $this->assertSame(VskCall::COMPLETED, $call->fresh()->status);
        // pressed again (another tab): the list with a message, not an error page
        $this->from($room)->patch(route('vsk-calls.update', $call), ['action' => 'cancel', 'return' => 'room'])
            ->assertRedirect(route('vsk-calls.index'))->assertSessionHas('info', \App\Http\Controllers\VskCallController::CLOSED);

        // a missing outcome comes back to the room with Finish open and the message
        $two = $this->newCall($vsk, $crcc);
        $this->from(route('vsk-calls.room', $two))->patch(route('vsk-calls.update', $two), ['action' => 'complete', 'return' => 'room'])
            ->assertRedirect(route('vsk-calls.room', $two));
        $this->get(route('vsk-calls.room', $two))->assertOk()->assertSee('The call was not finished.')->assertSee('collapse w-100 show', false);

        // Video Calls page: back to the page with its filters
        $list = route('vsk-calls.index', ['q' => 'x']);
        $this->from($list)->patch(route('vsk-calls.update', $two), ['action' => 'cancel', 'return' => 'calls'])->assertRedirect($list);
    }

    public function test_a_removed_call_never_shows_not_found(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc);
        [$room, $update, $frame] = [route('vsk-calls.room', $call), route('vsk-calls.update', $call), route('vsk-calls.frame', $call)];
        $call->delete(); // e.g. the demo calls seeded again

        $this->actingAs($vsk)->get($room)->assertRedirect(route('vsk-calls.index'))->assertSessionHas('info', \App\Http\Controllers\VskCallController::GONE);
        $this->patch($update, ['action' => 'end', 'return' => 'room'])->assertRedirect(route('vsk-calls.index'));
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('no longer available');
        $this->postJson($frame, ['event' => 'left'])->assertStatus(410)->assertJson(['gone' => true]);
    }

    public function test_a_list_is_filled_when_every_school_was_inspected_recently(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $schools = School::where('cluster_id', $this->cluster->id)->where('status', 'active')->orderBy('id')->get();
        $this->assertNotEmpty($schools);
        foreach ($schools as $n => $s) { // all inspected within the recent days (30), the first longest ago
            $i = $this->startInspection($crcc, $s);
            $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'R22/'.$s->id,
                'inspection_date' => today()->subDays(10 - $n)->toDateString()])->save();
        }

        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $rows = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->orderBy('position')->get();
        $this->assertCount(min(2, $schools->count()), $rows, 'never empty');
        $this->assertTrue($rows->every(fn ($r) => $r->source === 'auto' && $r->reason === 'repeat'));
        $this->assertSame($schools->first()->id, (int) $rows->first()->school_id, 'inspected longest ago first');
    }

    public function test_today_prepare_makes_and_fills_lists_once(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        // a list made empty earlier today (nothing qualified then)
        DB::table('daily_school_list_days')->insert(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'setting_stamp' => 'old',
            'created_at' => now(), 'updated_at' => now()]);
        $other = $this->officer(UserLevel::Cluster, $this->otherCluster($this->cluster));

        $this->artisan('today:prepare')->assertSuccessful();
        $this->assertSame(2, DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->count());
        $this->assertSame(2, DailySchoolList::where('officer_id', $other->id)->where('list_date', today()->toDateString())->count());

        $this->artisan('today:prepare')->assertSuccessful();
        $this->assertSame(4, DailySchoolList::where('list_date', today()->toDateString())->count(), 'made once');
    }

    public function test_a_vsk_page_makes_a_missing_crcc_list_after_the_response(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->assertSame(0, DailySchoolList::where('officer_id', $crcc->id)->count());

        $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk();
        $this->assertSame(2, DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->count());
        $this->assertTrue(app(DailySchoolListService::class)->dayMarker($crcc, today()->toDateString()) !== null);
    }
}
