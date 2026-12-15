<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use Tests\TestCase;

/**
 * 11-12-2026 (round 20, user request "VSK: Inspection menu before the notice and orders"): the VSK's Inspections link sits
 * just above Notices & Orders; other users keep their order.
 */
class VskRoundTwentyTest extends TestCase
{
    private function sidebar(string $html): string
    {
        return substr($html, strpos($html, 'class="app-sidebar"'), 20000);
    }

    public function test_the_vsk_menu_lists_inspections_just_before_notices(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $vsk = $this->officer(UserLevel::Vsk, $cluster);

        $nav = $this->sidebar($this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent());
        $this->assertSame(1, substr_count($nav, '<span>Inspections</span>'));
        $report = strpos($nav, '<span>Call Report</span>');
        $insp = strpos($nav, '<span>Inspections</span>');
        $notices = strpos($nav, '<span>Notices &amp; Orders</span>');
        $this->assertTrue($report !== false && $insp !== false && $notices !== false);
        $this->assertTrue($report < $insp && $insp < $notices);
        $this->assertTrue(strpos($nav, '<span>Video Calls</span>') < $insp);
    }

    public function test_a_cluster_officer_keeps_inspections_above_video_calls(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->firstOrFail());

        $nav = $this->sidebar($this->actingAs($crcc)->get(route('dashboard'))->assertOk()->getContent());
        $this->assertSame(1, substr_count($nav, '<span>Inspections</span>'));
        $this->assertTrue(strpos($nav, '<span>Inspections</span>') < strpos($nav, '<span>Video Calls</span>'));
    }
}
