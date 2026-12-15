<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\UserLoginLog;
use App\Models\VskCall;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * 14-12-2026 (round 25, user requests "Video Call button more clear and elegant", "Join button clear and elegant",
 * "Clusters & CRCCs: merge the cards into one sum card"): <x-call-btn> for every start / join of a call, and one summary
 * card on Clusters & CRCCs.
 */
class RoundTwentyFiveTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function newCall($vsk, $crcc): VskCall
    {
        return VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    public function test_the_call_button_component_variants(): void
    {
        $solid = Blade::render('<x-call-btn href="/x" data-call-side="/y" />');
        $this->assertStringContainsString('class="btn btn-vcall"', $solid);
        $this->assertStringContainsString('<span class="vc-ic" aria-hidden="true"><i class="bi bi-camera-video-fill"></i></span><span class="vc-t">Video Call</span></a>', $solid);
        $this->assertStringContainsString('data-call-side="/y"', $solid);

        $this->assertStringContainsString('btn btn-vcall is-soft is-sm', Blade::render('<x-call-btn soft size="sm" label="Video call now" />'));
        $near = Blade::render('<x-call-btn soft near label="Instant call · 80 m" />');
        $this->assertStringContainsString('is-near btn-call-near', $near);
        $this->assertStringNotContainsString('is-soft', $near);
        $this->assertStringContainsString('bi-lightning-charge-fill', $near);
        $this->assertStringContainsString('type="submit"', $near);

        $wait = Blade::render('<x-call-btn wait label="Opens 10:25" />');
        $this->assertStringContainsString('btn-vcall-wait', $wait);
        $this->assertStringContainsString('aria-disabled="true"', $wait);
        $this->assertStringContainsString('bi-hourglass', $wait);
        // a null attribute is left out
        $this->assertStringNotContainsString('data-call-side', Blade::render('<x-call-btn href="/x" :data-call-side="null" />'));
    }

    public function test_open_calls_use_the_call_button_for_the_vsk_and_the_crcc(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->newCall($vsk, $crcc);

        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('btn btn-vcall', false)->assertSee('<span class="vc-t">Video Call</span>', false);
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('btn btn-vcall', false);

        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertSee('<span class="vc-t">Join</span></a>', false);
        $this->get(route('dashboard'))->assertOk()->assertSee('<span class="vc-t">Join</span></a>', false);
    }

    public function test_video_call_now_for_an_online_crcc_is_the_soft_pill(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 'test-'.$crcc->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);

        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->getContent();
        $this->assertStringContainsString('btn btn-vcall is-soft is-sm', $html);
        $this->assertStringContainsString('<span class="vc-t">Video call now</span>', $html);
    }

    public function test_clusters_page_has_one_summary_card(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'class="vsk-clsum"'));
        $this->assertStringNotContainsString('vsk-crm-kpis', $html);
        $this->assertStringNotContainsString('class="vsk-kpi', $html);
        $this->assertStringContainsString('Your area', $html);
        $this->assertStringContainsString('<span>Registered CRCCs</span>', $html);
        $this->assertStringContainsString('Video calls</span><b>0%</b>', $html);
        $this->assertStringContainsString('0 of 1 CRCCs on a video call', $html);
        $this->assertMatchesRegularExpression('/\d+ of \d+ schools visited/', $html);
    }
}
