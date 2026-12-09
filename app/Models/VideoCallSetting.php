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
    public const DEFAULT_JITSI = 'https://meet.ffmuc.net';

    public const HEIGHTS = [180 => '180p (very weak network)', 240 => '240p (weak network, default)', 360 => '360p (fair network)'];

    protected $fillable = ['jitsi_base', 'default_platform', 'low_bandwidth', 'max_height', 'start_audio_only', 'updated_by'];

    protected $casts = ['low_bandwidth' => 'boolean', 'start_audio_only' => 'boolean', 'max_height' => 'integer'];

    /** Cache key of the row (read on every page with "Video call now", every booking form and every Join). */
    public const CACHE_KEY = 'video-call-setting.v1';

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
        return ['jitsi_base' => config('inspection.vsk.jitsi_base') ?: self::DEFAULT_JITSI,
            'default_platform' => 'jitsi', 'low_bandwidth' => true, 'max_height' => 240, 'start_audio_only' => false];
    }

    public function jitsiBase(): string
    {
        return rtrim($this->jitsi_base ?: self::DEFAULT_JITSI, '/');
    }

    /** meet.jit.si asks the first person to sign in as host: the settings page warns about it. */
    public function needsHostSignIn(): bool
    {
        return (bool) preg_match('#^https://(8x8\.vc|meet\.jit\.si)(/|$)#i', $this->jitsiBase());
    }
}
