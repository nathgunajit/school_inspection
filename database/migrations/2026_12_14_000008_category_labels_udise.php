<?php

use App\Services\MasterImportService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 14-12-2026 (round 32, user request): the Category master (master_values type = category) takes the UDISE+ wording
 * of Documents/Assam_Schools_UDISE_Lat_Long.xlsx plus the class range ("1 - Primary (Class 1–5)"), sorted by the
 * UDISE number. Data only: codes and ids stay, so schools, class lists and TLM categories are untouched.
 * A missing code is left to MasterValueSeeder (same labels).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->apply(MasterImportService::CATEGORY_LABELS, true);
    }

    public function down(): void
    {
        $this->apply(MasterImportService::OLD_CATEGORY_LABELS, false);
    }

    private function apply(array $labels, bool $udiseSort): void
    {
        $number = array_flip(MasterImportService::UDISE_CATEGORY);
        $old = ['primary' => 10, 'primary_upper' => 20, 'upper_primary' => 30, 'secondary_full' => 40, 'secondary' => 50,
            'secondary_only' => 60, 'pr_to_hsec' => 70, 'upr_to_hsec' => 80, 'sec_hsec' => 90, 'higher_secondary' => 100];
        $now = now();
        foreach ($labels as $code => $label) {
            DB::table('master_values')->where('type', 'category')->where('code', $code)->update([
                'label' => $label,
                'sort' => $udiseSort ? $number[$code] * 10 : $old[$code],
                'updated_at' => $now,
            ]);
        }
    }
};
