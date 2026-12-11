<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 10-12-2026: a CRCC's last shared GPS position (PositionController, every 2 minutes while signed in). One row per user,
 * overwritten; never a history. Used only to tell a VSK user that the CRCC is near a school (App\Support\CallNearness):
 * the VSK sees the distance, never the coordinates.
 */
class UserPosition extends Model
{
    /** A position older than this is not used. */
    public const FRESH_MINUTES = 10;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $fillable = ['user_id', 'lat', 'lng', 'accuracy', 'located_at'];

    protected $casts = ['lat' => 'float', 'lng' => 'float', 'accuracy' => 'integer', 'located_at' => 'datetime'];
}
