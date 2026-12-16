<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Http\Controllers\EvidenceController;
use App\Jobs\GenerateTodayLists;
use App\Models\Cluster;
use App\Models\DailyDisplaySetting;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Notifications\TodayListChanged;
use App\Services\DailySchoolListService;
use App\Services\HolidayCalendar;
use App\Support\QrCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 16-12-2026 (round 58): fixes from Product Details/TODAY_INSPECTION_TEST_REPORT.md (round 57). */
class RoundFiftyEightTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
        $base = School::where('cluster_id', $this->cluster->id)->orderBy('id')->firstOrFail();
        foreach ([1, 2, 3] as $n) {
            $base->replicate()->fill(['udise_code' => '1899999998'.$n, 'name' => 'Round58 School '.$n])->save();
        }
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        QrCode::$gdCheck = null;
    }

    private function rows(int $officerId, ?string $source = null)
    {
        return DailySchoolList::where('officer_id', $officerId)->where('list_date', today()->toDateString())
            ->when($source, fn ($q) => $q->where('source', $source))->get();
    }

    public function test_h1_qr_code_is_left_out_without_gd(): void
    {
        QrCode::$gdCheck = fn () => false;
        $this->assertNull(QrCode::dataUri('https://example.test/x'));
        QrCode::$gdCheck = null;
    }

    public function test_m1_m2_lock_note_has_no_template_code_and_a_bad_date_is_today(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->get(route('today.index', ['date' => 'abc']))->assertOk()->assertSee('Schools for '.today()->format('D, d M Y'));
        $this->get(route('today.index', ['date' => '2026-02-31']))->assertOk();
        DB::table('daily_school_list_days')->where('officer_id', $crcc->id)->update(['locked_at' => now()]);

        $block = $this->officer(UserLevel::Block, $this->cluster);
        $this->actingAs($block)->get(route('today.assign', ['officer' => $crcc->id, 'date' => 'abc']))->assertOk()
            ->assertDontSee('@if', false)->assertSee('replaced unless the State Administrator allows changes.');
        $this->actingAs($this->admin())->get(route('today.assign', ['officer' => $crcc->id]))->assertOk()
            ->assertDontSee('@if', false)->assertSee('removed or replaced.');
    }

    public function test_m3_assign_only_up_to_seven_days_ahead_and_l10_nothing_new_is_a_warning(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $block = $this->officer(UserLevel::Block, $this->cluster);
        $id = School::where('cluster_id', $this->cluster->id)->orderBy('id')->value('id');
        $far = today()->addDays(DailySchoolListService::ASSIGN_AHEAD_DAYS + 1)->toDateString();

        $this->actingAs($block)->post(route('today.assign.store'), ['officer_id' => $crcc->id, 'date' => $far, 'school_ids' => [$id]])
            ->assertSessionHasErrors(['date' => 'Pick a date from today up to 7 days ahead.']);
        $this->assertSame(0, DailySchoolList::where('officer_id', $crcc->id)->count());
        $this->get(route('today.assign', ['officer' => $crcc->id]))->assertSee('max="'.today()->addDays(7)->toDateString().'"', false);

        $this->post(route('today.assign.store'), ['officer_id' => $crcc->id, 'date' => today()->toDateString(), 'school_ids' => [$id]])->assertSessionHas('success');
        $this->post(route('today.assign.store'), ['officer_id' => $crcc->id, 'date' => today()->toDateString(), 'school_ids' => [$id]])
            ->assertSessionHas('warning', "These schools are already on {$crcc->name}'s list for that day.");

        // the alert shows the year for a day of another year
        $this->assertSame('Your school list for 06 Jan 2031 was changed',
            (new TodayListChanged('2031-01-06', 'x', 'y'))->toArray($crcc)['title']);
    }

    public function test_m4_a_short_skip_reason_keeps_the_row_open_with_the_message(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $row = $this->rows($crcc->id)->first();
        $this->from(route('today.index'))->post(route('today.skip', $row), ['reason' => 'ab', 'row' => $row->id])
            ->assertRedirect(route('today.index'))->assertSessionHasErrors('reason');
        $this->get(route('today.index'))->assertSee('collapse today-skip show', false)->assertSee('Write at least 3 characters')
            ->assertSee('minlength="3"', false);
        $this->assertSame('pending', $row->fresh()->status);
    }

    public function test_m5_generate_counts_only_officers_who_get_a_list(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $block = $this->officer(UserLevel::Block, $this->cluster);
        $ids = GenerateTodayLists::officers(null)->pluck('id');
        $this->assertTrue($ids->contains($crcc->id));
        $this->assertFalse($ids->contains($block->id), 'Block officers get no list by default');

        $district = app(HolidayCalendar::class)->districtOf($crcc);
        $own = DailyDisplaySetting::state()->replicate();
        $own->district_id = $district;
        $own->levels = ['cluster', 'block'];
        $own->save();
        \App\Support\RequestMemo::forget();
        $this->assertTrue(GenerateTodayLists::officers($district)->pluck('id')->contains($block->id));
        $this->assertTrue(GenerateTodayLists::officers(null)->pluck('id')->contains($block->id));
    }

    public function test_m6_assigned_schools_are_extra_and_the_officer_is_told_when_a_refresh_removes_schools(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $block = $this->officer(UserLevel::Block, $this->cluster);
        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $auto = $this->rows($crcc->id, 'auto')->pluck('school_id');
        $this->assertCount(2, $auto);

        $free = School::where('cluster_id', $this->cluster->id)->where('status', 'active')->whereNotIn('id', $auto)->orderBy('id')->take(2)->pluck('id')->all();
        $this->actingAs($block)->post(route('today.assign.store'), ['officer_id' => $crcc->id, 'date' => today()->toDateString(), 'school_ids' => $free])->assertSessionHas('success');
        $this->assertCount(2, $this->rows($crcc->id, 'manual'));

        // a settings change refreshes the list: the automatic schools still fill the limit next to the assigned ones
        DailyDisplaySetting::state()->update(['recent_days' => 29]);
        $this->actingAs($crcc)->get(route('today.index'))->assertOk()->assertSee('+ assigned');
        $this->assertCount(2, $this->rows($crcc->id, 'auto'));
        $this->assertCount(2, $this->rows($crcc->id, 'manual'));

        // a lower limit removes an automatic school, and the officer is told
        DailyDisplaySetting::state()->update(['daily_limit' => 1]);
        $this->get(route('today.index'))->assertOk();
        $this->assertCount(1, $this->rows($crcc->id, 'auto'));
        $this->assertCount(2, $this->rows($crcc->id, 'manual'));
        $this->assertTrue($crcc->fresh()->notifications()->where('type', TodayListChanged::class)
            ->get()->contains(fn ($n) => str_contains($n->data['body'] ?? '', "Today's Schools settings")));
    }

    public function test_l3_settings_messages_use_plain_field_names(): void
    {
        $this->actingAs($this->admin())->from(route('today.settings'))->put(route('today.settings.update'), [
            'scope' => 'state', 'enabled' => 1, 'levels' => ['cluster'], 'daily_limit' => 2, 'selection' => 'priority',
            'low_rating_below' => 60, 'recent_days' => 30, 'max_distance_km' => 0,
        ])->assertSessionHasErrors(['max_distance_km' => 'The maximum distance (km) field must be at least 1.']);
    }

    public function test_l9_a_fake_pdf_is_not_readable(): void
    {
        $this->assertFalse(EvidenceController::readablePdf(UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4 hello')));
        $this->assertTrue(EvidenceController::readablePdf(UploadedFile::fake()->createWithContent('ok.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")));
    }

    public function test_l11_continue_as_shows_the_whole_name(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->get(route('login'))->assertSee('Continue as '.$crcc->name);
        $this->actingAs($this->admin())->get(route('login'))->assertSee('Continue as State Administrator');
    }
}
