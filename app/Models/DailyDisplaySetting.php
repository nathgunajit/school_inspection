<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * V14 item 5: Today's schools settings. district_id null = state default; a district row overrides it
 * for that district (one row per district over a state row).
 */
class DailyDisplaySetting extends Model
{
    /** Officer levels a district setting may choose; the others come from the state default (25-11-2026). */
    public const DISTRICT_LEVELS = ['cluster', 'block'];
    public const STATE_ONLY_LEVELS = ['district', 'state'];

    /** V15 (26-11-2026): set by the State Administrator for every user; a district row always takes these from the state row. */
    public const STATE_ONLY_FIELDS = ['allow_skip', 'notify_enabled', 'notify_time', 'reminder_enabled', 'reminder_time'];

    public const SELECTIONS = ['priority' => 'By priority (the options below)', 'random' => 'Random from the eligible schools'];

    /**
     * 14-12-2026 (round 23, user request "once completed, Stop or Continue option"): a list where every school is done
     * gets the next schools (continue, DailySchoolListService::topUp()) or ends for the day (stop). Not in listStamp():
     * it changes no list already made.
     */
    public const AFTER_DONE = ['continue' => 'Continue', 'stop' => 'Stop'];

    protected $fillable = ['district_id', 'enabled', 'module_enabled', 'levels', 'daily_limit', 'selection', 'prefer_not_inspected', 'prefer_low_rating', 'low_rating_below',
        'prefer_issues', 'prefer_less_visited', 'carry_forward', 'after_done', 'recent_days', 'skip_blocked', 'max_distance_km', 'updated_by',
        'allow_skip', 'notify_enabled', 'notify_time', 'reminder_enabled', 'reminder_time'];

    protected $casts = ['enabled' => 'boolean', 'module_enabled' => 'boolean', 'levels' => 'array', 'daily_limit' => 'integer', 'low_rating_below' => 'integer',
        'prefer_not_inspected' => 'boolean', 'prefer_low_rating' => 'boolean', 'prefer_issues' => 'boolean', 'prefer_less_visited' => 'boolean',
        'carry_forward' => 'boolean', 'recent_days' => 'integer', 'skip_blocked' => 'boolean', 'max_distance_km' => 'integer',
        'allow_skip' => 'boolean', 'notify_enabled' => 'boolean', 'reminder_enabled' => 'boolean'];

    public function district() { return $this->belongsTo(District::class); }
    public function updater() { return $this->belongsTo(User::class, 'updated_by'); }

    public static function defaults(): array
    {
        return ['enabled' => true, 'levels' => ['cluster'], 'daily_limit' => 2, 'selection' => 'priority', 'prefer_not_inspected' => true,
            'prefer_low_rating' => true, 'low_rating_below' => 50, 'prefer_issues' => true, 'prefer_less_visited' => true, 'carry_forward' => true, 'after_done' => 'continue',
            'recent_days' => 30, 'skip_blocked' => true, 'max_distance_km' => null,
            'allow_skip' => true, 'notify_enabled' => true, 'notify_time' => '18:00', 'reminder_enabled' => true, 'reminder_time' => '14:00'];
    }

    /**
     * 01-12-2026: the State Admin's master switch for the whole Today's Schools module (state row). Off = no menu item,
     * dashboard card, page, lists, alerts or Today's-school exemption; the settings page stays for the State Admin.
     */
    public static function moduleOn(): bool
    {
        return (bool) (self::rows()->get(0)?->module_enabled ?? true);
    }

    /**
     * 16-12-2026 (round 58): every settings row (the state default + the district overrides, at most one per district),
     * read once per request; moduleOn() and forDistrict() use it, so the sidebar's Today's Schools check (test report L1)
     * adds no query. Keyed by district id, 0 = the state default.
     */
    private static function rows(): \Illuminate\Support\Collection
    {
        return \App\Support\RequestMemo::remember('daily_display.rows', fn () => static::query()->get()->keyBy(fn ($r) => (int) $r->district_id));
    }

    public static function state(): self
    {
        return static::whereNull('district_id')->first() ?? static::create(['district_id' => null] + self::defaults());
    }

    protected static function booted(): void
    {
        $forget = fn () => \App\Support\RequestMemo::forget('daily_display.');
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * 26-11-2026: read once per request (the dashboard asked three times, two queries each), like
     * the old CoverageSetting::forDistrict(). Each caller gets its own copy, so changing it in memory never leaks.
     */
    public static function forDistrict(?int $districtId): self
    {
        return clone \App\Support\RequestMemo::remember('daily_display.'.($districtId ?: 0), fn () => static::resolveForDistrict($districtId));
    }

    private static function resolveForDistrict(?int $districtId): self
    {
        $rows = self::rows();
        $stateRow = $rows->get(0) ? clone $rows->get(0) : static::state();
        $row = $districtId && $rows->get($districtId) ? clone $rows->get($districtId) : null;
        if (! $row) {
            return $stateRow;
        }
        // 25-11-2026: a district chooses only its Cluster / Block officers; District / State officers always follow the State.
        // Null levels = no own choice yet, so Cluster / Block follow the State too. Filled in memory, never saved.
        $state = $stateRow->levels ?? [];
        $raw = $row->getRawOriginal('levels');
        $own = array_intersect($raw === null ? $state : ($row->levels ?? []), self::DISTRICT_LEVELS);
        $row->levels = array_values(array_unique([...$own, ...array_intersect($state, self::STATE_ONLY_LEVELS)]));
        foreach (self::STATE_ONLY_FIELDS as $f) { // V15: Skip and the notices are the State's for everyone
            $row->{$f} = $stateRow->{$f};
        }

        return $row;
    }

    /**
     * 26-11-2026: a fingerprint of the values that decide which schools are on a list. A day's list made with another
     * stamp is refreshed on the officer's next view (DailySchoolListService::refresh()), so a settings change shows the
     * same day. enabled / levels / weekly off days are not in it: they are checked on every view anyway.
     * 03-12-2026: the skip period is the Inspection Rules block period (14-12-2026, round 31: the skip_window and weekly_off columns were dropped).
     */
    public function listStamp(): string
    {
        $rules = InspectionStartSetting::current();

        return sha1(json_encode([(int) $this->daily_limit, (string) $this->selection, (bool) $this->prefer_not_inspected, (bool) $this->prefer_low_rating,
            (int) $this->low_rating_below, (bool) $this->prefer_issues, (bool) $this->prefer_less_visited, (bool) $this->carry_forward,
            (int) $this->recent_days, (bool) $this->skip_blocked, (string) $rules->repeat_window, (bool) $rules->cross_level, $this->max_distance_km === null ? null : (int) $this->max_distance_km]));
    }

    /** A district row whose officer levels come from the state default. */
    public function followsStateLevels(): bool
    {
        return $this->district_id !== null && $this->getRawOriginal('levels') === null;
    }
}
