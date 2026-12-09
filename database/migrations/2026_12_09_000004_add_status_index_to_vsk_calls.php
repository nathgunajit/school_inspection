<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026, load: open calls by time (vsk-calls:remind every five minutes, the VSK Desk's upcoming calls) read
 * vsk_calls by status and scheduled_at; the two existing indexes start with the user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', fn (Blueprint $t) => $t->index(['status', 'scheduled_at'], 'vsk_calls_status_scheduled_at_index'));
    }

    public function down(): void
    {
        Schema::table('vsk_calls', fn (Blueprint $t) => $t->dropIndex('vsk_calls_status_scheduled_at_index'));
    }
};
