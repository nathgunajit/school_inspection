<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Inspection;
use App\Models\InspectionStartSetting;
use App\Models\School;
use App\Models\User;
use App\Support\InspectionVisibility;
use App\Support\SchoolSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 14-12-2026 (round 31, user request "unnecessary module of slowing the website remove"): the Inspection Schedules
 * module (New Module 2) was removed. Today's Schools still needs these helpers from its ScheduleService, moved here
 * unchanged: who is above whom, the officers one may assign to, the schools one may pick, the start point of the day
 * and the schools another officer has taken (the Inspection Rules block window, as InspectionStartGuard).
 */
class OfficerSchools
{
    public function __construct(private JurisdictionService $j) {}

    /** $actor is above $officer in the hierarchy and their jurisdiction covers the officer's posting. */
    public function isSuperior(User $actor, User $officer): bool
    {
        return $actor->id !== $officer->id
            && $actor->isActive()
            && ! $actor->level->isVsk() && ! $officer->level->isVsk() // 09-12-2026: VSK users neither assign nor are assigned
            && $actor->level->rank() < $officer->level->rank()
            && $this->j->contains($actor, $this->j->current($officer));
    }

    /** Officers the actor may assign schools to: themselves (if they inspect) and the active officers below them. */
    public function officersFor(User $actor): Collection
    {
        $below = $this->j->users($actor)
            ->where('status', UserStatus::Active)
            ->where('id', '!=', $actor->id)
            ->whereIn('level', collect(UserLevel::officerLevels())->filter(fn ($l) => ! $actor->level->isVsk() && $l->rank() > $actor->level->rank())->map->value->all())
            ->with('currentJurisdiction.state', 'currentJurisdiction.cluster', 'currentJurisdiction.block', 'currentJurisdiction.district', 'designation')
            ->orderBy('level')->orderBy('name')->get();

        return $actor->can('conduct_inspections') ? $below->prepend($actor->loadMissing('currentJurisdiction')) : $below;
    }

    /** Schools of the officer's area that may be given to them for $date, with the reason when one is taken. */
    public function candidateSchools(User $officer, Carbon $date, ?string $search = null): array
    {
        $q = $this->j->schools($officer)->where('schools.status', 'active')
            ->with('cluster:id,code,name')
            ->orderBy('name')->limit(1500);
        $get = fn ($w) => $w->get(['schools.id', 'schools.udise_code', 'schools.name', 'schools.latitude', 'schools.longitude', 'schools.cluster_id', 'schools.block_id']);
        $schools = $search ? SchoolSearch::live($q, $search, $get) : $get($q); // 26-11-2026: FULLTEXT first
        $ids = $schools->pluck('id');

        $blocked = $this->blockedSchools($officer, $date, $ids);
        $lastDone = Inspection::query()->whereIn('school_id', $ids)->where('status', InspectionStatus::Submitted)
            ->groupBy('school_id')->selectRaw('school_id, max(inspection_date) as last_date')->pluck('last_date', 'school_id');

        return $schools->map(fn (School $s) => [
            'id' => $s->id,
            'udise' => $s->udise_code,
            'name' => $s->name,
            'cluster' => $s->cluster?->label,
            'lat' => $s->latitude,
            'lng' => $s->longitude,
            'last' => isset($lastDone[$s->id]) ? Carbon::parse($lastDone[$s->id])->format('d-m-Y') : null,
            'done_month' => isset($lastDone[$s->id]) && Carbon::parse($lastDone[$s->id])->isSameMonth($date),
            'blocked' => $blocked[$s->id] ?? null,
        ])->values()->all();
    }

    /**
     * 23-11-2026 (V14): the default start point of the day and where it comes from. The office location of the
     * officer's cluster, block or district (Location Master latitude / longitude) when it is set; otherwise the centre
     * of the officer's schools with GPS; otherwise none.
     *
     * @return array{point: ?array{0: float, 1: float}, source: ?string, label: ?string}
     */
    public function startInfo(User $officer): array
    {
        $jur = $this->j->current($officer);
        $names = ['cluster' => 'Cluster', 'block' => 'Block office', 'district' => 'District office'];
        // round 58 (test report L5): 'short' names where a distance is measured from ("20.1 km from the District office")
        $short = ['cluster' => 'the cluster', 'block' => 'the Block office', 'district' => 'the District office'];
        foreach (['cluster' => [Cluster::class, $jur?->cluster_id], 'block' => [Block::class, $jur?->block_id], 'district' => [District::class, $jur?->district_id]] as $source => [$model, $id]) {
            if ($id && ($a = $model::find($id)) && $a->latitude !== null && $a->longitude !== null) {
                return ['point' => [(float) $a->latitude, (float) $a->longitude], 'source' => $source, 'label' => $names[$source].' · '.$a->label, 'short' => $short[$source]];
            }
        }
        $avg = $this->j->schools($officer)->whereNotNull('latitude')->whereNotNull('longitude')
            ->selectRaw('avg(latitude) as lat, avg(longitude) as lng')->toBase()->first();

        return $avg && $avg->lat !== null
            ? ['point' => [(float) $avg->lat, (float) $avg->lng], 'source' => 'schools', 'label' => 'centre of the schools (office location not set)', 'short' => 'the centre of the schools']
            : ['point' => null, 'source' => null, 'label' => null, 'short' => null];
    }

    /**
     * school_id => reason, for schools another officer is inspecting now or already inspected in the block window
     * of $date. 26-11-2026: the window (month / week / day / none) and whether another level blocks the same day come
     * from the State Admin's Inspection Rules (InspectionStartSetting), the same as InspectionStartGuard.
     */
    public function blockedSchools(User $officer, Carbon $date, Collection $ids, ?string $period = null): array
    {
        // 25-11-2026: only officers of the same level block a school (different levels may inspect it too)
        $others = fn (): Builder => InspectionVisibility::sameLevel(Inspection::query(), $officer)->whereIn('school_id', $ids)->where('officer_id', '!=', $officer->id)->with('officer:id,name');
        $rule = InspectionStartSetting::current();
        $period ??= (string) $rule->repeat_window;
        $out = [];
        foreach ($others()->where('status', InspectionStatus::Draft)->get() as $i) {
            $out[$i->school_id] = 'being inspected by '.($i->officer?->name ?? 'another officer').'.';
        }
        if ($window = InspectionStartSetting::windowFor($period, $date)) {
            $done = $others()->whereIn('status', [InspectionStatus::Submitted, InspectionStatus::Unlocked])
                ->whereBetween('inspection_date', [$window[0]->toDateString(), $window[1]->toDateString()])->get();
            foreach ($done as $i) {
                $out[$i->school_id] ??= 'already inspected by '.($i->officer?->name ?? 'another officer').' on '.$i->inspection_date->format('d-m-Y').($period === 'day' ? '' : ' '.InspectionStartSetting::labelFor($period)).'.';
            }
        }
        if (! $rule->cross_level) {
            $level = Inspection::query()->whereIn('school_id', $ids)->where('officer_id', '!=', $officer->id)
                ->where('officer_level', '!=', $officer->level->value)->where('status', '!=', InspectionStatus::Cancelled)
                ->where('inspection_date', $date->toDateString())->with('officer:id,name')->get();
            foreach ($level as $i) {
                $out[$i->school_id] ??= 'inspected by '.($i->officer?->name ?? 'an officer of another level').' (another level) on this day.';
            }
        }

        return $out;
    }
}
