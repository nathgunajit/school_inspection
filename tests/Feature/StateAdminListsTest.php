<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use Tests\TestCase;

/** 03-12-2026: the State Admin has no "My" lists (My Inspections, My Schools, My Visits); In My Area shows every inspection. */
class StateAdminListsTest extends TestCase
{
    public function test_the_state_admin_has_no_my_lists(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $dash = $this->get(route('dashboard'))->assertOk();
        $dash->assertDontSee(route('inspections.mine'), false)->assertDontSee(route('schools.mine'), false)->assertDontSee('My Visits');
        $dash->assertSee(route('inspections.area'), false);

        // old links open In My Area / Find School; the exports too
        $this->get(route('inspections.mine'))->assertRedirect(route('inspections.area'));
        $this->get(route('schools.mine'))->assertRedirect(route('schools.index'));
        $this->get(route('schools.mine.export'))->assertRedirect(route('schools.index'));
        $this->get(route('schools.mine.export-pdf'))->assertRedirect(route('schools.index'));

        // no tabs to the My lists; In My Area and Find School still work
        $this->get(route('inspections.area'))->assertOk()->assertDontSee('My Inspections');
        $this->get(route('schools.index'))->assertOk()->assertDontSee('See all my schools')->assertDontSee(route('schools.mine'), false);
        $this->get(route('profile'))->assertOk()->assertDontSee('Your own inspections');
    }

    public function test_officers_keep_their_my_lists(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $this->actingAs($crcc);
        $this->get(route('dashboard'))->assertOk()->assertSee(route('inspections.mine'), false)->assertSee('My Visits');
        $this->get(route('inspections.mine'))->assertOk();
        $this->get(route('schools.mine'))->assertOk();
        $this->get(route('schools.index'))->assertOk()->assertSee('See all my schools');
        $this->get(route('profile'))->assertOk()->assertSee('Your own inspections');
    }
}
