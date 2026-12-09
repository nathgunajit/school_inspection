<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Exports\ArrayExport;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\Holiday;
use App\Models\Permission;
use App\Models\School;
use App\Services\HolidayCalendar;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** V14 item 3 (25-11-2026): holiday calendar with state and district (local) holidays. */
class HolidayCalendarTest extends TestCase
{
    private function districtAdmin(Cluster $cluster)
    {
        $u = $this->officer(UserLevel::District, $cluster);
        $this->grant($u, Permission::MANAGE_USERS);

        return $u->fresh();
    }

    public function test_state_admin_adds_state_and_district_holidays_and_officers_see_their_own(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster);
        $admin = $this->admin();
        $date = today()->addDays(3)->toDateString();

        $this->actingAs($admin)->post(route('holidays.store'), ['date' => $date, 'name' => 'Bohag Bihu'])->assertRedirect();
        $this->post(route('holidays.store'), ['date' => $date, 'name' => 'Local Mela', 'district_id' => $other->block->district_id])->assertRedirect();
        $this->post(route('holidays.store'), ['date' => $date, 'name' => 'Bohag Bihu'])->assertSessionHasErrors('name'); // duplicate
        $this->assertSame(2, Holiday::count());
        $this->assertTrue(AuditLog::where('action', 'holiday_created')->exists());

        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $this->actingAs($officer)->get(route('holidays.index', ['month' => substr($date, 0, 7)]))->assertOk()
            ->assertSee('Bohag Bihu')->assertDontSee('Local Mela')->assertDontSee('Add holiday');
        $this->post(route('holidays.store'), ['date' => $date, 'name' => 'X'])->assertForbidden();

