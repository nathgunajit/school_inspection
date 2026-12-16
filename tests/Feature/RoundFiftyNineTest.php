<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\CrccExtraCluster;
use App\Models\School;
use App\Models\User;
use App\Notifications\ExtraClusterChanged;
use App\Services\JurisdictionService;
use App\Support\RequestMemo;
use Tests\TestCase;

/**
 * 16-12-2026 (round 59): the dashboard ring reads "CRCC visited"; a CRCC may hold vacant clusters of their district as an
 * extra charge (State Admin / District Programmer); the sign-in answer field lines up with Mobile / Password.
 */
class RoundFiftyNineTest extends TestCase
{
    private Cluster $home;

    private Cluster $vacant;

    private School $vacantSchool;

    protected function setUp(): void
    {
        parent::setUp();
        $this->home = Cluster::orderBy('id')->firstOrFail();
        $district = $this->home->block->district_id;
        // a second cluster of the same district with an active school and no CRCC
        $this->vacant = Cluster::query()->whereHas('block', fn ($q) => $q->where('district_id', $district))
            ->whereKeyNot($this->home->id)->orderBy('id')->first()
            ?? Cluster::create(['block_id' => $this->home->block_id, 'code' => '18999901', 'name' => 'Round59 Vacant']);
        $base = School::where('cluster_id', $this->home->id)->orderBy('id')->firstOrFail();
        $this->vacantSchool = $base->replicate()->fill(['udise_code' => '18999995901', 'name' => 'Round59 Extra School',
            'cluster_id' => $this->vacant->id, 'block_id' => $this->vacant->block_id, 'status' => 'active']);
        $this->vacantSchool->save();
    }

    private function covers(User $u, School $s): bool
    {
        RequestMemo::forget();

        return app(JurisdictionService::class)->coversSchool($u->fresh(), $s);
    }

    public function test_ring_caption_reads_crcc_visited(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk()
            ->assertSee('CRCC visited')->assertDontSee('CRCCs out');
    }

    public function test_district_programmer_adds_a_vacant_cluster_and_the_crcc_sees_its_schools(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $crcc = $this->officer(UserLevel::Cluster, $this->home);
        $dp = $this->districtProgrammer($this->home);
        $this->assertFalse($this->covers($crcc, $this->vacantSchool));

        $this->actingAs($dp)->get(route('admin.users.show', $crcc))->assertOk()
            ->assertSee('Extra clusters')->assertSee($this->vacant->label);
        $this->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])->assertSessionHas('success');

        $this->assertSame(1, CrccExtraCluster::current()->where('user_id', $crcc->id)->count());
        $this->assertTrue($this->covers($crcc, $this->vacantSchool));
        $this->assertSame([$this->home->id, $this->vacant->id], $crcc->fresh()->clusterIds());
        $this->assertTrue(AuditLog::where('action', 'crcc_extra_cluster_added')->exists());
        \Illuminate\Support\Facades\Notification::assertSentTo($crcc, ExtraClusterChanged::class, fn ($n) => $n->added);

        // the CRCC's own school page opens; the users list shows "+1 extra"
        RequestMemo::forget();
        $this->actingAs($crcc->fresh())->get(route('schools.show', $this->vacantSchool))->assertOk();
        $this->actingAs($dp)->get(route('admin.users.index'))->assertOk()->assertSee('+1 extra');

        // removing it hides the schools again
        $row = CrccExtraCluster::current()->where('user_id', $crcc->id)->firstOrFail();
        $this->actingAs($dp)->delete(route('admin.users.extra-clusters.destroy', [$crcc, $row]))->assertSessionHas('success');
        $this->assertNotNull($row->fresh()->end_date);
        $this->assertFalse($this->covers($crcc, $this->vacantSchool));
    }

    public function test_refused_cases(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->home);
        $admin = $this->admin();

        // a cluster with its own CRCC
        $other = $this->officer(UserLevel::Cluster, $this->vacant);
        $this->actingAs($admin)->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])
            ->assertSessionHasErrors('cluster_id');
        $other->update(['status' => UserStatus::Inactive]);

        // another district's cluster
        $far = Cluster::query()->whereHas('block', fn ($q) => $q->where('district_id', '!=', $this->home->block->district_id))->first();
        if ($far) {
            $this->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $far->id])->assertSessionHasErrors('cluster_id');
        }

        // a Block MIS may not do it
        $this->actingAs($this->blockMis($this->home))->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])->assertForbidden();
        // a DP of another district may not do it
        if ($far) {
            $this->actingAs($this->districtProgrammer($far))->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])->assertForbidden();
        }

        // the same cluster for a second CRCC
        $this->actingAs($admin)->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])->assertSessionHas('success');
        $second = $this->officer(UserLevel::Cluster, Cluster::create(['block_id' => $this->home->block_id, 'code' => '18999902', 'name' => 'Round59 Second']));
        $this->post(route('admin.users.extra-clusters.store', $second), ['cluster_id' => $this->vacant->id])->assertSessionHasErrors('cluster_id');
        $this->assertSame(1, CrccExtraCluster::current()->where('cluster_id', $this->vacant->id)->count());
    }

    public function test_a_crcc_posted_to_the_cluster_ends_the_extra_charge(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $crcc = $this->officer(UserLevel::Cluster, $this->home);
        $this->actingAs($this->admin())->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])->assertSessionHas('success');

        // a new CRCC registers (Pending) for the cluster: the extra charge stays; approval ends it
        $new = $this->officer(UserLevel::Cluster, $this->vacant, ['status' => UserStatus::Pending]);
        $this->assertSame(1, CrccExtraCluster::current()->where('user_id', $crcc->id)->count());
        $new->update(['status' => UserStatus::Active]);
        $this->assertSame(0, CrccExtraCluster::current()->where('user_id', $crcc->id)->count());
        $this->assertTrue(AuditLog::where('action', 'crcc_extra_cluster_ended')->exists());
        \Illuminate\Support\Facades\Notification::assertSentTo($crcc, ExtraClusterChanged::class, fn ($n) => ! $n->added);
        $this->assertFalse($this->covers($crcc, $this->vacantSchool));
    }

    public function test_deactivating_the_crcc_ends_their_extra_clusters(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->home);
        $this->actingAs($this->admin())->post(route('admin.users.extra-clusters.store', $crcc), ['cluster_id' => $this->vacant->id])->assertSessionHas('success');
        $this->patch(route('admin.users.status', $crcc))->assertSessionHas('success');
        $this->assertSame(0, CrccExtraCluster::current()->count());
    }

    public function test_sign_in_answer_is_a_field_like_mobile_and_password(): void
    {
        config(['inspection.login.math_captcha' => true, 'inspection.captcha_enabled' => false]);
        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'input-group login-field'));
        $this->assertStringContainsString('bi bi-calculator', $html);
    }
}
