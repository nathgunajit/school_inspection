<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 08-12-2026 (user request): the Infrastructure Survey rows carry the master IDs of their district, block and
 * cluster. They come from the school matched by UDISE (the School Master decides), not from the survey's own
 * names, which are kept as written in `district` / `block` / `cluster`. Existing rows are filled here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('infra_surveys', function (Blueprint $table) {
            $table->foreignId('district_id')->nullable()->after('school_id')->constrained('districts')->nullOnDelete();
            $table->foreignId('block_id')->nullable()->after('district_id')->constrained('blocks')->nullOnDelete();
            $table->foreignId('cluster_id')->nullable()->after('block_id')->constrained('clusters')->nullOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('UPDATE infra_surveys i JOIN schools s ON s.id = i.school_id
                SET i.district_id = s.district_id, i.block_id = s.block_id, i.cluster_id = s.cluster_id');
        } else {
            foreach (['district_id', 'block_id', 'cluster_id'] as $col) {
                DB::statement("UPDATE infra_surveys SET $col = (SELECT s.$col FROM schools s WHERE s.id = infra_surveys.school_id) WHERE school_id IS NOT NULL");
            }
        }
    }

    public function down(): void
    {
        Schema::table('infra_surveys', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cluster_id');
            $table->dropConstrainedForeignId('block_id');
            $table->dropConstrainedForeignId('district_id');
        });
    }
};
