<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Coverage setting (Inspection Coverage Report). 03-12-2026: only the **visit verification radius** of the state row
 * (district_id null; verify_radius_m, 0 = any distance) is set and read. The period and the inspection cycle are fixed
 * (config inspection.coverage.period_type / inspection_cycle: monthly / quarterly; anyone can pick another period on
 * the report); district rows and the period_type / custom_* / inspection_cycle columns are no longer used.
 */
class CoverageSetting extends Model
{
    public const PERIODS = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'custom' => 'Custom date range'];

    public const CYCLES = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'half_yearly' => 'Half-yearly', 'yearly' => 'Yearly'];

    protected $fillable = ['district_id', 'period_type', 'custom_from', 'custom_to', 'inspection_cycle', 'verify_radius_m', 'updated_by'];

    protected $casts = ['custom_from' => 'date', 'custom_to' => 'date', 'verify_radius_m' => 'integer'];

    protected static function booted(): void
    {
        $forget = fn () => \App\Support\RequestMemo::forget('coverage.');
        static::saved($forget);
        static::deleted($forget);
    }

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The state default row (created with config defaults if it is missing). 27-11-2026: remembered for the request. */
    public static function state(): self
    {
        return \App\Support\RequestMemo::remember('coverage.state', fn () => static::whereNull('district_id')->first() ?? static::create([
            'district_id' => null,
            'period_type' => config('inspection.coverage.period_type', 'monthly'),
            'inspection_cycle' => config('inspection.coverage.inspection_cycle', 'quarterly'),
            'verify_radius_m' => config('inspection.coverage.verify_radius_m', 500),
        ]));
    }

    /** The setting that applies to a district: its own row, else the state default. */
    public static function forDistrict(?int $districtId): self
    {
        // 25-11-2026: one query per district and request (the coverage page asked up to 9 times)
        return \App\Support\RequestMemo::remember('coverage.'.($districtId ?: 0), fn () => ($districtId ? static::where('district_id', $districtId)->first() : null) ?? static::state());
    }

    /** 03-12-2026: the period the report opens on (fixed, config). */
    public static function defaultPeriod(): string
    {
        $p = (string) config('inspection.coverage.period_type', 'monthly');

        return array_key_exists($p, self::PERIODS) && $p !== 'custom' ? $p : 'monthly';
    }

    /** 03-12-2026: the prescribed inspection cycle (fixed, config). */
    public static function cycleKey(): string
    {
        $c = (string) config('inspection.coverage.inspection_cycle', 'quarterly');

        return array_key_exists($c, self::CYCLES) ? $c : 'quarterly';
    }

    public static function cycleName(): string
    {
        return self::CYCLES[self::cycleKey()];
    }

    public function periodLabel(): string
    {
        return self::PERIODS[$this->period_type] ?? ucfirst($this->period_type);
    }

    public function cycleLabel(): string
    {
        return self::CYCLES[$this->inspection_cycle] ?? ucfirst($this->inspection_cycle);
    }
}
