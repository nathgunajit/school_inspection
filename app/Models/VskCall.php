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

    /** The default agenda for a call about one inspection: "For school inspection review: SCHOOL (date)". */
    public static function agendaFor(?Inspection $inspection): string
    {
        return $inspection?->school
            ? mb_substr(self::DEFAULT_AGENDA.': '.$inspection->school->name.' ('.$inspection->inspection_date?->format('d-m-Y').')', 0, 500)
            : self::DEFAULT_AGENDA;
    }

    protected $fillable = ['vsk_user_id', 'crcc_user_id', 'inspection_id', 'scheduled_at', 'room', 'platform', 'meet_url', 'status', 'agenda', 'outcome',
        'created_by', 'completed_at', 'cancelled_at', 'reminded_at'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public static function newRoom(): string
    {
        return 'ssa-'.Str::lower(Str::random(32));
    }

    public function vsk() { return $this->belongsTo(User::class, 'vsk_user_id'); }

    public function crcc() { return $this->belongsTo(User::class, 'crcc_user_id'); }

    public function inspection() { return $this->belongsTo(Inspection::class); }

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
