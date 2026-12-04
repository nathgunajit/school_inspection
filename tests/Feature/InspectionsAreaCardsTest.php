<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** 03-12-2026: Inspections in My Area shows submitted inspections Today / This week / This month as cards. */
class InspectionsAreaCardsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00'); // a Friday: the week is 16–22 Nov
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
            'submitted_at' => $status === 'submitted' ? $date.' 11:00:00' : null,
            'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => $status, 'questionnaire_version' => 2,
        ]);
    }

    public function test_today_week_and_month_cards(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $schools = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->inspection($schools[0], $crcc, '2026-11-20');           // today
        $this->inspection($schools[1], $crcc, '2026-11-17');           // this week
        $this->inspection($schools[2], $crcc, '2026-11-05');           // this month
        $this->inspection($schools[0], $crcc, '2026-10-28');           // last month: not counted
        $this->inspection($schools[1], $crcc, '2026-11-20', 'draft');  // a draft: not counted

        $block = $this->officer(UserLevel::Block, $cluster);
        $res = $this->actingAs($block)->get(route('inspections.area'))->assertOk()
            ->assertSee('data-recent="today"', false)->assertSee('This week')->assertSee('16 Nov – 20 Nov');
        $cards = $res->viewData('recent');
        $this->assertSame([1, 2, 3], [$cards['today']['count'], $cards['week']['count'], $cards['month']['count']]);
        $this->assertTrue($cards['month']['active'], 'the page opens on this month');
        $this->assertFalse($cards['today']['active']);

        // one single line of five cards; "Schools inspected" / "Inspections submitted" (the same figure) are gone
        $html = $res->getContent();
        $this->assertSame(1, substr_count($html, 'class="stats-line'));
        $line = substr($html, strpos($html, 'class="stats-line'), 6000);
        foreach (['data-stat="schools"', 'data-stat="inspected"', 'data-recent="today"', 'data-recent="week"', 'data-recent="month"', 'data-recent="all"'] as $card) {
            $this->assertStringContainsString($card, $line);
        }
        $res->assertDontSee('Schools inspected')->assertDontSee('Inspections submitted')->assertDontSee('Schools in jurisdiction');
        $this->assertSame(3, $res->viewData('counts')['submitted'], 'Inspected = submitted in the From–To dates (this month)');
        $res->assertSeeInOrder(['Inspected', '01 Nov – 20 Nov 2026'], false);

        // a card opens its dates and becomes the active one; the list follows
        $this->assertStringContainsString('from=2026-11-16', $cards['week']['url']);
        $week = $this->get($cards['week']['url'])->assertOk();
        $this->assertTrue($week->viewData('recent')['week']['active']);
        $this->assertSame(2, $week->viewData('counts')['submitted']);
        $this->assertSame(3, $week->viewData('recent')['month']['count'], 'the cards ignore the From / To dates');

        // other filters narrow the cards; another level's own view rules apply (a Cluster officer sees only their own)
        $other = $this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400001']);
        $this->assertSame(0, $this->actingAs($block)->get(route('inspections.area', ['officer_id' => $other->id]))->viewData('recent')['month']['count']);
        $this->inspection($schools[2], $other, '2026-11-20');
        $this->assertSame(1, $this->actingAs($crcc)->get(route('inspections.area'))->viewData('recent')['today']['count'], 'a Cluster officer sees only their own');
    }

    public function test_all_card_shows_every_inspection(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $schools = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->inspection($schools[0], $crcc, '2026-11-20');
        $this->inspection($schools[1], $crcc, '2026-11-17');
        $this->inspection($schools[2], $crcc, '2026-10-28');          // last month
        $this->inspection($schools[0], $crcc, '2025-06-02');          // last year
        $this->inspection($schools[1], $crcc, '2026-11-19', 'draft'); // a draft: never counted
        $block = $this->officer(UserLevel::Block, $cluster);

        $cards = $this->actingAs($block)->get(route('inspections.area'))->assertOk()->viewData('recent');
        $this->assertSame(4, $cards['all']['count']);
        $this->assertFalse($cards['all']['active']);
        $this->assertStringContainsString('all=1', $cards['all']['url']);
        $this->assertStringNotContainsString('all=', $cards['week']['url'], 'the other cards leave All');

        // opening All: every inspection, no dates in the form, the hidden field keeps All for the other filters
        $res = $this->get($cards['all']['url'])->assertOk();
        $this->assertTrue($res->viewData('recent')['all']['active']);
        $this->assertFalse($res->viewData('recent')['month']['active']);
        $this->assertSame(4, $res->viewData('counts')['submitted']);
        $this->assertSame(4, $res->viewData('inspections')->total());
        $res->assertSee('name="from" value=""', false)->assertSee('name="all" value="1"', false)->assertSeeInOrder(['Inspected', 'All dates'], false);

        // a typed date wins over All
        $dated = $this->get(route('inspections.area', ['all' => 1, 'from' => '2026-11-16', 'to' => '2026-11-20']));
        $this->assertSame(2, $dated->viewData('counts')['submitted']);
        $this->assertFalse($dated->viewData('recent')['all']['active']);

        // other filters still narrow All
        $other = $this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400002']);
        $this->assertSame(0, $this->get(route('inspections.area', ['all' => 1, 'officer_id' => $other->id]))->viewData('counts')['submitted']);

        // the PDF follows All
        $this->get(route('inspections.export-pdf', ['area', 'all' => 1]))->assertOk();
    }

    /** 04-12-2026: My Inspections shows Drafts, Submitted, Today, This week and This month on one line (own submitted). */
    public function test_my_inspections_today_and_week_cards(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $schools = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->inspection($schools[0], $crcc, '2026-11-20');           // today
        $this->inspection($schools[1], $crcc, '2026-11-17');           // this week
        $this->inspection($schools[2], $crcc, '2026-11-05');           // this month
        $this->inspection($schools[0], $crcc, '2026-10-28');           // last month
        $this->inspection($schools[1], $crcc, '2026-11-19', 'draft');  // a draft: only in Drafts
        $other = $this->officer(UserLevel::Block, $cluster, ['mobile' => '9123400003']);
        $this->inspection($schools[2], $other, '2026-11-20');          // someone else's: never counted

        $res = $this->actingAs($crcc)->get(route('inspections.mine'))->assertOk();
        $cards = $res->viewData('recent');
        $this->assertSame(['today', 'week', 'month'], array_keys($cards), 'no All card: Submitted covers every date');
        $this->assertSame([1, 2, 3], [$cards['today']['count'], $cards['week']['count'], $cards['month']['count']]);
        $this->assertSame(['draft' => 1, 'submitted' => 4], $res->viewData('counts'));
        $this->assertFalse($cards['today']['active'] || $cards['week']['active'] || $cards['month']['active'], 'no dates: no card active');
        $this->assertSame(5, $res->viewData('inspections')->total(), 'the list keeps every date');

        $html = $res->getContent();
        $line = substr($html, strpos($html, 'class="stats-line cols-5'), 6000);
        foreach (['data-stat="drafts"', 'data-stat="submitted"', 'data-recent="today"', 'data-recent="week"', 'data-recent="month"'] as $card) {
            $this->assertStringContainsString($card, $line);
        }
        $res->assertSee('16 Nov – 20 Nov');

        // Today / This week open My Inspections with their dates, become active and filter the list
        $this->assertStringContainsString(route('inspections.mine'), $cards['week']['url']);
        $this->assertStringContainsString('from=2026-11-16', $cards['week']['url']);
        $week = $this->get($cards['week']['url'])->assertOk();
        $this->assertTrue($week->viewData('recent')['week']['active']);
        $this->assertSame(3, $week->viewData('inspections')->total(), 'two submitted + the draft of the week');
        $today = $this->get($cards['today']['url'])->assertOk();
        $this->assertTrue($today->viewData('recent')['today']['active']);
        $this->assertSame(1, $today->viewData('inspections')->total());
    }
}
