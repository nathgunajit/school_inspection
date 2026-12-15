<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\Notice;
use App\Models\School;
use App\Models\SchoolDisplaySetting;
use App\Models\User;
use App\Models\VideoCallSetting;
use App\Services\DashboardComparison;
use App\Support\RequestMemo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 14-12-2026 (round 31): District Programmer / Block MIS groups on the login page, the CRCC visits of a day and the
 * Top 10 on the graph dashboard, read-only notices, the removed Settings Overview / Inspection Schedules / duplicated
 * settings and the dropped tables and columns.
 */
class RoundThirtyOneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00'); // a Friday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function inspection(School $s, User $officer, string $date, string $status = 'submitted'): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $status === 'submitted' ? $date.' 11:00:00' : null, 'district_id' => $s->district_id, 'block_id' => $s->block_id,
            'cluster_id' => $s->cluster_id, 'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => $status, 'questionnaire_version' => 2,
        ]);
    }

    public function test_login_page_groups_the_district_programmer_and_block_mis(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $this->districtProgrammer($cluster, ['name' => 'Pranjal Bhuyan', 'mobile' => '9000000015']);
        $this->blockMis($cluster, ['name' => 'Nisha Talukdar', 'mobile' => '9000000025']);
        $this->officer(UserLevel::District, $cluster, ['name' => 'Rakesh Baruah', 'mobile' => '9000000011']);
        $this->officer(UserLevel::Block, $cluster, ['name' => 'Sanjay Das', 'mobile' => '9000000021']);

        $groups = $this->get(route('login'))->assertOk()
            ->assertSeeInOrder(['District', 'Rakesh Baruah', 'District Programmer', 'Pranjal Bhuyan', 'Block', 'Sanjay Das', 'Block MIS', 'Nisha Talukdar'])
            ->viewData('demoUsers');
        $this->assertSame(['Pranjal Bhuyan'], collect($groups['District Programmer'])->pluck('name')->all());
        $this->assertSame(['Nisha Talukdar'], collect($groups['Block MIS'])->pluck('name')->all());
        $this->assertNotContains('Pranjal Bhuyan', collect($groups[UserLevel::District->label()])->pluck('name')->all());
    }

    public function test_crcc_visits_count_clusters_by_schools_visited_that_day(): void
    {
        [$c1, $c2] = Cluster::with('block')->whereHas('schools')->orderBy('id')->take(2)->get()->all();
        $crcc1 = $this->officer(UserLevel::Cluster, $c1);
        $crcc2 = $this->officer(UserLevel::Cluster, $c2);
        $s1 = School::where('cluster_id', $c1->id)->where('status', 'active')->orderBy('id')->take(3)->get();
        $s2 = School::where('cluster_id', $c2->id)->where('status', 'active')->orderBy('id')->first();
        foreach ($s1 as $s) {
            $this->inspection($s, $crcc1, '2026-11-20', 'draft'); // three schools today, drafts count
        }
        $this->inspection($s2, $crcc2, '2026-11-20');
        $this->inspection($s2, $crcc2, '2026-11-19'); // another day
        $cancelled = School::where('cluster_id', $c2->id)->where('id', '!=', $s2->id)->orderBy('id')->first();
        $cancelled && $this->inspection($cancelled, $crcc2, '2026-11-20', 'cancelled'); // never counts
        $block = $this->officer(UserLevel::Block, $c2); // not a CRCC: not counted
        $this->inspection(School::where('cluster_id', $c2->id)->orderByDesc('id')->first(), $block, '2026-11-20');

        $total = School::where('status', 'active')->whereNotNull('cluster_id')->distinct()->count('cluster_id');
        $cp = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('CRCC school visits in a day')->assertSee('More than 2')->viewData('compare');
        $this->assertSame(['0' => $total - 2, '1' => 1, '2' => 0, 'more' => 1], $cp['visits']['counts']);
        $this->assertSame($total, $cp['visits']['total']);

        // another day (?day=), never after today
        $y = $this->get(route('dashboard', ['day' => '2026-11-19']))->assertOk()->viewData('compare')['visits'];
        $this->assertSame(['2026-11-19', 1], [$y['day'], $y['counts']['1']]);
        $this->assertSame('2026-11-20', $this->get(route('dashboard', ['day' => '2030-01-01']))->viewData('compare')['visits']['day']);
        $this->assertSame('2026-11-20', DashboardComparison::day('not a date')->toDateString());

        // a Block MIS sees only the clusters of their block
        $mis = $this->blockMis($c1);
        $mine = $this->actingAs($mis)->get(route('dashboard'))->assertOk()->viewData('compare')['visits'];
        $this->assertSame(School::where('block_id', $c1->block_id)->where('status', 'active')->distinct()->count('cluster_id'), $mine['total']);
        $this->assertSame($c1->block_id === $c2->block_id ? 1 : 0, $mine['counts']['1']);
        $this->assertSame(1, $mine['counts']['more']);
    }

    public function test_top_10_lists_areas_by_schools_inspected_in_the_period(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        foreach (School::where('cluster_id', $cluster->id)->orderBy('id')->take(2)->get() as $s) {
            $this->inspection($s, $officer, '2026-11-18');
        }
        $other = $this->otherCluster($cluster);
        $this->inspection($this->schoolIn($other), $this->officer(UserLevel::Cluster, $other), '2026-11-10');
        $this->inspection($this->schoolIn($other), $officer, '2026-10-10'); // last month: not counted

        $top = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertSee('Top 10 by inspections')
            ->assertSee('data-bs-target="#top10-district"', false)->viewData('compare')['top10'];
        $this->assertSame(['district', 'block', 'cluster'], array_keys($top));
        $this->assertSame([$cluster->label, $other->label], array_column($top['cluster'], 'name'));
        $this->assertSame([2, 1], array_column($top['cluster'], 'n'));
        $this->assertSame($cluster->block->district->label, $top['district'][0]['name']);

        // the District Programmer: blocks and clusters of their district only
        $dp = $this->actingAs($this->districtProgrammer($cluster))->get(route('dashboard'))->assertOk()
            ->assertDontSee('data-bs-target="#top10-district"', false)->viewData('compare')['top10'];
        $this->assertSame(['block', 'cluster'], array_keys($dp));
        $this->assertSame([$cluster->label], array_column($dp['cluster'], 'name'));
    }

    public function test_notices_are_read_only(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $admin = $this->admin();
        $notice = Notice::create(['type' => 'order', 'title' => 'Visit two schools', 'body' => 'Body', 'notice_date' => today()->toDateString(),
            'levels' => ['cluster'], 'status' => 'published', 'created_by' => $admin->id]);

        $this->actingAs($crcc)->get(route('notices.show', $notice))->assertOk()->assertDontSee('Acknowledge')->assertDontSee('notices/'.$notice->getRouteKey().'/acknowledge', false);
        $this->assertNotNull($notice->reads()->where('user_id', $crcc->id)->value('read_at'));
        $this->post('/notices/'.$notice->getRouteKey().'/acknowledge')->assertNotFound();
        $this->get('/notices/unread-count')->assertNotFound(); // the badge follows the bell check (alerts.count)
        $this->getJson(route('alerts.count'))->assertOk()->assertJsonPath('notices', 0);

        $this->actingAs($admin)->get(route('notices.show', $notice))->assertOk()->assertSee('Who has read it')->assertSee('Not read')->assertDontSee('Acknowledged');
        $this->assertFalse(Schema::hasColumn('notice_reads', 'acknowledged_at'));
    }

    public function test_removed_settings_modules_tables_and_columns(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/settings')->assertNotFound();
        $this->get('/schedules')->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Settings Overview')->assertDontSee('Inspection Schedules')
            ->assertSee('sidebar-close', false)->assertSee('Government of Assam');

        foreach (['inspection_schedules', 'inspection_schedule_items', 'infra_survey_photos', 'coverage_settings'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertFalse(Schema::hasColumn('daily_display_settings', 'weekly_off'));
        $this->assertFalse(Schema::hasColumn('daily_display_settings', 'skip_window'));
        $this->assertFalse(Schema::hasColumn('inspection_start_settings', 'schedules_enabled'));
        foreach (['near_highlight', 'near_radius_m', 'start_audio_only'] as $col) {
            $this->assertFalse(Schema::hasColumn('video_call_settings', $col), $col);
        }
        $this->assertFalse(Schema::hasIndex('schools', 'schools_area_type_index'));
    }

    public function test_the_call_highlight_uses_the_inspection_rules_distance(): void
    {
        SchoolDisplaySetting::current()->update(['radius_m' => 350]);
        RequestMemo::forget();
        $this->assertSame(350, VideoCallSetting::current()->nearRadius());

        $this->actingAs($this->admin())->get(route('admin.video-call-settings'))->assertOk()
            ->assertDontSee('name="near_radius_m"', false)->assertDontSee('Start with camera off');
    }
}
