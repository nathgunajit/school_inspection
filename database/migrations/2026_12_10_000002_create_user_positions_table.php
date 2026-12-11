<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (user request "VSK: CRCC online and within 100 m → highlight the call button"): the last GPS position a
 * CRCC's phone shared while signed in (every 2 minutes, App\Http\Controllers\PositionController). One row per user,
 * overwritten (no history), deleted at sign-out. located_at is nullable (no MySQL "on update").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_positions', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->decimal('lat', 10, 7);
            $t->decimal('lng', 10, 7);
            $t->unsignedSmallInteger('accuracy')->nullable();
            $t->dateTime('located_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_positions');
    }
};
