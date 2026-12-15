<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Exports\VskCallReportExport;
use App\Http\Controllers\VskCallReportController;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailyDisplaySetting;
use App\Models\DailySchoolList;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * 14-12-2026 (round 23): Today's Schools Generate (State Admin / District Programmer) and the Stop / Continue setting for
 * a completed list; the VSK Today's Schools rows without the dot and with four colours; the New Video Call button; the
 * Video Call Report Excel title block at the top left and PDF column widths.
 */
class RoundTwentyThreeTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]); // not depend on the weekday
    }

    /** Makes the CRCC's list and submits every school on it; returns the rows. */
    private function finishList($crcc)
    {
        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $rows = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->get();
        $this->assertNotEmpty($rows);
        foreach ($rows as $r) {
            $i = $this->startInspection($crcc, School::find($r->school_id));
            $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'R23/'.$i->id])->save();
            $r->update(['status' => 'visited', 'inspection_id' => $i->id]);
        }

        return $rows;
    }

    public function test_a_completed_list_stops_when_the_setting_says_stop(): void
    {
        DailyDisplaySetting::state()->update(['after_done' => 'stop']);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $rows = $this->finishList($crcc);

        $this->get(route('today.index'))->assertOk();
        $this->assertSame(0, DailySchoolList::where('officer_id', $crcc->id)->where('reason', 'repeat')->count());
        $this->assertSame($rows->count(), DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->count());
    }

    public function test_a_completed_list_continues_by_default(): void
    {
        $this->assertSame('continue', DailyDisplaySetting::state()->after_done);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->finishList($crcc);

        $this->get(route('today.index'))->assertOk();
        $this->assertGreaterThan(0, DailySchoolList::where('officer_id', $crcc->id)->where('reason', 'repeat')->count());
    }

    public function test_settings_save_stop_or_continue(): void
    {
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get(route('today.settings'))->assertOk()->assertSee('When the list is completed')
            ->assertSee('name="after_done"', false)->assertSee('Generate today')->getContent();
        $this->assertMatchesRegularExpression('#value="continue"\s+checked#', $html);

        $s = DailyDisplaySetting::state();
        $payload = ['scope' => 'state', 'enabled' => 1, 'levels' => ['cluster'], 'daily_limit' => 2, 'selection' => 'priority',
            'low_rating_below' => 50, 'recent_days' => 30, 'after_done' => 'stop'];
        $this->put(route('today.settings.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('stop', $s->fresh()->after_done);
        $this->put(route('today.settings.update'), ['after_done' => 'pause'] + $payload)->assertSessionHasErrors('after_done');
    }

    public function test_state_admin_generates_lists_for_every_or_one_district(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $other = $this->officer(UserLevel::Cluster, $this->otherCluster($this->cluster));
        $day = today()->toDateString();

        $this->actingAs($this->admin())->post(route('today.generate'), ['district_id' => $this->cluster->block->district_id])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(2, DailySchoolList::where('officer_id', $crcc->id)->where('list_date', $day)->count());
        $otherDistrict = $other->currentJurisdiction->district_id !== $crcc->currentJurisdiction->district_id;
        if ($otherDistrict) {
            $this->assertSame(0, DailySchoolList::where('officer_id', $other->id)->count(), 'only the picked district');
        }

        $this->post(route('today.generate'))->assertSessionHas('success');
        $this->assertSame(2, DailySchoolList::where('officer_id', $other->id)->where('list_date', $day)->count());
        $this->assertSame(2, DailySchoolList::where('officer_id', $crcc->id)->where('list_date', $day)->count(), 'a list is never made twice');
        $this->assertSame(1, AuditLog::where('action', 'daily_lists_generated')->get()->filter(fn ($a) => array_key_exists('district_id', $a->meta ?? []) && $a->meta['district_id'] === null)->count());
        $this->assertNotNull(\App\Jobs\GenerateTodayLists::lastRun(null));
        $this->get(route('today.settings'))->assertOk()->assertSee('Last run');
    }

    public function test_district_programmer_generates_only_their_district_and_a_crcc_cannot(): void
    {
        $dp = $this->districtProgrammer($this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $mine = $dp->currentJurisdiction->district_id;
        $elsewhere = DB::table('districts')->where('id', '!=', $mine)->value('id');

        $this->actingAs($dp)->get(route('today.settings'))->assertOk()->assertSee('Generate now');
        $this->post(route('today.generate'), ['district_id' => $elsewhere])->assertSessionHas('success');
        $this->assertSame(2, DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->count());
        $this->assertSame(1, AuditLog::where('action', 'daily_lists_generated')->get()->filter(fn ($a) => ($a->meta['district_id'] ?? 0) === (int) $mine)->count(), 'own district, whatever was posted');

        $this->actingAs($crcc)->post(route('today.generate'))->assertForbidden();
    }

    public function test_vsk_today_rows_have_no_dot_and_four_colours(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $row = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->orderBy('position')->firstOrFail();
        $i = $this->startInspection($crcc, School::find($row->school_id));
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'R23/'.$i->id])->save();
        $row->update(['status' => 'visited', 'inspection_id' => $i->id]);

        foreach ([route('vsk.desk'), route('vsk.clusters')] as $url) {
            $html = $this->actingAs($vsk)->get($url)->assertOk()->assertSee('<i class="sw st-done"></i>Inspected', false)->getContent();
            $this->assertStringNotContainsString('class="ts-dot', $html, $url);
        }
        $this->get(route('vsk.desk'))->assertSee('vsk-tsl-row st-done', false);
    }

    public function test_new_video_call_button_on_desk_and_video_calls(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $desk = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($desk, 'class="btn btn-new-call'), 'head and Today\'s calls');
        $this->assertStringContainsString('<small>Now or later</small>', $desk);
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('class="btn btn-new-call is-lg" data-vsk-schedule', false);
    }

    public function test_video_call_report_excel_title_is_top_left_and_pdf_widths_fit(): void
    {
        $this->assertEqualsWithDelta(100, array_sum(VskCallReportController::PDF_WIDTHS), 0.001);
        $this->assertCount(count(VskCallReportController::PDF_HEADS), VskCallReportController::PDF_WIDTHS);

        $export = new VskCallReportExport(VskCallReportController::HEADS, [], ['From: 01-12-2026'], 'Video Call Verification Report');
        $raw = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'r23').'.xlsx';
        file_put_contents($path, $raw);
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        $this->assertSame('A1', $sheet->getSelectedCells(), 'opens at the top left'); // before getStyle(), which selects
        $this->assertSame('A7', $sheet->getFreezePane());
        $this->assertCount(2, $sheet->getDrawingCollection(), 'both logos');
        $this->assertSame('VIDEO CALL VERIFICATION REPORT', $sheet->getCell('C3')->getValue());
        $this->assertSame('left', $sheet->getStyle('C3')->getAlignment()->getHorizontal());
        $this->assertStringStartsWith('From: 01-12-2026', (string) $sheet->getCell('A4')->getValue());
    }
}
