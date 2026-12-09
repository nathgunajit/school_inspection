<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\MasterValue;
use App\Models\User;
use Tests\TestCase;

/** 09-12-2026: the State Admin adds a user of any type (no approval), with the registration / transfer area rules. */
class AdminCreateUserTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->first();
    }

    private function data(UserLevel $level, array $extra = []): array
    {
        $b = $this->cluster->block;

        return array_merge([
            'level' => $level->value, 'name' => 'New Officer', 'gender' => 'female', 'mobile' => '9876543210', 'email' => 'new.officer@example.com',
            'designation_id' => MasterValue::idFor('designation', 'cluster_resource_coordinator'),
            'state_id' => $b->district->state_id, 'district_id' => $b->district_id, 'block_id' => $b->id, 'cluster_id' => $this->cluster->id,
        ], $extra);
    }

    public function test_the_admin_adds_a_cluster_officer_active_with_a_temporary_password(): void
    {
        $this->actingAs($this->admin())->get(route('admin.users.create'))->assertOk()->assertSee('User type');
        $this->post(route('admin.users.store'), $this->data(UserLevel::Cluster))->assertRedirect()->assertSessionHas('success');

        $u = User::where('mobile', '9876543210')->firstOrFail();
        $this->assertSame(UserLevel::Cluster, $u->level);
        $this->assertTrue($u->isActive());
        $this->assertTrue($u->must_change_password);
        $this->assertSame($this->cluster->id, $u->currentJurisdiction->cluster_id);
        $this->assertSame('approved', $u->registrationRequests()->first()->status);
        $this->assertTrue(AuditLog::where('action', 'user_created_by_admin')->where('auditable_id', $u->id)->exists());
    }

    public function test_one_crcc_per_cluster_and_one_block_mis_per_block(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->data(UserLevel::Cluster))->assertSessionHas('error');
        $this->assertNull(User::where('mobile', '9876543210')->first());

        $mis = MasterValue::idFor('designation', User::BLOCK_MIS);
        $this->post(route('admin.users.store'), $this->data(UserLevel::Block, ['designation_id' => $mis]))->assertSessionHas('success');
        $this->post(route('admin.users.store'), $this->data(UserLevel::Block, ['designation_id' => $mis, 'mobile' => '9876543211', 'email' => 'b2@example.com']))
            ->assertSessionHas('error');
    }

    public function test_areas_must_belong_together_and_state_officers_need_none(): void
    {
        $far = $this->otherCluster($this->cluster);
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->data(UserLevel::Cluster, ['cluster_id' => $far->id]))
            ->assertSessionHasErrors('district_id');

        $this->post(route('admin.users.store'), $this->data(UserLevel::State, ['district_id' => null, 'block_id' => null, 'cluster_id' => null,
            'designation_id' => MasterValue::idFor('designation', 'joint_director')]))->assertSessionHas('success');
        $u = User::where('mobile', '9876543210')->firstOrFail();
        $this->assertSame(UserLevel::State, $u->level);
        $this->assertNull($u->currentJurisdiction->district_id);
    }

    public function test_officers_need_a_designation_and_only_the_state_admin_adds_users(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->data(UserLevel::Cluster, ['designation_id' => null]))
            ->assertSessionHasErrors('designation_id');

        $this->actingAs($this->districtProgrammer($this->cluster))->get(route('admin.users.create'))->assertForbidden();
        $this->post(route('admin.users.store'), $this->data(UserLevel::Cluster))->assertForbidden();
    }
}
