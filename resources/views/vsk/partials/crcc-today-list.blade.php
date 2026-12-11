{{--
    11-12-2026 (user request "VSK: Today's Schools also list"): one CRCC's Today's Schools (CrccTodaySchools rows, read only):
    a status dot (To visit / Visited / Not visited), the school, "here" when the CRCC is within the radius of it, and the
    inspection of today (started / submitted). Used on the Desk's Active CRCC cards and on Clusters & CRCCs.
    $rows  the CRCC's rows (school eager loaded)
    $near  CallNearness entry of the CRCC or null ($near['school_id'])
    $insp  optional VskMonitor::inspections()['by_school'] ("crcc:school" => inspection)
    $show  rows shown before "+n more" (null: all)
--}}
@php
    $insp ??= null;
    $show ??= null;
    $nearSchool = (int) ($near['school_id'] ?? 0);
    $label = ['pending' => 'To visit', 'visited' => 'Visited', 'skipped' => 'Not visited'];
    $tone = ['pending' => 'is-pending', 'visited' => 'is-visited', 'skipped' => 'is-skipped'];
    $rows = collect($rows)->filter(fn ($r) => $r->school)->values();
    $item = function ($r) use ($nearSchool, $insp, $label, $tone) {
        $here = $nearSchool && $nearSchool === (int) $r->school_id;
        $i = $insp?->get($r->officer_id.':'.$r->school_id);
        $state = $i ? ($i->status === \App\Enums\InspectionStatus::Draft ? ['is-started', 'bi-pencil-square', 'Inspecting'] : ['is-done', 'bi-check2-circle', 'Inspected']) : null;

        return '<li class="vsk-tdl-item '.($here ? 'is-here' : '').'">'
            .'<span class="ts-dot '.($tone[$r->status] ?? '').'" title="'.e($label[$r->status] ?? ucfirst($r->status)).'" aria-hidden="true"></span>'
            .'<span class="vsk-tdl-name text-truncate" title="'.e($r->school->name.' · '.$r->school->udise_code).'">'.e($r->school->name).'</span>'
            .($here ? '<span class="vsk-tdl-here"><i class="bi bi-geo-alt-fill"></i>Here</span>' : '')
            .($state ? '<span class="vsk-tdl-insp '.$state[0].'" title="'.$state[2].'"><i class="bi '.$state[1].'"></i></span>'
                : '<span class="vsk-tdl-st">'.e($label[$r->status] ?? ucfirst($r->status)).'</span>')
            .'</li>';
    };
    $first = $show ? $rows->take($show) : $rows;
    $rest = $show ? $rows->slice($show) : collect();
@endphp
@if ($rows->isNotEmpty())
    <ul class="vsk-today-list">{!! $first->map($item)->implode('') !!}</ul>
    @if ($rest->isNotEmpty())
        <details class="vsk-today-more">
            <summary>+{{ $rest->count() }} more</summary>
            <ul class="vsk-today-list">{!! $rest->map($item)->implode('') !!}</ul>
        </details>
    @endif
@endif
