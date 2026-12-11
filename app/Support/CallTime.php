<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * 10-12-2026 (user request "VSK: upcoming call timing displayed properly for understanding"): a call time in plain words,
 * 12-hour clock, application time zone (Asia/Kolkata):
 *   label():    "Today · 3:30 PM", "Tomorrow · 10:00 AM", "Yesterday · 4:15 PM", "Fri 12 Dec · 11:00 AM"
 *   relative(): "in 25 min", "in 2 h 10 min", "in 3 days", "Live now", "started 8 min ago", "missed"
 * <x-call-time> prints both; resources/js/vsk-calls.js keeps the relative part fresh ([data-call-at]).
 */
final class CallTime
{
    /** A call counts as live from its time until this many minutes after (VskCall::OVERDUE_MINUTES). */
    public const LIVE_MINUTES = 60;

    public static function label(?CarbonInterface $at): string
    {
        if (! $at) {
            return '';
        }
        $at = Carbon::instance($at)->timezone(config('app.timezone'));
        $day = match (true) {
            $at->isToday() => 'Today',
            $at->isTomorrow() => 'Tomorrow',
            $at->isYesterday() => 'Yesterday',
            $at->isSameYear(now()) => $at->format('D j M'),
            default => $at->format('j M Y'),
        };

        return $day.' · '.self::clock($at);
    }

    /** "3:30 PM". */
    public static function clock(?CarbonInterface $at): string
    {
        return $at ? Carbon::instance($at)->timezone(config('app.timezone'))->format('g:i A') : '';
    }

    /** How far the call is from now, for an open call. $open = false: past calls get no relative text. */
    public static function relative(?CarbonInterface $at, bool $open = true): string
    {
        if (! $at || ! $open) {
            return '';
        }
        $mins = (int) floor((Carbon::instance($at)->getTimestamp() - now()->getTimestamp()) / 60);
        if ($mins > 0) {
            return 'in '.self::span($mins);
        }
        if ($mins === 0) {
            return 'Live now';
        }
        $ago = -$mins;

        return $ago <= self::LIVE_MINUTES ? 'started '.self::span($ago).' ago' : 'missed';
    }

    /** 25 → "25 min", 130 → "2 h 10 min", 3000 → "2 days". */
    public static function span(int $mins): string
    {
        if ($mins < 60) {
            return max(1, $mins).' min';
        }
        if ($mins < 24 * 60) {
            $h = intdiv($mins, 60);
            $m = $mins % 60;

            return $h.' h'.($m ? ' '.$m.' min' : '');
        }
        $d = (int) round($mins / (24 * 60));

        return $d.' day'.($d === 1 ? '' : 's');
    }

    /** 10-12-2026: time on a call: "45 s", "18 min", "1 h 05 min"; null = not measured. */
    public static function duration(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }
        if ($seconds < 60) {
            return $seconds.' s';
        }
        $m = intdiv($seconds + 30, 60);

        return $m < 60 ? $m.' min' : intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).' min';
    }
}
