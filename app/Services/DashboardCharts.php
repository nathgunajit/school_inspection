<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * 03-12-2026: the State Admin dashboard graphs, for this month (the 1st to today), over everything the viewer may see
 * (JurisdictionService / the Coverage Report rules):
 *  - coverage: districts by Coverage % (the Coverage Report's own figures, CoverageReportService::areas())
 *  - days: submitted inspections per day of the month
 *  - levels: submitted inspections by the officer's level (State, District, Block, Cluster)
 *  - bands: rated inspections by rating band (only when ratings are shown, config inspection.rating.display)
 * Five queries in all; nothing per row.
 */
class DashboardCharts
{
    public const LEVELS = ['state' => 'State', 'district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'];

    public function __construct(private JurisdictionService $j, private CoverageReportService $coverage) {}

    public function for(User $user): array
    {
        $from = today()->startOfMonth();
        $to = today();

        // coverage by district, the same numbers as the Coverage Report opens on (this month, the whole area)
        $f = $this->coverage->defaultFilters($user);
        $districts = $this->coverage->areas($user, $f, 'district');

        // one grouped query: submitted (or unlocked) inspections this month by level and day
        $rows = $this->j->inspections($user)->toBase()
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereBetween('inspections.inspection_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('inspections.officer_level as lv, inspections.inspection_date as d, count(*) as n')
            ->groupBy('inspections.officer_level', 'inspections.inspection_date')->get();

        $levels = array_fill_keys(array_keys(self::LEVELS), 0);
        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $days[$d->toDateString()] = 0;
        }
        foreach ($rows as $r) {
            $lv = $r->lv === 'state_admin' ? 'state' : (string) $r->lv; // the State Admin counts with the State officers
            if (isset($levels[$lv])) {
                $levels[$lv] += (int) $r->n;
            }
            $day = substr((string) $r->d, 0, 10);
            if (isset($days[$day])) {
                $days[$day] += (int) $r->n;
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'coverage' => $districts,
            'coverage_total' => $this->coverage->summary($user, $f),
            'days' => collect($days)->map(fn ($n, $d) => ['date' => Carbon::parse($d), 'value' => $n])->values()->all(),
            'levels' => $levels,
            'total' => array_sum($levels),
            'bands' => config('inspection.rating.display') ? $this->bands($user, $from, $to) : null,
        ];
    }

    /** Rated, submitted inspections this month per band of the active scheme (best first, zeros kept), with the average. */
    private function bands(User $user, Carbon $from, Carbon $to): array
    {
        $base = $this->j->inspections($user)->toBase()
            ->join('inspection_ratings as ir', 'ir.inspection_id', '=', 'inspections.id')
            ->where('inspections.status', InspectionStatus::Submitted->value)
            ->whereNotNull('ir.score_percent')
            ->whereBetween('inspections.inspection_date', [$from->toDateString(), $to->toDateString()]);
        $byBand = (clone $base)->selectRaw('ir.band, ir.color, count(*) as n, sum(ir.score_percent) as total')->groupBy('ir.band', 'ir.color')->get();

        $scheme = \App\Models\RatingScheme::where('is_active', true)->value('bands');
        $scheme = is_string($scheme) ? json_decode($scheme, true) : ($scheme ?: \App\Rating\DefaultScheme::BANDS);
        usort($scheme, fn ($a, $b) => $b['min'] <=> $a['min']);
        $bands = collect($scheme)->map(fn ($b) => ['label' => $b['label'], 'color' => $b['color'], 'count' => (int) $byBand->where('band', $b['label'])->sum('n')]);
        foreach ($byBand->whereNotIn('band', $bands->pluck('label')) as $extra) { // a band of an older scheme version
            $bands->push(['label' => $extra->band, 'color' => $extra->color, 'count' => (int) $extra->n]);
        }
        $rated = (int) $byBand->sum('n');

        return [
            'rated' => $rated,
            'avg' => $rated ? round((float) $byBand->sum('total') / $rated, 1) : null,
            'list' => $bands->values()->all(),
        ];
    }
}
