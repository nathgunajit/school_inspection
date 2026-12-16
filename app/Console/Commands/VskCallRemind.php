<?php

namespace App\Console\Commands;

use App\Models\VskCall;
use App\Notifications\VideoCallReminder;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 09-12-2026: a bell reminder to both people VskCall::REMIND_MINUTES before a booked video call (VSK ↔ CRCC).
 * Each call is reminded once (reminded_at); calls made "now" are marked when booked. Scheduled every five minutes.
 */
class VskCallRemind extends Command
{
    protected $signature = 'vsk-calls:remind';

    protected $description = 'Remind the VSK user and the CRCC of a video call starting soon';

    public function handle(): int
    {
        // 16-12-2026 (round 56): calls whose time passed more than an hour ago are closed as Missed
        if ($missed = VskCall::closeMissed()) {
            $this->info("{$missed} call(s) closed as missed.");
        }
        $sent = 0;
        VskCall::query()->where('status', VskCall::SCHEDULED)->whereNull('reminded_at')
            ->where('scheduled_at', '<=', now()->addMinutes(VskCall::REMIND_MINUTES))
            ->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))
            ->with(['vsk:id,name', 'crcc:id,name'])->orderBy('id')
            ->each(function (VskCall $call) use (&$sent) {
                DB::transaction(function () use ($call, &$sent) {
                    // claim the call first, so two overlapping runs never remind twice
                    if (! VskCall::whereKey($call->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                        return;
                    }
                    $time = $call->scheduled_at->format('H:i');
                    $call->vsk?->notify(new VideoCallReminder($time, (string) $call->crcc?->name, $call->platformLabel()));
                    $call->crcc?->notify(new VideoCallReminder($time, (string) $call->vsk?->name, $call->platformLabel()));
                    AuditLogger::log('vsk_call_reminded', $call);
                    $sent++;
                });
            });
        $this->info("Video call reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
