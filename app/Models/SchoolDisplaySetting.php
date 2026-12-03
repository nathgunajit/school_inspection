<?php

namespace App\Models;

use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Model;

/**
 * 03-12-2026: School Display Settings (Admin Settings, State Admin, one row for the whole state).
 * radius_check: a school opens on Find School ("+ New inspection") and an inspection starts only within radius_m of
 * the school (App\Support\StartRadius). Set on Admin Settings → Inspection Rules. 03-12-2026: radius_m is also the
 * distance a visit must be made within to count in the Coverage Report (the separate Coverage Settings were removed).
 */
class SchoolDisplaySetting extends Model
{
    public const MIN_RADIUS = 50;
    public const MAX_RADIUS = 5000;

    protected $fillable = ['radius_check', 'radius_m', 'updated_by'];

    protected $casts = ['radius_check' => 'boolean', 'radius_m' => 'integer'];

    protected static function booted(): void
    {
        static::saved(fn () => RequestMemo::forget('school-display'));
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The setting row (created with the defaults when missing), once per request. */
    public static function current(): self
    {
        return RequestMemo::remember('school-display', fn () => static::query()->first()
            ?? static::create(['radius_check' => true, 'radius_m' => 500]));
    }

    /** The rule as a plain sentence (page summary and success message). */
    public function sentence(): string
    {
        return $this->radius_check
            ? 'A school opens on "+ New inspection" and an inspection starts only within '.\App\Support\StartRadius::fmt($this->radius_m).' of the school (Today\'s Schools open from the Today\'s Schools page; an own draft reopens from anywhere).'
            : 'Officers may open any school of their area and start an inspection from anywhere (no distance check).';
    }
}
