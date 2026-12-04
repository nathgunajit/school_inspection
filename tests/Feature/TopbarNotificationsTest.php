<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Cluster;
use App\Models\RegistrationRequest;
use Tests\TestCase;

/** 04-12-2026 (user request): one notification bell in the top bar for the alerts, the unread notices and the pending approvals. */
class TopbarNotificationsTest extends TestCase
{
    public function test_one_bell_carries_notices_approvals_and_alerts(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $mis = $this->blockMis($cluster);
        $admin = $this->admin();

        // a pending Cluster registration of the Block MIS's block
        $applicant = $this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400401']);
        $applicant->update(['status' => UserStatus::Pending]);
        RegistrationRequest::create(['user_id' => $applicant->id, 'status' => 'pending']);
        // an unread notice for Block officers
        $this->actingAs($admin)->post(route('notices.store'), [
            'type' => 'instruction', 'ref_no' => 'SSA/2026/9', 'title' => 'Block review meeting', 'body' => 'All Block officers attend the review meeting.',
            'notice_date' => today()->toDateString(), 'levels' => ['block'],
        ])->assertRedirect();
        \Illuminate\Support\Facades\Cache::flush();

        $res = $this->actingAs($mis)->get(route('dashboard'))->assertOk()
            ->assertSee('aria-label="Notifications"', false)->assertSee('data-bell-row="notices"', false)->assertSee('data-bell-row="approvals"', false)
            ->assertDontSee('aria-label="Unread notices"', false)->assertDontSee('aria-label="Pending approvals"', false)
            ->assertSee('data-bell-notices="1"', false)->assertSee('data-bell-approvals="1"', false);
        $this->assertSame(1, substr_count($res->getContent(), 'class="topbar-icon"'), 'one icon in the top bar');
        $this->assertMatchesRegularExpression('/data-alert-count\s*>2</', $res->getContent(), 'the total: 1 notice + 1 approval');

        $this->getJson(route('alerts.count'))->assertOk()->assertJsonPath('notices', 1)->assertJsonPath('approvals', 1)->assertJsonPath('count', 0);

        // the State Admin has no notices row; a Cluster officer no approvals row
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('data-bell-row="notices"', false);
        $this->getJson(route('alerts.count'))->assertJsonPath('notices', 0);
        $this->actingAs($this->officer(UserLevel::Cluster, $this->otherCluster($cluster)))->get(route('dashboard'))->assertOk()
            ->assertDontSee('data-bell-row="approvals"', false)->assertSee('aria-label="Notifications"', false);
    }
}
