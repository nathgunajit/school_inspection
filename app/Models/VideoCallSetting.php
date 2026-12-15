<?php

namespace App\Models;

use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Model;

/**
 * 09-12-2026: VSK ↔ CRCC video call settings (State Admin, Admin Settings → Video Call Settings), one row.
 * Read by VskCall::joinUrl() / App\Support\JitsiConfig (server and low-bandwidth link) and the booking forms (platform).
 */
class VideoCallSetting extends Model
{
    /**
     * A public Jitsi server without host sign-in (no authdomain / tokenAuthUrl in its config.js, checked 09-12-2026), so
     * the first person opens the room and nobody waits. meet.jit.si makes the first person sign in (August 2023).
     */
    public const DEFAULT_JITSI = 'https://meet.element.io';

    /**
     * 11-12-2026 (round 13, user request "Verify: the video frame within the website on one side, the questions on the other"):
     * the default moved from https://meet.ffmuc.net (X-Frame-Options SAMEORIGIN, so the call always opened in a window) to
     * https://meet.element.io: no X-Frame-Options / frame-ancestors and no authdomain / tokenAuthUrl (checked 11-12-2026),
     * so the call plays inside the page. Migration 2026_12_11_000001 moved a saved ffmuc server.
     */
    public const OLD_DEFAULT_JITSI = 'https://meet.ffmuc.net';

    public const HEIGHTS = [180 => '180p (very weak network)', 240 => '240p (weak network, default)', 360 => '360p (fair network)'];

    protected $fillable = ['jitsi_base', 'jitsi_embeddable', 'jitsi_checked_at', 'default_platform', 'low_bandwidth', 'max_height', 'updated_by',
        'google_client_id', 'google_client_secret', 'google_refresh_token', 'google_account', 'google_connected_at'];

    /** 09-12-2026: the Google OAuth secret and refresh token are stored encrypted (APP_KEY) and never serialised. */
    protected $casts = ['low_bandwidth' => 'boolean', 'max_height' => 'integer',
        'google_client_secret' => 'encrypted', 'google_refresh_token' => 'encrypted', 'google_connected_at' => 'datetime',
        'jitsi_embeddable' => 'boolean', 'jitsi_checked_at' => 'datetime'];

    protected $hidden = ['google_client_secret', 'google_refresh_token'];


    /** Cache key of the row (read on every page with "Video call now", every booking form and every Join). */
    public const CACHE_KEY = 'video-call-setting.v2'; // v2 (round 31): columns removed

    protected static function booted(): void
    {
        static::saved(function () {
            RequestMemo::forget('video-call-setting');
            \Illuminate\Support\Facades\Cache::forget(self::CACHE_KEY);
        });
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * The setting row, cached until it is saved, once per request. No row yet: the defaults, not saved (a read never
     * writes; the first Save on Video Call Settings stores the row). Change it with fill()->save(), not update().
     */
    public static function current(): self
    {
        return RequestMemo::remember('video-call-setting', function () {
            $attrs = \Illuminate\Support\Facades\Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->first()?->getAttributes() ?? []);

            return $attrs ? (new static)->newFromBuilder($attrs) : new static(self::defaults());
        });
    }

    /** The first values (before the State Admin saves the page). */
    public static function defaults(): array
    {
        $base = config('inspection.vsk.jitsi_base') ?: self::DEFAULT_JITSI;

        return ['jitsi_base' => $base,
            // 11-12-2026 (round 13): the default server is known to allow framing (checked 11-12-2026); any other is checked on Save
            'jitsi_embeddable' => rtrim($base, '/') === self::DEFAULT_JITSI ? true : null,
            'default_platform' => 'jitsi', 'low_bandwidth' => true, 'max_height' => 240];
    }

    /**
     * 10-12-2026: the near-the-school call highlight radius in metres. 14-12-2026 (round 31, user request "duplicated
     * setting remove"): the Inspection Rules distance (school_display_settings.radius_m, "Only near the school"), always
     * on; the Video Call Settings radius and switch were removed. Kept nullable for the callers.
     */
    public function nearRadius(): ?int
    {
        return (int) (SchoolDisplaySetting::current()->radius_m ?: 500);
    }

    public function jitsiBase(): string
    {
        return rtrim($this->jitsi_base ?: self::DEFAULT_JITSI, '/');
    }

    /**
     * 09-12-2026: the call shows inside the verify form only when the Jitsi server allows framing (App\Support\FrameCheck,
     * run when Video Call Settings is saved). Not checked / refused: the side window.
     */
    public function embeddable(): bool
    {
        return $this->jitsi_embeddable === true;
    }

    /** meet.jit.si asks the first person to sign in as host: the settings page warns about it. */
    public function needsHostSignIn(): bool
    {
        return (bool) preg_match('#^https://(8x8\.vc|meet\.jit\.si)(/|$)#i', $this->jitsiBase());
    }
}
