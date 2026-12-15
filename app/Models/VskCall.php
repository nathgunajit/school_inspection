<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * 09-12-2026: a video call between a VSK user and a CRCC (Cluster officer), made now or scheduled. The call runs in a
 * Jitsi Meet room (server: VideoCallSetting) named by a random token, or in a pasted Google Meet: no school data in the URL.
 */
class VskCall extends Model
{
    use HasEncryptedRouteKey;

    public const SCHEDULED = 'scheduled';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::SCHEDULED => 'Scheduled', self::COMPLETED => 'Completed', self::CANCELLED => 'Cancelled'];

    /** The Join button opens this many minutes before the call time. */
    public const JOIN_EARLY_MINUTES = 10;

    /** 09-12-2026: where the call runs: a Jitsi room made by the app, or a Google Meet link pasted by the booker. */
    public const PLATFORMS = ['jitsi' => 'Jitsi Meet', 'meet' => 'Google Meet'];

    public const MEET_URL_PATTERN = '#^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$#';

    /** The 15-minute reminder (vsk-calls:remind) and how late a still-open call counts as overdue. */
    public const REMIND_MINUTES = 15;

    public const OVERDUE_MINUTES = 60;

    /** 09-12-2026 (user request): the agenda filled in when booking (editable). */
    public const DEFAULT_AGENDA = 'For school inspection review';

    /**
     * 09-12-2026 (user request "inspection-wise verification, during inspection or after inspection"): when a call about an
     * inspection is held. During = the CRCC's open draft (the VSK watches the visit), after = the submitted inspection.
     */
    public const STAGES = ['during' => 'During inspection', 'after' => 'After inspection'];

    /** The stage an inspection allows: an open draft = during, submitted / unlocked = after, anything else none. */
    public static function stageFor(?Inspection $inspection): ?string
    {
        return match ($inspection?->status) {
            \App\Enums\InspectionStatus::Draft => 'during',
            \App\Enums\InspectionStatus::Submitted, \App\Enums\InspectionStatus::Unlocked => 'after',
            default => null,
        };
    }

    /** The default agenda for a call about one inspection: "For school inspection review: SCHOOL (date)" / "During inspection: …". */
    public static function agendaFor(?Inspection $inspection, ?string $stage = null): string
    {
        $stage ??= self::stageFor($inspection);

        return $inspection?->school ? self::agendaText($inspection->school->name, $inspection->inspection_date, $stage) : self::DEFAULT_AGENDA;
    }

    /** The agenda text for a school's inspection on a date, during or after it. */
    public static function agendaText(string $school, $date, ?string $stage): string
    {
        return mb_substr(($stage === 'during' ? 'During inspection' : self::DEFAULT_AGENDA).': '.$school.' ('.$date?->format('d-m-Y').')', 0, 500);
    }

    /** 10-12-2026: the agenda of a call about a school of the CRCC's Today's Schools (no inspection). */
    public static function agendaForSchool(string $school): string
    {
        return mb_substr('School visit: '.$school, 0, 500);
    }

    /**
     * 10-12-2026 (user request "Video Call: remove the line 'For school inspection review' / 'School visit'; the school above,
     * more attractive"): the agenda only when someone typed their own; the filled-in ones (DEFAULT_AGENDA…, "During
     * inspection: …", "School visit: …") repeat the school and the stage already shown, so they are not printed.
     */
    public function customAgenda(): ?string
    {
        $a = trim((string) $this->agenda);
        foreach ([self::DEFAULT_AGENDA, 'During inspection', 'School visit'] as $auto) {
            if ($a === '' || str_starts_with($a, $auto)) {
                return null;
            }
        }

        return $a;
    }

    public function stageLabel(): ?string
    {
        return self::STAGES[$this->stage] ?? null;
    }

    protected $fillable = ['vsk_user_id', 'crcc_user_id', 'inspection_id', 'school_id', 'stage', 'scheduled_at', 'room', 'platform', 'meet_url', 'google_space', 'status', 'agenda', 'outcome',
        'created_by', 'completed_at', 'cancelled_at', 'reminded_at', 'vsk_joined_at', 'crcc_joined_at', 'started_at', 'ended_at', 'duration_seconds',
        'checklist', 'checklist_at', 'answers', 'answers_at'];

    /** 10-12-2026: a call longer than this is counted as this (a window left open). */
    public const MAX_DURATION_SECONDS = 4 * 3600;

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_at' => 'datetime',
            'vsk_joined_at' => 'datetime', 'crcc_joined_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'duration_seconds' => 'integer',
            'checklist' => 'array', 'checklist_at' => 'datetime', 'answers' => 'array', 'answers_at' => 'datetime'];
    }

    /**
     * 10-12-2026 (user request "how much time spent on the call"): the first join of each side; the call starts when both
     * have joined. Saved quietly (no audit of its own: join is audited by the caller).
     */
    public function markJoined(User $user): void
    {
        $col = $user->id === $this->vsk_user_id ? 'vsk_joined_at' : ($user->id === $this->crcc_user_id ? 'crcc_joined_at' : null);
        if (! $col || $this->ended_at || $this->{$col}) {
            return;
        }
        $this->{$col} = now();
        if (! $this->started_at && $this->vsk_joined_at && $this->crcc_joined_at) {
            $this->started_at = now();
        }
        $this->save();
    }

    /**
     * End the call's clock (End call, Finish / complete, cancel after joining): once; from the start (both joined), else
     * from the first join; capped at MAX_DURATION_SECONDS. Nothing when nobody joined. Does not save.
     */
    public function stopClock(): void
    {
        $from = $this->started_at ?? collect([$this->vsk_joined_at, $this->crcc_joined_at])->filter()->min();
        if ($this->ended_at || ! $from) {
            return;
        }
        $this->ended_at = now();
        $this->duration_seconds = min(self::MAX_DURATION_SECONDS, max(0, (int) $from->diffInSeconds($this->ended_at, true)));
    }

    public static function newRoom(): string
    {
        return 'ssa-'.Str::lower(Str::random(32));
    }

    public function vsk() { return $this->belongsTo(User::class, 'vsk_user_id'); }

    public function crcc() { return $this->belongsTo(User::class, 'crcc_user_id'); }

    public function inspection() { return $this->belongsTo(Inspection::class); }

    /** 10-12-2026: the school the call is about (the inspection's, one of the CRCC's Today's Schools, or none). */
    public function school() { return $this->belongsTo(School::class); }

    /** 10-12-2026: what the call is about, in words: the stage, or "General call" when it has no inspection. */
    public function subjectLabel(): string
    {
        return $this->stageLabel() ?? 'General call';
    }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    /** 09-12-2026: bumped on every change, so the cached VskCallsDue of every user is fresh (VskCallsDue::VERSION_KEY). */
    protected static function booted(): void
    {
        $bump = fn () => \App\Support\VskCallsDue::bump();
        static::saved($bump);
        static::deleted($bump);
    }

    /**
     * The link that opens the call. Google Meet: the pasted link (Meet uses the Google account name). Jitsi: the room on
     * the Video Call Settings server, with a fragment holding the viewer's name and type ("Bhaskar Medhi (VSK)"), no name
     * / "open the app" screens and the low-bandwidth settings. A fragment never reaches a server's logs; no school data.
     */
    public function joinUrl(?User $viewer = null): string
    {
        if ($this->platform === 'meet' && $this->meet_url) {
            return $this->meet_url;
        }
        // 09-12-2026: the server and the low-bandwidth settings come from Video Call Settings (App\Support\JitsiConfig)
        return VideoCallSetting::current()->jitsiBase().'/'.$this->room.\App\Support\JitsiConfig::fragment($viewer);
    }

    /**
     * 09-12-2026 (user request "create and send the link"): the link sent to the other person. Google Meet: the Meet link
     * itself; Jitsi: the app's Join page (sign-in, then straight into the room with the name filled in).
     */
    public function shareLink(): string
    {
        return $this->platform === 'meet' && $this->meet_url ? $this->meet_url : route('vsk-calls.join', $this);
    }

    /** The message sent with the link (SMS / WhatsApp): who, when, platform, agenda, link. No school data beyond the agenda. */
    public function shareText(?User $from = null): string
    {
        return 'Video call ('.$this->platformLabel().')'.($from ? ' with '.$from->name.' ('.self::roleOf($from).')' : '')
            .' on '.$this->scheduled_at->format('d-m-Y').' at '.$this->scheduled_at->format('H:i')
            .($this->agenda ? '. Agenda: '.$this->agenda : '').'. Join: '.$this->shareLink();
    }

    /** "Send on WhatsApp" to $to (Indian mobile), the message filled in. */
    public function whatsappUrl(?User $to, ?User $from = null): string
    {
        return 'https://wa.me/'.($to?->mobile ? '91'.$to->mobile : '').'?text='.rawurlencode($this->shareText($from));
    }

    /** "VSK" or "CRCC": how the two people on a call are named. */
    public static function roleOf(?User $user): string
    {
        return $user?->level === \App\Enums\UserLevel::Vsk ? 'VSK' : 'CRCC';
    }

    public function platformLabel(): string
    {
        return self::PLATFORMS[$this->platform ?? 'jitsi'] ?? 'Jitsi Meet';
    }

    public function platformIcon(): string
    {
        return $this->platform === 'meet' ? 'bi-google' : 'bi-camera-video';
    }

    /** 09-12-2026: a Jitsi call on a server that allows framing shows inside the verify form (VideoCallSetting::embeddable()). */
    public function canEmbed(): bool
    {
        return $this->platform !== 'meet' && VideoCallSetting::current()->embeddable();
    }

    /**
     * 11-12-2026 (round 14, user report "Verify inspection: video call camera and mic on / off not working"): the iframe's
     * `allow` list. The frame opens vsk-calls.join (this site), which redirects to the Jitsi server; `allow="camera"`
     * without an origin means the origin of `src` (this site), so the browser withheld camera and mic from the Jitsi page.
     * Each feature now names this site and the Jitsi server's origin.
     */
    public function frameAllow(): string
    {
        $p = parse_url(VideoCallSetting::current()->jitsiBase());
        $origin = isset($p['scheme'], $p['host']) ? $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '') : '';
        $list = trim("'self' ".$origin);

        return collect(['camera', 'microphone', 'display-capture', 'autoplay', 'fullscreen', 'clipboard-write'])
            ->map(fn ($f) => $f.' '.$list)->implode('; ');
    }

    /** Joinable now (open, from JOIN_EARLY_MINUTES before until OVERDUE_MINUTES after the time). */
    public function isLive(): bool
    {
        return $this->canJoinNow() && now()->lte($this->scheduled_at->copy()->addMinutes(self::OVERDUE_MINUTES));
    }

    /** Still open more than OVERDUE_MINUTES after its time. */
    public function isOverdue(): bool
    {
        return $this->isOpen() && now()->gt($this->scheduled_at->copy()->addMinutes(self::OVERDUE_MINUTES));
    }

    /** One of the two people on the call. */
    public function involves(User $user): bool
    {
        return $user->id === $this->vsk_user_id || $user->id === $this->crcc_user_id;
    }

    /** The other person on the call, seen from $user. */
    public function otherParty(User $user): ?User
    {
        return $user->id === $this->vsk_user_id ? $this->crcc : $this->vsk;
    }

    public function isOpen(): bool
    {
        return $this->status === self::SCHEDULED;
    }

    /** Join is open from JOIN_EARLY_MINUTES before the call until it is completed or cancelled. */
    public function canJoinNow(): bool
    {
        return $this->isOpen() && now()->gte($this->scheduled_at->copy()->subMinutes(self::JOIN_EARLY_MINUTES));
    }
}
