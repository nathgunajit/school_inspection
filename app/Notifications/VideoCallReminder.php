<?php

namespace App\Notifications;

/** 09-12-2026: sent to both people VskCall::REMIND_MINUTES before a booked video call (vsk-calls:remind). */
class VideoCallReminder extends InAppAlert
{
    public function __construct(public string $time, public string $with, public string $platform) {}

    protected function kind(): string { return 'video_call_reminder'; }

    protected function icon(): string { return 'bi-alarm'; }

    protected function title(): string { return 'Video call with '.$this->with.' at '.$this->time; }

    protected function body(): string { return 'On '.$this->platform.'. Open Video Calls and press Join when it opens.'; }

    protected function url(): string { return route('vsk-calls.index', [], false); }
}
