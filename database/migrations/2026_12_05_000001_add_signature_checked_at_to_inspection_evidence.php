<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 05-12-2026 (user request "No Internet PDF upload after the signature with the officer matching checked, and history
 * check the matching signature as previous record"): when the officer attaches the signed no-internet declaration
 * (NET_02) they confirm they checked the signature against their earlier signed declarations; the time is kept here.
 * Nullable (older files: "not recorded"), so MySQL adds no ON UPDATE to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_evidence', function (Blueprint $table) {
            $table->timestamp('signature_checked_at')->nullable()->after('uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::table('inspection_evidence', function (Blueprint $table) {
            $table->dropColumn('signature_checked_at');
        });
    }
};
