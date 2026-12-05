<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 05-12-2026 (user request "Map View load time"): the Map View's LAC filter lists the LACs of the area's active schools
 * (MapDataService::acs(), DISTINCT ac_id, district_id over 44,197 schools, about 0.4 s). This index answers it from the
 * index alone. Only adds an index (no data change); skipped when it exists. Product Details/DB_INDEXING.md.
 */
return new class extends Migration
{
    private const NAME = 'schools_status_deleted_ac_idx';

    public function up(): void
    {
        if (! Schema::hasIndex('schools', self::NAME)) {
            Schema::table('schools', fn (Blueprint $t) => $t->index(['status', 'deleted_at', 'ac_id', 'district_id'], self::NAME));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('schools', self::NAME)) {
            Schema::table('schools', fn (Blueprint $t) => $t->dropIndex(self::NAME));
        }
    }
};
