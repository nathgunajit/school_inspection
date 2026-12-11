<?php

namespace App\Models;

use App\Support\RequestMemo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * 10-12-2026: Admin Settings → Session & Office Hours (State Admin), one row.
 *  - idle_logout / idle_minutes: every user is signed out after that many minutes without activity
 *    (App\Http\Middleware\IdleLogout; the sign-out is written to user_login_logs, logout_reason "idle").
 *  - office_hours / office_start / office_end: video calls are scheduled and made only in these hours
 *    (VskCallController), and the CRCC's location is shared only then (position-share.js, PositionController).
 *  - location_prompt: a CRCC signing in during the office hours is asked for the location first (LocationPromptController).
 * Cached (read on every request); saving clears it.
 */
class SessionSetting extends Model
{
    public const CACHE_KEY = 'session-settings';

    public const IDLE_MIN = 5;

    public const IDLE_MAX = 240;

    public const DEFAULTS = ['idle_logout' => true, 'idle_minutes' => 30, 'office_hours' => true, 'office_start' => '10:00', 'office_end' => '17:00', 'location_prompt' => true];

    protected $fillable = ['idle_logout', 'idle_minutes', 'office_hours', 'office_start', 'office_end', 'location_prompt', 'updated_by'];

    protected $casts = ['idle_logout' => 'boolean', 'idle_minutes' => 'integer', 'office_hours' => 'boolean', 'location_prompt' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(function () {
            Cache::forget(self::CACHE_KEY);
            RequestMemo::forget(self::CACHE_KEY);
        });
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The row (made with the defaults when missing), cached 5 minutes and memoized per request. */
    public static function current(): self
    {
        return RequestMemo::remember(self::CACHE_KEY, function () {
            $attrs = Cache::remember(self::CACHE_KEY, 300, fn () => (static::query()->first() ?? static::create(self::DEFAULTS))->getAttributes());

            return (new static)->newFromBuilder($attrs);
        });
    }

    /** Minutes without activity before sign-out, or null when the rule is off. */
    public static function idleMinutes(): ?int
    {
        $s = static::current();

        return $s->idle_logout ? max(self::IDLE_MIN, min(self::IDLE_MAX, (int) $s->idle_minutes)) : null;
    }

    /** Whether $at (default now) is inside the office hours; always true when the rule is off. */
    public static function inOfficeHours(?CarbonInterface $at = null): bool
    {
        $s = static::current();
        if (! $s->office_hours) {
            return true;
        }
        $t = ($at ?? now())->format('H:i');

        return $t >= $s->office_start && $t < $s->office_end;
    }

    /** Office hours on? */
    public static function officeHoursOn(): bool
    {
        return (bool) static::current()->office_hours;
    }

    /** "10:00 AM – 1:00 PM". */
    public static function officeLabel(): string
    {
        $s = static::current();
        $f = fn (string $hm) => Carbon::createFromFormat('H:i', $hm)->format('g:i A');

        return $f($s->office_start).' – '.$f($s->office_end);
    }

    /** The office hours of the day of $at: [start, end] Carbon. */
    public static function officeWindow(CarbonInterface $at): array
    {
        $s = static::current();
        $d = Carbon::parse($at)->startOfDay();

        return [$d->copy()->setTimeFromTimeString($s->office_start), $d->copy()->setTimeFromTimeString($s->office_end)];
    }
}
