<?php

namespace App\Notifications;

/** 09-12-2026: a VSK user and a CRCC: the other side booked a video call with you (bell alert with the Video Calls link and the call link). */
class VideoCallScheduled extends InAppAlert
{
    public function __construct(public int $callId, public string $when, public string $by, public bool $now = false, public string $platform = 'Jitsi Meet', public ?string $link = null) {}

    protected function kind(): string { return 'video_call_scheduled'; }

    protected function icon(): string { return $this->platform === 'Google Meet' ? 'bi-google' : 'bi-camera-video'; }

    protected function title(): string { return $this->now ? 'Video call now with '.$this->by : 'Video call booked for '.$this->when; }

    protected function body(): string
    {
        return ($this->now ? $this->by.' is calling you now on '.$this->platform.'. Open Video Calls and press Join.'
            : 'With '.$this->by.' on '.$this->platform.'. Open Video Calls to join at that time.');
        // 16-12-2026 (round 56, test report): the long join link is no longer printed in the bell / pop-up text (the SMS
        // and Send link keep it; Video Calls has the Join button)
    }

    protected function url(): string { return route('vsk-calls.index', [], false); }
}
