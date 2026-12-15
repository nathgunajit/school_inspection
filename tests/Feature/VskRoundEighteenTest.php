<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\SessionSetting;
use Tests\TestCase;

/**
 * 11-12-2026 (round 18, user requests): a refused video call shows its message inside the popup with the choices kept;
 * the Clusters rows repeat no figure and use a fixed action column (is-r18).
 */
class VskRoundEighteenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    public function test_a_call_outside_office_hours_shows_the_message_inside_the_popup(): void
    {
        SessionSetting::current()->update(['office_hours' => true, 'office_start' => '10:00', 'office_end' => '13:00']);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $at = now()->addDay()->setTime(19, 0)->format('Y-m-d\TH:i');

        $this->actingAs($vsk)->from(route('vsk.desk'))->post(route('vsk-calls.store'), ['_modal' => 'vsk-schedule-modal', 'with' => $crcc->getRouteKey(),
            'when' => 'later', 'scheduled_at' => $at, 'platform' => 'jitsi', 'agenda' => 'Follow-up on the classroom'])
            ->assertRedirect(route('vsk.desk'))->assertSessionHasErrors('scheduled_at');

        $html = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $modal = substr($html, strpos($html, 'id="vsk-schedule-modal"'));
        $this->assertStringContainsString('data-vsk-reopen', substr($html, strpos($html, 'id="vsk-schedule-modal"') - 10, 200));
        $this->assertStringContainsString('vsk-sched-err', $modal);
        $this->assertStringContainsString('Video calls are made in office hours', $modal);
        $this->assertStringContainsString('value="'.$at.'"', $modal);
        $this->assertStringContainsString('value="Follow-up on the classroom"', $modal);
        $this->assertMatchesRegularExpression('/<option value="'.preg_quote($crcc->getRouteKey(), '/').'" selected/', $modal);
        $this->assertStringContainsString('data-office-start="10:00"', $modal);
        // not printed again at the top of the page, behind the popup
        $this->assertStringNotContainsString('The video call was not scheduled.', $html);

        // the next page load is clean
        $this->assertStringNotContainsString('vsk-sched-err"', $this->get(route('vsk.desk'))->getContent());
    }

    public function test_cluster_rows_do_not_repeat_figures(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertSee('vsk-crow-head is-r16 is-r18', false)
            ->assertSee('vsk-crows is-r15 is-r16 is-r18', false)->getContent();
        $this->assertStringContainsString('</i>View</button>', $html);
        $this->assertDoesNotMatchRegularExpression('/View<b>/', $html);
        $this->assertDoesNotMatchRegularExpression('/vsk-crow-meta">[^<]*schools?</', $html);
        $this->assertStringNotContainsString('schools visited</span>', $html);
        $this->assertStringNotContainsString('<span class="vsk-pill">Offline</span>', $html);
    }
}