        $calendar = app(HolidayCalendar::class);
        $this->assertTrue($calendar->isHoliday($date, $cluster->block->district_id));
        $this->assertSame('Bohag Bihu, Local Mela', $calendar->holiday($date, $other->block->district_id));
        $this->assertFalse($calendar->isWorkingDay($date, null));
    }

    public function test_district_officer_manages_only_own_district_holidays(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster);
        $own = $cluster->block->district_id;
        $u = $this->districtAdmin($cluster);
        $date = today()->addDays(5)->toDateString();

        $this->actingAs($u)->post(route('holidays.store'), ['date' => $date, 'name' => 'State try'])->assertSessionHasErrors('district_id');
        $this->post(route('holidays.store'), ['date' => $date, 'name' => 'Other try', 'district_id' => $other->block->district_id])->assertSessionHasErrors('district_id');
        $this->post(route('holidays.store'), ['date' => $date, 'name' => 'Raas Mahotsav', 'district_id' => $own])->assertRedirect();
        $h = Holiday::firstOrFail();

        $state = Holiday::create(['date' => $date, 'name' => 'Republic', 'district_id' => null]);
        $this->put(route('holidays.update', $state), ['date' => $date, 'name' => 'Changed'])->assertForbidden();
        $this->delete(route('holidays.destroy', $state))->assertForbidden();

        $this->put(route('holidays.update', $h), ['date' => $date, 'name' => 'Raas Utsav', 'district_id' => $own])->assertRedirect();
        $this->assertSame('Raas Utsav', $h->fresh()->name);
        $this->delete(route('holidays.destroy', $h))->assertRedirect();
        $this->assertNull(Holiday::find($h->id));
        $this->assertTrue(AuditLog::where('action', 'holiday_deleted')->exists());

        // a District officer without Manage users cannot add
        $plain = $this->officer(UserLevel::District, $cluster);
        $this->actingAs($plain)->post(route('holidays.store'), ['date' => $date, 'name' => 'Nope', 'district_id' => $own])->assertForbidden();
    }

    /** 27-11-2026: a holiday over a From – To range is one row per day; days already there are skipped. */
    public function test_a_local_holiday_can_be_added_over_a_date_range(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $own = $cluster->block->district_id;
        $u = $this->districtAdmin($cluster);
        $from = today()->addDays(10);
        $d = fn (int $n) => $from->copy()->addDays($n)->toDateString();
        Holiday::create(['date' => $d(1), 'name' => 'Local Mela', 'district_id' => $own]); // the middle day is already there

        $this->actingAs($u)->post(route('holidays.store'), ['date' => $d(0), 'date_to' => $d(2), 'name' => 'Local Mela', 'type' => 'gazetted', 'district_id' => $own])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'on 2 days') && str_contains($m, '1 day already there skipped'));
        $rows = Holiday::where('name', 'Local Mela')->where('district_id', $own)->orderBy('date')->pluck('date')->map(fn ($x) => substr((string) $x, 0, 10))->all();
        $this->assertSame([$d(0), $d(1), $d(2)], $rows);
        $calendar = app(HolidayCalendar::class);
        foreach ([0, 1, 2] as $n) {
            $this->assertFalse($calendar->isWorkingDay($d($n), $own), "day $n is a holiday in the district");
            $this->assertStringNotContainsString('Local Mela', (string) $calendar->holiday($d($n), $this->otherCluster($cluster)->block->district_id), 'not in another district');
        }
        $this->assertSame(2, AuditLog::where('action', 'holiday_created')->whereJsonContains('meta->range->from', $d(0))->count());

        // the whole range already there, To before From, longer than 31 days
        $this->post(route('holidays.store'), ['date' => $d(0), 'date_to' => $d(2), 'name' => 'Local Mela', 'district_id' => $own])->assertSessionHasErrors('name');
        $this->post(route('holidays.store'), ['date' => $d(2), 'date_to' => $d(0), 'name' => 'Backwards', 'district_id' => $own])->assertSessionHasErrors('date_to');
        $this->post(route('holidays.store'), ['date' => $d(0), 'date_to' => $d(31), 'name' => 'Too long', 'district_id' => $own])->assertSessionHasErrors('date_to');
        $this->assertSame(0, Holiday::whereIn('name', ['Backwards', 'Too long'])->count());

        // one day still works with To empty or equal to From; the State Admin can add a state range
        $this->post(route('holidays.store'), ['date' => $d(5), 'date_to' => '', 'name' => 'One day', 'district_id' => $own])->assertSessionHasNoErrors();
        $this->post(route('holidays.store'), ['date' => $d(6), 'date_to' => $d(6), 'name' => 'Same day', 'district_id' => $own])->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->post(route('holidays.store'), ['date' => $d(7), 'date_to' => $d(8), 'name' => 'State break'])->assertSessionHasNoErrors();
        $this->assertSame(2, Holiday::where('name', 'State break')->whereNull('district_id')->count());
        $this->get(route('holidays.index'))->assertOk()->assertSee('name="date_to"', false)->assertSee('To date');
    }

    /** 27-11-2026: a state holiday withdrawn for one district (a shorter summer vacation there); that district works those days. */
    public function test_a_state_holiday_can_be_withdrawn_for_a_district(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $a = $cluster->block->district_id;
        $b = $this->otherCluster($cluster)->block->district_id;
        $start = today()->addMonths(2)->startOfMonth()->addDays(2); // a Wednesday or so, never mind the weekday: weekly off is []
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]); // 03-12-2026: the Holiday Calendar setting
        $d = fn (int $n) => $start->copy()->addDays($n)->toDateString();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('holidays.store'), ['date' => $d(0), 'date_to' => $d(4), 'name' => 'Summer vacation'])->assertSessionHasNoErrors();

        $this->post(route('holidays.withdraw'), ['w_name' => 'Summer vacation', 'w_district_id' => $a, 'w_from' => $d(3), 'w_to' => $d(4),
            'w_reason' => 'Durga Puja holidays given instead', 'year' => $start->year])->assertRedirect()->assertSessionHas('success');
        $calendar = app(HolidayCalendar::class);
        foreach ([0, 1, 2] as $n) {
            $this->assertFalse($calendar->isWorkingDay($d($n), $a), "day $n still off in A");
        }
        foreach ([3, 4] as $n) {
            $this->assertTrue($calendar->isWorkingDay($d($n), $a), "day $n withdrawn in A");
            $this->assertNull($calendar->offReason($d($n), $a));
            $this->assertFalse($calendar->isWorkingDay($d($n), $b), "day $n still off in B");
            $this->assertFalse($calendar->isWorkingDay($d($n), null), 'the state calendar keeps it');
        }
        $this->assertCount(3, $calendar->between($d(0), $d(4), $a));
        $this->assertCount(5, $calendar->between($d(0), $d(4), $b));
        $this->assertTrue(AuditLog::where('action', 'holiday_withdrawn')->exists());

        // pages: the district view lists the withdrawal with Restore, the state view marks the rows
        $this->get(route('holidays.index', ['month' => substr($d(0), 0, 7), 'district' => $a]))->assertOk()
            ->assertSee('Withdrawn in this district')->assertSee('Durga Puja holidays given instead');
        $this->get(route('holidays.index', ['month' => substr($d(0), 0, 7)]))->assertOk()->assertSee('Withdrawn in 1 district');

        // already withdrawn days are skipped; nothing left to withdraw is refused; reason required
        $this->post(route('holidays.withdraw'), ['w_name' => 'Summer vacation', 'w_district_id' => $a, 'w_from' => $d(3), 'w_to' => $d(4), 'w_reason' => 'Again', 'year' => $start->year])
            ->assertSessionHasErrors('w_name', null, 'withdraw');
        $this->post(route('holidays.withdraw'), ['w_name' => 'Summer vacation', 'w_district_id' => $a, 'w_reason' => '', 'year' => $start->year])
            ->assertSessionHasErrors('w_reason', null, 'withdraw');
        $this->assertSame(2, \App\Models\HolidayWithdrawal::count());

        // the District Programmer of B may withdraw for B only; an ordinary District officer may not
        $dp = $this->districtProgrammer($this->otherCluster($cluster));
        $this->actingAs($dp)->post(route('holidays.withdraw'), ['w_name' => 'Summer vacation', 'w_district_id' => $a, 'w_reason' => 'x y z', 'year' => $start->year])->assertForbidden();
        $this->post(route('holidays.withdraw'), ['w_name' => 'Summer vacation', 'w_district_id' => $b, 'w_from' => $d(0), 'w_to' => $d(0), 'w_reason' => 'Local order', 'year' => $start->year])
            ->assertSessionHasNoErrors();
        $this->assertTrue(app(HolidayCalendar::class)->isWorkingDay($d(0), $b));
        $this->actingAs($this->officer(UserLevel::District, $cluster))->post(route('holidays.withdraw'), ['w_name' => 'Summer vacation', 'w_district_id' => $a, 'w_reason' => 'x y z'])->assertForbidden();

        // plans and Today's Schools read holiday() for the officer's district: a withdrawn day is no holiday there
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->assertNull(app(HolidayCalendar::class)->holiday($d(3), app(HolidayCalendar::class)->districtOf($crcc)));

        // restore makes it a holiday again
        $w = \App\Models\HolidayWithdrawal::where('district_id', $a)->orderBy('id')->first();
        $this->actingAs($admin)->delete(route('holidays.withdraw.destroy', $w))->assertRedirect()->assertSessionHas('success');
        $this->assertFalse(app(HolidayCalendar::class)->isWorkingDay($d(3), $a));
        $this->assertTrue(AuditLog::where('action', 'holiday_withdrawal_restored')->exists());

        // deleting the state holiday day removes its withdrawals
        $day4 = Holiday::whereNull('district_id')->where('date', $d(4))->firstOrFail();
        $this->delete(route('holidays.destroy', $day4))->assertRedirect();
        $this->assertSame(0, \App\Models\HolidayWithdrawal::where('holiday_id', $day4->id)->count());
    }

    /** 03-12-2026: the State Admin withdraws a state holiday in every district at once, and restores it everywhere. */
    public function test_the_state_admin_can_withdraw_a_state_holiday_for_all_districts(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $a = $cluster->block->district_id;
        $b = $this->otherCluster($cluster)->block->district_id;
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]); // 03-12-2026: the Holiday Calendar setting
        $start = today()->addMonths(2)->startOfMonth()->addDays(2);
        $d = fn (int $n) => $start->copy()->addDays($n)->toDateString();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('holidays.store'), ['date' => $d(0), 'date_to' => $d(1), 'name' => 'Winter break'])->assertSessionHasNoErrors();
        $districts = \App\Models\District::where('is_active', true)->pluck('id');
        $this->assertGreaterThan(1, $districts->count());

        // one district already withdrawn on day 0: skipped, not duplicated
        $this->post(route('holidays.withdraw'), ['w_name' => 'Winter break', 'w_district_id' => $a, 'w_from' => $d(0), 'w_to' => $d(0), 'w_reason' => 'Local order', 'year' => $start->year])
            ->assertSessionHasNoErrors();

        // the form offers All districts to the State Admin
        $this->get(route('holidays.index', ['month' => substr($d(0), 0, 7)]))->assertOk()->assertSee('<option value="all"', false);

        $before = AuditLog::where('action', 'holiday_withdrawn')->count();
        $this->post(route('holidays.withdraw'), ['w_name' => 'Winter break', 'w_district_id' => 'all', 'w_reason' => 'Exams moved', 'year' => $start->year])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame($districts->count() * 2, \App\Models\HolidayWithdrawal::count());
        $this->assertSame($before + 1, AuditLog::where('action', 'holiday_withdrawn')->count());
        $calendar = app(HolidayCalendar::class);
        foreach ($districts as $id) {
            $this->assertTrue($calendar->isWorkingDay($d(0), $id), "day 0 withdrawn in $id");
            $this->assertTrue($calendar->isWorkingDay($d(1), $id), "day 1 withdrawn in $id");
        }
        // 03-12-2026: withdrawn everywhere = no longer a state holiday either
        $this->assertTrue($calendar->isWorkingDay($d(0), null), 'withdrawn in every district: off the state calendar too');
        $this->assertCount(0, $calendar->between($d(0), $d(1), null));

        // nothing left to withdraw; the state view drops it from the holiday list and the form, and lists it under Withdrawn
        $this->post(route('holidays.withdraw'), ['w_name' => 'Winter break', 'w_district_id' => 'all', 'w_reason' => 'Again', 'year' => $start->year])
            ->assertSessionHasErrors('w_name', null, 'withdraw');
        $res = $this->get(route('holidays.index', ['month' => substr($d(0), 0, 7)]))->assertOk()->assertSee('All districts')->assertSee('Restore everywhere');
        $this->assertSame(0, Holiday::whereNull('district_id')->where('name', 'Winter break')->get()->filter(fn ($h) => $res->viewData('holidays')->contains('id', $h->id))->count());
        $this->assertFalse($res->viewData('stateNames')->contains('name', 'Winter break'));

        // only the State Admin may use All districts or Restore everywhere
        $dp = $this->districtProgrammer($this->otherCluster($cluster));
        $this->actingAs($dp)->post(route('holidays.withdraw'), ['w_name' => 'Winter break', 'w_district_id' => 'all', 'w_reason' => 'x y z', 'year' => $start->year])->assertForbidden();
        $day0 = Holiday::whereNull('district_id')->where('date', $d(0))->firstOrFail();
        $this->delete(route('holidays.withdraw.restore-all', $day0))->assertForbidden();

        // Restore everywhere makes day 0 a holiday again in every district; day 1 stays withdrawn
        $this->actingAs($admin)->delete(route('holidays.withdraw.restore-all', $day0))->assertRedirect()->assertSessionHas('success');
        $calendar = app(HolidayCalendar::class);
        $this->assertFalse($calendar->isWorkingDay($d(0), $a));
        $this->assertFalse($calendar->isWorkingDay($d(0), $b));
        $this->assertTrue($calendar->isWorkingDay($d(1), $b));
        $this->assertFalse($calendar->isWorkingDay($d(0), null), 'restored: a state holiday again');
        $this->assertTrue($calendar->isWorkingDay($d(1), null), 'day 1 still withdrawn everywhere');
        $this->assertSame($districts->count(), \App\Models\HolidayWithdrawal::count());
        $this->assertTrue(AuditLog::where('action', 'holiday_withdrawal_restored')->exists());
    }

    public function test_import_checks_every_row_before_saving(): void
    {
        $admin = $this->admin();
        $code = Cluster::orderBy('id')->first()->block->district->code;
        $y = now()->year + 1;
        $file = fn (array $rows) => UploadedFile::fake()->createWithContent('h.xlsx', Excel::raw(new ArrayExport(['date', 'name', 'district_code'], $rows), \Maatwebsite\Excel\Excel::XLSX));

        $this->actingAs($admin)->post(route('holidays.import'), ['file' => $file([["$y-01-14", 'Magh Bihu', ''], ['nonsense', 'Bad', ''], ["$y-02-01", 'X', '99999']])])
            ->assertSessionHas('import_errors');
        $this->assertSame(0, Holiday::count());

        $this->post(route('holidays.import'), ['file' => $file([["$y-01-14", 'Magh Bihu', ''], ["14-04-$y", 'Bohag Bihu', $code]])])->assertSessionHas('success');
        $this->assertSame(2, Holiday::count());
        $this->assertSame("$y-04-14", Holiday::where('name', 'Bohag Bihu')->value('date'));
        $this->post(route('holidays.import'), ['file' => $file([["$y-01-14", 'Magh Bihu', '']])])->assertSessionHas('success');
        $this->assertSame(2, Holiday::count()); // already there: skipped
        $this->assertSame(2, AuditLog::where('action', 'holidays_imported')->count());
        $this->get(route('holidays.template'))->assertOk();
    }

    public function test_no_plan_on_a_holiday(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $date = today()->addDays(2)->toDateString();
        Holiday::create(['date' => $date, 'name' => 'Me-Dam-Me-Phi', 'district_id' => $cluster->block->district_id]);
        $ids = School::where('cluster_id', $cluster->id)->orderBy('id')->take(1)->pluck('id')->all();

        $this->actingAs($officer)->postJson(route('schedules.store'), ['officer_id' => $officer->id, 'date' => $date, 'school_ids' => $ids, 'action' => 'save'])
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->get(route('schedules.index', ['view' => 'week', 'date' => $date]))->assertOk()->assertSee('Me-Dam-Me-Phi');

        // another district's local holiday does not block
        $other = $this->otherCluster($cluster);
        $far = $this->officer(UserLevel::Cluster, $other);
        $this->actingAs($far)->postJson(route('schedules.store'), ['officer_id' => $far->id, 'date' => $date,
            'school_ids' => School::where('cluster_id', $other->id)->orderBy('id')->take(1)->pluck('id')->all(), 'action' => 'save'])->assertOk();
    }

    /** 25-11-2026: restricted and half holidays are shown, but never block a plan or the daily list. */
    public function test_restricted_and_half_holidays_are_shown_only(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $district = $cluster->block->district_id;
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $date = today()->addDays(2)->toDateString();
        Holiday::create(['date' => $date, 'name' => 'Uruka of Magh Bihu', 'type' => 'restricted']);
        Holiday::create(['date' => $date, 'name' => 'Lakshmi Puja', 'type' => 'half']);

        $calendar = app(HolidayCalendar::class);
        $this->assertNull($calendar->holiday($date, $district));
        $this->assertSame(2, $calendar->between($date, $date, $district)->count());
        $this->assertSame(['Lakshmi Puja', 'Uruka of Magh Bihu'], $calendar->upcoming($district)->pluck('name')->all());

        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        $ids = School::where('cluster_id', $cluster->id)->orderBy('id')->take(1)->pluck('id')->all();
        $this->actingAs($officer)->postJson(route('schedules.store'), ['officer_id' => $officer->id, 'date' => $date, 'school_ids' => $ids, 'action' => 'save'])->assertOk();

        $this->get(route('holidays.index', ['month' => substr($date, 0, 7)]))->assertOk()->assertSee('Uruka of Magh Bihu')->assertSee('is-restricted', false);
        $this->get(route('holidays.index', ['month' => substr($date, 0, 7), 'restricted' => '0']))->assertOk()->assertDontSee('Uruka of Magh Bihu')->assertSee('Lakshmi Puja');

        // the dashboard shows the month calendar; the Upcoming holidays list is hidden since 25-11-2026
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Upcoming holidays')->assertSee('mini-cal', false)->assertSee('Restricted');

        // the admin sets the type
        $this->actingAs($this->admin())->post(route('holidays.store'), ['date' => $date, 'name' => 'Deuri Bihu', 'type' => 'restricted'])->assertRedirect();
        $this->assertSame('restricted', Holiday::where('name', 'Deuri Bihu')->value('type'));
        $this->post(route('holidays.store'), ['date' => $date, 'name' => 'Odd', 'type' => 'weekly'])->assertSessionHasErrors('type');
        $this->get(route('dashboard'))->assertOk()->assertSee('Notices &amp; orders sent', false);
    }

    /** Menu order: Notices & Orders after Reports; Map View is not in the sidebar (04-12-2026, dashboard button only); the dashboard has the calendar and notices rail. */
    public function test_sidebar_lists_notices_after_map_view(): void
    {
        $u = $this->officer(UserLevel::District, Cluster::orderBy('id')->first());
        $html = $this->actingAs($u)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['Schools', 'Inspections', 'Reports', 'Notices &amp; Orders', 'Inspection Schedules'], false)
            ->assertSee('data-map-view', false)
            ->assertDontSee('Upcoming holidays')->assertSee('Notices &amp; orders', false)->assertSee('dash-hero-pill', false)->getContent();
        // the sidebar has no Map View link (data-map-view); 09-12-2026: the phone bottom menu has one (data-bottom-map)
        $this->assertSame(1, substr_count($html, 'href="'.route('map.index').'"'));
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('map.index'), '~').'"[^>]*data-bottom-map~', $html);

        // 25-11-2026: merged items switch through tabs; Users / Masters & Admin fold away
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('nav-group-toggle', false)
            ->assertSeeInOrder(['data-bs-target="#nav-users"', 'data-bs-target="#nav-masters"', 'data-bs-target="#nav-settings"'], false)
            ->assertSeeInOrder(['Users', 'Masters', 'Admin Settings'])->assertDontSee('Masters &amp; Admin', false)
            ->assertDontSee('collapse nav-group show', false);
        $this->get(route('admin.audit.index'))->assertOk()->assertSee('collapse nav-group show" id="nav-settings"', false);
        $this->get(route('admin.locations.index'))->assertOk()->assertSee('collapse nav-group show" id="nav-masters"', false);
        $settings = $this->get(route('today.settings'))->assertOk()->assertSee('collapse nav-group show" id="nav-settings"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('~href="'.preg_quote(route('today.index'), '~').'" class="nav-link active"~', $settings, 'Today\'s Schools is not highlighted on its settings page');
        $this->get(route('reports.coverage'))->assertOk()->assertSee('page-tabs', false)
            ->assertSeeInOrder([route('reports.coverage'), route('reports.ratings'), route('reports.network')], false);

        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $this->actingAs($crcc)->get(route('schools.index'))->assertOk()->assertSee('page-tabs', false)->assertSee(route('schools.mine'), false);
        $this->get(route('inspections.mine'))->assertOk()->assertSeeInOrder(['page-tabs', 'My Inspections', 'In My Area'], false);
        $this->get(route('reports.coverage'))->assertOk()->assertDontSee(route('reports.ratings'), false); // no Rating tab for officers

        // V16: the District Programmer: Admin Settings with their own settings pages, Masters with only the Location / School Master
        $dpo = $this->districtProgrammer(Cluster::orderBy('id')->first());
        $this->actingAs($dpo)->get(route('dashboard'))->assertOk()->assertSee('id="nav-settings"', false)
            ->assertDontSee('Coverage Settings')->assertDontSee(route('admin.settings'), false)->assertSee(route('today.settings'), false) // 03-12-2026: Coverage Settings removed; the overview is the State Admin's
            ->assertSee('id="nav-masters"', false)->assertSee(route('admin.schools.index'), false)
            ->assertDontSee(route('admin.imports.index'), false)->assertDontSee(route('admin.audit.index'), false);
    }

    public function test_import_reads_the_type_column_and_templates_download(): void
    {
        $y = now()->year + 1;
        $file = fn (array $rows) => UploadedFile::fake()->createWithContent('h.xlsx',
            Excel::raw(new ArrayExport(['date', 'name', 'type', 'district_code'], $rows), \Maatwebsite\Excel\Excel::XLSX));
        $this->actingAs($this->admin())->post(route('holidays.import'), ['file' => $file([["$y-01-13", 'Uruka', 'weekly', '']])])->assertSessionHas('import_errors');
        $this->post(route('holidays.import'), ['file' => $file([["$y-01-13", 'Uruka', 'R.H.', ''], ["$y-10-25", 'Lakshmi Puja', 'Half holiday', ''], ["$y-01-14", 'Magh Bihu', '', '']])])
            ->assertSessionHas('success');
        $this->assertSame(['Lakshmi Puja' => 'half', 'Magh Bihu' => 'gazetted', 'Uruka' => 'restricted'], Holiday::orderBy('name')->pluck('type', 'name')->all());

        $this->get(route('holidays.template'))->assertOk()->assertDownload('holiday-template.xlsx');
        $this->get(route('holidays.template', ['fill' => 'assam-2026']))->assertOk()->assertDownload('holiday-list-assam-2026.xlsx');
    }

    public function test_assam_2026_seeder_loads_the_notification_once(): void
    {
        $r = (new \Database\Seeders\AssamHolidaySeeder)->run();
        // the demo master has none of the 11 Ali-Aye-Ligang districts
        $this->assertSame(['gazetted' => 35, 'half' => 1, 'restricted' => 39], Holiday::selectRaw('type, count(*) c')->groupBy('type')->orderBy('type')->pluck('c', 'type')->map(fn ($c) => (int) $c)->all());
        $this->assertCount(11, $r['missing']);
        $this->assertSame(0, (new \Database\Seeders\AssamHolidaySeeder)->run()['added']);

        $calendar = app(HolidayCalendar::class);
        $this->assertSame('Holiday: Bohag Bihu', $calendar->offReason('2026-04-15', null, []));   // Deuri Bihu (restricted) not shown as off
        $this->assertTrue($calendar->isWorkingDay('2026-02-18', null, []));                        // Ali Aye Ligang restricted outside the 11 districts

        // a district of the 11 gets the full holiday
        $d = \App\Models\District::orderBy('id')->first();
        $d->update(['code' => '1812']);
        (new \Database\Seeders\AssamHolidaySeeder)->run();
        $this->assertFalse($calendar->isWorkingDay('2026-02-18', $d->id, []));
    }

    /** 25-11-2026: the data-holiday-day cells of a page, by date. */
    private function dayCells(string $html): array
    {
        preg_match_all('~data-holiday-day="([^"]*)"~', $html, $m);

        return collect($m[1])->map(fn ($j) => json_decode(html_entity_decode($j, ENT_QUOTES), true))->keyBy('date')->all();
    }

    /** 25-11-2026: click a date: its holidays in a popup; the State Admin adds / removes there (Holiday Calendar and dashboard). */
    public function test_calendar_day_popup_shows_holidays_and_lets_managers_add_and_remove(): void
    {
        $day = today()->startOfMonth()->addDays(9);
        $empty = today()->startOfMonth()->addDays(11);
        $h = Holiday::create(['date' => $day->toDateString(), 'name' => 'Test Bihu', 'district_id' => null]);
        $admin = $this->admin();

        $page = $this->actingAs($admin)->get(route('holidays.index'))->assertOk()->assertSee('id="holiday-day"', false)
            ->assertSee('Add a holiday on this date')->assertSee('Whole state (state holiday)')->getContent();
        $cells = $this->dayCells($page);
        $this->assertSame('Test Bihu', $cells[$day->toDateString()]['holidays'][0]['name']);
        $this->assertSame(route('holidays.destroy', $h), $cells[$day->toDateString()]['holidays'][0]['remove']);
        $this->assertArrayHasKey($empty->toDateString(), $cells, 'an empty day is clickable for a manager');

        // dashboard: the same popup; adding there returns to the dashboard
        $dash = $this->get(route('dashboard'))->assertOk()->assertSee('id="holiday-day"', false)->getContent();
        $this->assertSame('Test Bihu', $this->dayCells($dash)[$day->toDateString()]['holidays'][0]['name']);
        $this->post(route('holidays.store'), ['_day' => 1, 'back' => 'dashboard', 'date' => $empty->toDateString(), 'name' => 'Dashboard Day', 'type' => 'gazetted'])
            ->assertRedirect(route('dashboard'));
        $this->assertTrue(Holiday::where('name', 'Dashboard Day')->exists());
        $this->delete($cells[$day->toDateString()]['holidays'][0]['remove'])->assertRedirect();
        $this->assertNull(Holiday::find($h->id));

        // an officer only views: holiday days only, no remove, no add form
        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $page = $this->actingAs($crcc)->get(route('holidays.index'))->assertOk()->assertDontSee('Add a holiday on this date')->getContent();
        $cells = $this->dayCells($page);
        $this->assertSame([$empty->toDateString()], array_keys($cells));
        $this->assertNull($cells[$empty->toDateString()]['holidays'][0]['remove']);
        $this->assertSame([$empty->toDateString()], array_keys($this->dayCells($this->get(route('dashboard'))->getContent())));
    }

    /** 03-12-2026: the calendar day popup withdraws the clicked state holiday day for a district or all districts. */
    public function test_calendar_day_popup_withdraws_a_state_holiday_for_a_district_or_all(): void
    {
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]); // 03-12-2026: the Holiday Calendar setting
        $cluster = Cluster::orderBy('id')->first();
        $own = $cluster->block->district_id;
        $day = today()->startOfMonth()->addDays(9);
        $next = $day->copy()->addDay();
        Holiday::create(['date' => $day->toDateString(), 'name' => 'Popup Puja', 'district_id' => null]);
        Holiday::create(['date' => $next->toDateString(), 'name' => 'Popup Puja', 'district_id' => null]);
        Holiday::create(['date' => $day->toDateString(), 'name' => 'Local Fair', 'district_id' => $own]);
        $admin = $this->admin();

        // the State Admin: Withdraw on the state day only, All districts offered
        $page = $this->actingAs($admin)->get(route('holidays.index', ['district' => 'all']))->assertOk()
            ->assertSee('data-day-withdraw', false)->assertSee('<option value="all"', false)->getContent();
        $rows = collect($this->dayCells($page)[$day->toDateString()]['holidays'])->keyBy('name');
        $this->assertTrue($rows['Popup Puja']['withdraw']);
        $this->assertFalse($rows['Local Fair']['withdraw']);
        $this->assertTrue($this->dayCells($this->get(route('dashboard'))->getContent())[$day->toDateString()]['holidays'][0]['withdraw']);

        // withdrawing from the dashboard popup: that one day, every district, back to the dashboard
        $this->post(route('holidays.withdraw'), ['_day_w' => 1, 'back' => 'dashboard', 'w_name' => 'Popup Puja', 'w_from' => $day->toDateString(),
            'w_to' => $day->toDateString(), 'year' => $day->year, 'w_district_id' => 'all', 'w_reason' => 'Working day ordered'])
            ->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $calendar = app(HolidayCalendar::class);
        $other = $this->otherCluster($cluster)->block->district_id;
        $this->assertTrue($calendar->isWorkingDay($day, $other));
        $this->assertFalse($calendar->isWorkingDay($day, $own), 'the district\'s own local holiday stays');
        $this->assertFalse($calendar->isWorkingDay($next, $other), 'only the clicked day');

        // an error reopens the popup with the withdraw form
        $this->post(route('holidays.withdraw'), ['_day_w' => 1, 'back' => 'dashboard', 'w_name' => 'Popup Puja', 'w_from' => $next->toDateString(),
            'w_to' => $next->toDateString(), 'year' => $next->year, 'w_district_id' => 'all', 'w_reason' => '']);
        $this->get(route('dashboard'))->assertSee('data-reopen', false)->assertSee('Withdraw Popup Puja on this date');

        // the District Programmer: own district only, no All option; an ordinary officer: no Withdraw
        $dp = $this->districtProgrammer($cluster);
        $page = $this->actingAs($dp)->get(route('holidays.index'))->assertOk()->assertSee('data-day-withdraw', false)->assertDontSee('<option value="all"', false)->getContent();
        $this->assertTrue($this->dayCells($page)[$next->toDateString()]['holidays'][0]['withdraw']);
        $this->post(route('holidays.withdraw'), ['_day_w' => 1, 'w_name' => 'Popup Puja', 'w_from' => $next->toDateString(), 'w_to' => $next->toDateString(),
            'year' => $next->year, 'w_district_id' => $own, 'w_reason' => 'Local order'])->assertSessionHasNoErrors();
        $this->assertTrue(app(HolidayCalendar::class)->isWorkingDay($next, $own));
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $page = $this->actingAs($crcc)->get(route('holidays.index'))->assertOk()->assertDontSee('data-day-withdraw', false)->getContent();
        $this->assertFalse(collect($this->dayCells($page))->flatMap(fn ($c) => $c['holidays'])->contains(fn ($h) => $h['withdraw']));
    }

    public function test_day_popup_remove_only_for_the_district_managers_own_holidays(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $u = $this->districtAdmin($cluster);
        $day = today()->startOfMonth()->addDays(14)->toDateString();
        $state = Holiday::create(['date' => $day, 'name' => 'State Day', 'district_id' => null]);
        $local = Holiday::create(['date' => $day, 'name' => 'Local Day', 'district_id' => $cluster->block->district_id]);

        $hs = collect($this->dayCells($this->actingAs($u)->get(route('holidays.index'))->getContent())[$day]['holidays'])->keyBy('name');
        $this->assertNull($hs['State Day']['remove']);
        $this->assertSame(route('holidays.destroy', $local), $hs['Local Day']['remove']);
        // errors from the popup reopen it with the typed values
        $this->post(route('holidays.store'), ['_day' => 1, 'date' => $day, 'name' => 'State try'])->assertSessionHasErrors('district_id');
        $this->get(route('holidays.index'))->assertSee('data-reopen', false)->assertSee('value="State try"', false);
        $this->assertTrue($state->exists);
    }

    /** 25-11-2026: the dashboard has a Map view button (for officers who can open the map); no Upcoming holidays list. */
    public function test_dashboard_map_view_button(): void
    {
        $block = $this->officer(UserLevel::Block, Cluster::orderBy('id')->first());
        $this->actingAs($block)->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('map.index').'#mapCard" class="btn btn-primary d-none d-lg-inline-flex" data-map-view', false)->assertSee('Map view')
            ->assertDontSee('Upcoming holidays');
        $this->get(route('map.index'))->assertOk()->assertSee('id="mapCard"', false);

    }
}
