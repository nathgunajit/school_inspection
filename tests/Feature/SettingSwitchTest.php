<?php

namespace Tests\Feature;

use App\Models\SchoolDisplaySetting;
use App\Models\VideoCallSetting;
use Tests\TestCase;

/**
 * 10-12-2026 (user request): every State Admin setting shows its state clearly (On / Off, Enabled / Disabled,
 * Shown / Hidden) with at most one short line of text.
 */
class SettingSwitchTest extends TestCase
{
    public function test_modules_say_enabled_or_disabled(): void
    {
        // 14-12-2026 (round 31): the Inspection Schedules switch (Settings Overview) went with the module
        $this->actingAs($this->admin())->get(route('today.settings'))->assertOk()
            ->assertSee('<span class="set-state is-on" data-on="Enabled" data-off="Disabled" aria-hidden="true">Enabled</span>', false) // Today's Schools module
            ->assertSee('data-on="Shown" data-off="Hidden"', false)                                                                    // the list
            ->assertDontSee('The list is made the evening before');
    }

    public function test_rules_and_options_say_on_or_off_without_long_text(): void
    {
        SchoolDisplaySetting::current()->update(['radius_check' => true, 'radius_m' => 800]);
        $this->actingAs($this->admin())->get(route('admin.inspection-rules'))->assertOk()
            ->assertSee('<span class="set-state is-on">On · 800 m</span>', false)
            ->assertSee('data-on="On" data-off="Off"', false)
            ->assertDontSee('With these settings')->assertDontSee('Examples (today');

        VideoCallSetting::create(['low_bandwidth' => false] + VideoCallSetting::defaults());
        \Illuminate\Support\Facades\Cache::forget(VideoCallSetting::CACHE_KEY);
        $this->get(route('admin.video-call-settings'))->assertOk()
            ->assertSee('<span class="set-state is-off">Off</span>', false)
            ->assertDontSee('Google Meet on a weak network');
    }
}
