<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Http\Controllers\MapController;
use App\Http\Controllers\VskController;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\UserLoginLog;
use Tests\TestCase;

/**
 * 11-12-2026 (user requests, round 12): every map opens on Google Simple; the Desk says "New Video Call", pages Active CRCCs
 * and Today's Schools by 10, highlights the CRCC in Today's Schools and lists each CRCC's Today's Schools on their card and
 * on Clusters & CRCCs; the VSK pages and report links have their icons.
 */
class VskRoundTwelveTest extends TestCase
{
    public function test_maps_open_on_google_simple(): void
    {
        $this->assertSame('gsimple', MapController::layerConfig(config('inspection.map.school_layer'))['defaultLayer']);
        $this->assertSame('gsimple', MapController::layerConfig()['defaultLayer']);
        $this->assertStringContainsString('apistyle=', MapController::baseLayers()['gsimple']['url']);
    }

    public function test_desk_and_clusters_list_the_crccs_todays_schools(): void
    {
        $this->assertSame([10, 10], [VskController::ACTIVE_PAGE, VskController::TODAY_PAGE]);
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['name' => 'Ritu Online']);
        $school = School::where('cluster_id', $cluster->id)->orderBy('id')->firstOrFail();
        $school->forceFill(['name' => 'Gamma LP School'])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 'test-'.$crcc->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('New Video Call')
            ->assertSee('bi bi-headset page-title-ic', false)->assertSee('Call Report')->getContent();
        $from = strpos($html, 'id="vsk-active"');
        $active = substr($html, $from, strpos($html, 'id="vsk-today"') - $from);
        $this->assertStringContainsString('vsk-today-list', $active);
        $this->assertStringContainsString('Gamma LP School', $active);
        // the Today's Schools table: the CRCC with a status ring and an Online pill
        $this->assertMatchesRegularExpression('/vsk-tsl-crcc is-online/', $html);
        $this->assertStringContainsString('vsk-cpill is-online', $html);

        $this->get(route('vsk.clusters'))->assertOk()->assertSee('vsk-crow-todayd', false)->assertSee('Gamma LP School')
            ->assertSee('vsk-block-meter', false)->assertSee('bi bi-diagram-3 page-title-ic', false);
        $this->get(route('reports.vsk-calls'))->assertOk()->assertSee('bi bi-clipboard2-data page-title-ic', false);
    }
}
