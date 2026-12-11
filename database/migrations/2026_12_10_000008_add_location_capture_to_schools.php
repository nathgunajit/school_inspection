<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (round 6, user request "CRCC: the school's lat / long also captured internally"): where a school's
 * location came from. 'master' = the School Master (Excel / admin form), 'captured' = a CRCC's GPS at the school when
 * they started an inspection of a school without a location (App\Support\SchoolLocationCapture), with who and when.
 * Nullable, a dateTime (no MySQL "on update").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $t) {
            $t->string('location_source', 10)->nullable()->after('longitude');
            $t->foreignId('location_captured_by')->nullable()->after('location_source')->constrained('users')->nullOnDelete();
            $t->dateTime('location_captured_at')->nullable()->after('location_captured_by');
        });
        DB::table('schools')->whereNotNull('latitude')->whereNotNull('longitude')->update(['location_source' => 'master']);
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $t) {
            $t->dropConstrainedForeignId('location_captured_by');
            $t->dropColumn(['location_source', 'location_captured_at']);
        });
    }
};
