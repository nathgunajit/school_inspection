<?php

namespace App\Notifications;

/** 09-12-2026: the other person cancelled a video call, or the VSK user marked it completed (with the outcome). */
class VideoCallUpdated extends InAppAlert
{
    public function __construct(public string $action, public string $when, public string $by, public ?string $note = null) {}

    protected function kind(): string { return 'video_call_'.$this->action; }

    protected function icon(): string { return $this->action === 'completed' ? 'bi-check2-circle' : 'bi-x-circle'; }

    protected function title(): string
    {
        return $this->action === 'completed' ? 'Video call of '.$this->when.' completed' : 'Video call of '.$this->when.' cancelled';
    }

    protected function body(): string
    {
        return ($this->action === 'completed' ? 'Outcome recorded by '.$this->by : 'Cancelled by '.$this->by).($this->note ? ': '.$this->note : '.');
    }

    protected function url(): string { return route('vsk-calls.index', [], false); }
}
