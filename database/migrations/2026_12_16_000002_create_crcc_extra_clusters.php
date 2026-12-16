<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 16-12-2026 (round 59, user request "If need a CRCC also assign other cluster, by State Admin and District Programmer"):
 * a CRCC may hold vacant clusters of their own district as an extra charge (App\Services\CrccExtraClusters). A row is
 * ended (end_date), never deleted, like user_jurisdictions. Date columns only, so no timestamp "on update" check is needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crcc_extra_clusters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('cluster_id')->constrained('clusters')->restrictOnDelete();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('start_date');
            $t->date('end_date')->nullable(); // null = current
            $t->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['cluster_id', 'end_date']);
            $t->index(['user_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crcc_extra_clusters');
    }
};
