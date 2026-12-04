<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use Tests\TestCase;

/** 04-12-2026 (user request): no "New inspection" button (sidebar, phone "+") for the State Admin, District Programmers and Block MIS. */
class SidebarNewInspectionTest extends TestCase
{
    public function test_user_managers_get_no_new_inspection_button(): void
    {
        foreach (['admin' => $this->admin(), 'programmer' => $this->districtProgrammer(), 'mis' => $this->blockMis()] as $who => $u) {
            $this->actingAs($u)->get(route('dashboard'))->assertOk()
                ->assertDontSee('class="btn-new"', false)->assertDontSee('class="fab"', false);
        }
    }

    public function test_inspecting_officers_keep_it(): void
    {
        foreach ([UserLevel::Cluster, UserLevel::Block, UserLevel::District] as $level) {
            $this->actingAs($this->officer($level))->get(route('dashboard'))->assertOk()
                ->assertSee('class="btn-new"', false)->assertSee('class="fab"', false);
        }
    }
}
