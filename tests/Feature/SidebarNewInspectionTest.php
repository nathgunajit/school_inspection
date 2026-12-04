<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use Tests\TestCase;

/** 04-12-2026 (user request): the "New inspection" button (sidebar, phone "+") is hidden for the State Admin only. */
class SidebarNewInspectionTest extends TestCase
{
    public function test_state_admin_gets_no_new_inspection_button(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertDontSee('class="btn-new"', false)->assertDontSee('class="fab"', false);
    }

    public function test_everyone_else_keeps_it(): void
    {
        $users = ['programmer' => $this->districtProgrammer(), 'mis' => $this->blockMis(),
            'cluster' => $this->officer(UserLevel::Cluster), 'block' => $this->officer(UserLevel::Block), 'district' => $this->officer(UserLevel::District)];
        foreach ($users as $who => $u) {
            $this->actingAs($u)->get(route('dashboard'))->assertOk()
                ->assertSee('class="btn-new"', false)->assertSee('class="fab"', false);
        }
    }
}
