<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Http\Middleware\RunDueAlerts;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\UserJurisdiction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Round 37 (15-12-2026): Today's Schools lists of officers whose cluster has no Active school. */
class RoundThirtySevenTest extends TestCase
{
    private Cluster $empty;

    private Cluster $other;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        $this->empty = Cluster::orderBy('id')->firstOrFail();
        $this->other = Cluster::where('block_id', $this->empty->block_id)->whereKeyNot($this->empty->id)->orderBy('code')->firstOrFail();
        $base = School::where('cluster_id', $this->empty->id)->orderBy('id')->firstOrFail();
        foreach ([1, 2, 3] as $n) { // the other cluster has enough active schools
            $base->replicate()->fill(['udise_code' => '1899999997'.$n, 'name' => 'Other School '.$n, 'cluster_id' => $this->other->id, 'status' => 'active'])->save();
        }
    }

    public function test_an_officer_of_a_cluster_with_only_closed_schools_is_moved_and_gets_a_list(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->empty);
        School::where('cluster_id', $this->empty->id)->update(['status' => 'closed']);

        $this->actingAs($crcc)->get(route('today.index'))->assertOk()->assertSee('No active school in your area');
        $this->assertSame(0, DailySchoolList::where('officer_id', $crcc->id)->count());

        Artisan::call('officers:relocate-empty-clusters'); // dry run
        $this->assertSame($this->empty->id, (int) $crcc->fresh()->currentJurisdiction->cluster_id);

        Artisan::call('officers:relocate-empty-clusters', ['--force' => true]);
        $this->assertSame($this->other->id, (int) $crcc->fresh()->currentJurisdiction->cluster_id);
        $this->assertSame(1, UserJurisdiction::where('user_id', $crcc->id)->whereNull('end_date')->count());
        $this->assertSame(1, UserJurisdiction::where('user_id', $crcc->id)->whereNotNull('end_date')->count());
        $this->assertSame(1, AuditLog::where('action', 'officer_relocated_empty_cluster')->count());

        $rows = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->with('school')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn ($r) => $r->school->cluster_id === $this->other->id && $r->school->status === 'active'));
        $this->actingAs($crcc->fresh())->get(route('today.index'))->assertOk()->assertDontSee('No active school in your area');
    }

    public function test_carried_schools_that_were_closed_are_replaced(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->other);
        $closed = School::where('cluster_id', $this->other->id)->orderBy('id')->take(2)->get();
        $day = today()->toDateString();
        \DB::table('daily_school_list_days')->insert(['officer_id' => $crcc->id, 'list_date' => $day,
            'setting_stamp' => $this->app->make(\App\Services\DailySchoolListService::class)->settingFor($crcc)->listStamp(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($closed as $i => $s) {
            DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => $day, 'school_id' => $s->id, 'position' => $i + 1,
                'reason' => 'carried', 'source' => 'carried', 'status' => 'pending']);
            $s->update(['status' => 'closed']);
        }
        Cache::add('today-fill:'.$crcc->id.':'.$day, 1, 600); // fillEmpty() already looked: only dropInactive() refills

        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $rows = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', $day)->with('school')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn ($r) => $r->school->status === 'active'));
    }

    public function test_page_views_make_todays_lists_without_the_scheduler(): void
    {
        config(['inspection.daily_list.alert_fallback' => true]);
        $crcc = $this->officer(UserLevel::Cluster, $this->other);
        $viewer = $this->officer(UserLevel::Block, $this->other); // any signed-in page view
        Cache::forget(RunDueAlerts::LOCK);
        Cache::forget(RunDueAlerts::PREPARE_LOCK);
        $this->travelTo(today()->setTime(9, 0));

        $this->actingAs($viewer)->get(route('dashboard'))->assertOk();
        $this->assertSame(2, DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->count(), 'made by the page view');
        $this->assertTrue(Cache::has(RunDueAlerts::PREPARE_LOCK));
    }
}
