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
        foreach (['data-stat="schools"', 'data-stat="inspected"', 'data-recent="today"', 'data-recent="week"', 'data-recent="month"'] as $card) {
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
}
