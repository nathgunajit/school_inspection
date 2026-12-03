<?php

namespace App\Models;

use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Model;

/**
 * 03-12-2026: the weekly off days of the whole state (0 = Sunday … 6 = Saturday), one row, set by the State Admin on the
 * Holiday Calendar. The single source for HolidayCalendar::weeklyOff(): Today's Schools, plans, alerts and the calendars.
 * Replaces the per-setting "Weekly off days" of Today's Schools Settings and config('inspection.holidays.weekly_off').
 */
class CalendarSetting extends Model
{
    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    protected $fillable = ['weekly_off', 'updated_by'];

    protected $casts = ['weekly_off' => 'array'];

    protected static function booted(): void
    {
        static::saved(fn () => RequestMemo::forget('calendar-setting'));
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return RequestMemo::remember('calendar-setting', fn () => static::query()->first()
            ?? static::create(['weekly_off' => array_map('intval', (array) config('inspection.holidays.weekly_off', [0]))]));
    }

    /** "Sunday", "Saturday, Sunday" or "none". */
    public function label(): string
    {
        $names = collect($this->weekly_off ?? [])->map(fn ($n) => self::DAYS[(int) $n] ?? null)->filter();

        return $names->isEmpty() ? 'none' : $names->implode(', ');
    }
}
