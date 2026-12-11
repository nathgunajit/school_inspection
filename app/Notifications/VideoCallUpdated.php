<?php

namespace App\Notifications;

/** 09-12-2026: the other person cancelled a video call, or the VSK user marked it completed (with the outcome). */
class VideoCallUpdated extends InAppAlert
{
    /** $action = completed | cancelled | rescheduled (09-12-2026; $to = the new time). */
    public function __construct(public string $action, public string $when, public string $by, public ?string $note = null, public ?string $to = null) {}

    protected function kind(): string { return 'video_call_'.$this->action; }

    protected function icon(): string { return match ($this->action) { 'completed' => 'bi-check2-circle', 'rescheduled' => 'bi-calendar-event', default => 'bi-x-circle' }; }

    protected function title(): string
    {
        return match ($this->action) {
            'completed' => 'Video call of '.$this->when.' completed',
            'rescheduled' => 'Video call moved to '.$this->to,
            default => 'Video call of '.$this->when.' cancelled',
        };
    }

    protected function body(): string
    {
        return match ($this->action) {
            'completed' => 'Outcome recorded by '.$this->by,
            'rescheduled' => 'Moved from '.$this->when.' by '.$this->by,
            default => 'Cancelled by '.$this->by,
        }.($this->note ? ': '.$this->note : '.');
    }

    protected function url(): string { return route('vsk-calls.index', [], false); }
}
