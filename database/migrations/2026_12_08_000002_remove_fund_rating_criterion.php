<?php

use App\Services\RatingService;
use Illuminate\Database\Migrations\Migration;

/**
 * 08-12-2026 (user request "Fund Details hide in the Inspection Form and remove"): the active rating scheme loses its
 * "Fund utilisation" criterion through a NEW scheme version (a scheme is never changed in place; ratings already
 * calculated keep their version). Nothing happens on a fresh database: version 1 is then made from DefaultScheme,
 * which no longer lists the criterion. Not reversible: an older version can be made active again from the data.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(RatingService::class)->withoutCriteria(['fund_utilisation']);
    }

    public function down(): void
    {
        // the new version is kept (ratings may already point at it)
    }
};
