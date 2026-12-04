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

    /** 04-12-2026 (follow-up "for all users only one notification icon"): every kind of user has the one bell only. */
    public function test_every_user_has_one_notification_icon(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $users = [
            'state admin' => $this->admin(),
            'state' => $this->officer(UserLevel::State, null, ['mobile' => '9123400501']),
            'district' => $this->officer(UserLevel::District, $cluster, ['mobile' => '9123400502']),
            'district programmer' => $this->districtProgrammer($cluster, ['mobile' => '9123400503']),
            'block' => $this->officer(UserLevel::Block, $cluster, ['mobile' => '9123400504']),
            'block mis' => $this->blockMis($cluster, ['mobile' => '9123400505']),
            'cluster' => $this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400506']),
        ];
        foreach ($users as $who => $user) {
            $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'class="topbar-icon"'), "$who: one icon in the top bar");
            $this->assertSame(1, substr_count($html, 'aria-label="Notifications"'), "$who: the bell");
            $this->assertStringNotContainsString('data-notice-count-wrap', $html, "$who: no separate notices icon");
        }
    }

    public function test_mobile_number_changes_are_in_the_bell(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $mis = $this->blockMis($cluster);
        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400601']);
        \App\Models\MobileChangeRequest::create(['user_id' => $crcc->id, 'old_mobile' => $crcc->mobile, 'new_mobile' => '9123400602', 'status' => 'pending']);

        $html = $this->actingAs($mis)->get(route('dashboard'))->assertOk()
            ->assertSee('data-bell-row="mobile"', false)->assertSee('data-bell-mobile="1"', false)->assertSee('Mobile number changes')->getContent();
        $this->assertStringContainsString('<span class="alert-pill" data-bell-count="mobile">1</span>', $html);
        $this->getJson(route('alerts.count'))->assertOk()->assertJsonPath('mobile', 1);
        $this->assertSame(1, $this->actingAs($this->admin())->getJson(route('alerts.count'))->json('mobile'), 'the State Admin decides every request');

        // decided: the count drops at once (version key); a Cluster officer has no mobile row
        \App\Models\MobileChangeRequest::query()->update(['status' => 'rejected']);
        \App\Models\MobileChangeRequest::first()->save(); // a model save bumps the version (a mass update does not)
        $this->actingAs($mis)->getJson(route('alerts.count'))->assertJsonPath('mobile', 0);
        $this->actingAs($crcc)->get(route('dashboard'))->assertOk()->assertDontSee('data-bell-row="mobile"', false);
    }
}
