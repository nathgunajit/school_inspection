<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V14 item 1: when an officer opened a notice (14-12-2026, round 31: no acknowledgement any more). */
class NoticeRead extends Model
{
    protected $fillable = ['notice_id', 'user_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function notice() { return $this->belongsTo(Notice::class); }
    public function user() { return $this->belongsTo(User::class); }
}
