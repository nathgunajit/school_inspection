<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * 11-12-2026 (round 15, user request "Clusters and CRCCs report: default Monthly; Daily, Monthly, Yearly and Custom From
 * and To"): one period picker for the reports (?period=&from=&to=). A period gives the dates up to today; dates alone (older
 * links) are a custom period; nothing is the default. Used by the Clusters & CRCCs page and the Video Call Report.
 */
final class ReportPeriod
{
    public const LABELS = ['today' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly', 'custom' => 'Custom'];

    /**
     * 14-12-2026 (round 33, user request "find the security issue and fix all reports"): a custom From / To may span at most
     * this many days (5 years). A range such as 1900–2100 made the reports group and loop over centuries.
     */
    public const MAX_DAYS = 1830;

    public const SPAN_MESSAGE = 'Choose a period of at most 5 years.';

    /**
     * The validation rule for the To field (with the request's From): at most MAX_DAYS after From. Nothing to check when
     * either date is missing or not a date (the date rules report that).
     */
    public static function spanRule(Request $request, string $fromField = 'from'): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request, $fromField) {
            $from = $request->input($fromField);
            if (! is_string($from) || ! is_string($value) || $from === '' || $value === '') {
                return;
            }
            try {
                $days = Carbon::parse($from)->diffInDays(Carbon::parse($value), false);
            } catch (\Throwable) {
                return;
            }
            if ($days > self::MAX_DAYS) {
                $fail(self::SPAN_MESSAGE);
            }
        };
    }

    /**
     * @param  list<string>  $allowed  keys of LABELS
     * @return array{period: string, from: string, to: string}
     */
    public static function resolve(Request $request, array $allowed, string $default = 'month'): array
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in($allowed)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from', self::spanRule($request)], // 14-12-2026 (round 33)
        ], ['to.after_or_equal' => 'The To date must be on or after the From date.']);

        return self::dates($f['period'] ?? null, $f['from'] ?? null, $f['to'] ?? null, $default);
    }

    /** @return array{period: string, from: string, to: string} */
    public static function dates(?string $period, ?string $from, ?string $to, string $default = 'month'): array
    {
        $period ??= ($from || $to) ? 'custom' : $default;
        if ($period !== 'custom') {
            $from = match ($period) {
                'today' => now()->toDateString(),
                'week' => now()->startOfWeek(Carbon::MONDAY)->toDateString(),
                'year' => now()->startOfYear()->toDateString(),
                default => now()->startOfMonth()->toDateString(),
            };
            $to = now()->toDateString();
        }
        $from = $from ? Carbon::parse($from)->toDateString() : now()->startOfMonth()->toDateString();
        $to = $to ? Carbon::parse($to)->toDateString() : now()->toDateString();

        return ['period' => $period, 'from' => $from, 'to' => $to];
    }

    /** "01 Dec 2026 – 11 Dec 2026" (one date when both are the same). */
    public static function label(array $p): string
    {
        $a = Carbon::parse($p['from']);

        return $a->format('d M Y').($p['from'] !== $p['to'] ? ' – '.Carbon::parse($p['to'])->format('d M Y') : '');
    }
}
