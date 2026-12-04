<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use Illuminate\Database\Eloquent\Model;

class MobileChangeRequest extends Model
{
    use HasEncryptedRouteKey;

    protected $fillable = ['user_id', 'old_mobile', 'new_mobile', 'status', 'reason', 'decided_by', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime'];

    protected static function booted(): void
    {
        // 04-12-2026: the bell / sidebar count of pending requests (App\Support\MobileRequestCount)
        static::saved(fn () => \App\Support\MobileRequestCount::flush());
        static::deleted(fn () => \App\Support\MobileRequestCount::flush());
    }

    public function user() { return $this->belongsTo(User::class); }
}
