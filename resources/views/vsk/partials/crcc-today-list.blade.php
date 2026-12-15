{{--
    11-12-2026 (user request "VSK: Today's Schools also list"): one CRCC's Today's Schools (CrccTodaySchools rows, read only):
    a status dot (To visit / Visited / Not visited), the school, "here" when the CRCC is within the radius of it, and the
    inspection of today (started / submitted). Used on the Desk's Active CRCC cards and on Clusters & CRCCs.
    $rows  the CRCC's rows (school eager loaded)
    $near  CallNearness entry of the CRCC or null ($near['school_id'])
    $insp  optional VskMonitor::inspections()['by_school'] ("crcc:school" => inspection)
    $show  rows shown before "+n more" (null: all)
    $online  optional: the CRCC is logged in now
    11-12-2026 (round 19, user request "school list row background colour: active login, near the school, inspection in
    different colours"): each row one state (Today's Schools palette, app.scss $tsl-states17): st-live at the school and
    inspecting it, st-near at the school, st-insp inspecting it (not there), st-done submitted, st-online to visit with the
    CRCC logged in, st-skip not visited, st-todo to visit (offline); The colour key: vsk.partials.tdl-legend.
    14-12-2026 (round 21, user request "Desk clean, not hassle the background"): only st-live, st-near and st-insp are
    coloured; the other rows are plain (status from the dot and the label).
    14-12-2026 (round 23, user request "Live at school, at school and inspections in different colours; no dot before the
    school name, a background colour"): four coloured states (st-done = inspected added), the dot is gone.
--}}
@php
    $insp ??= null;
    $show ??= null;
    $online = ! empty($online);
    $nearSchool = (int) ($near['school_id'] ?? 0);
    $label = ['pending' => 'To visit', 'visited' => 'Visited', 'skipped' => 'Not visited'];
    $tone = ['pending' => 'is-pending', 'visited' => 'is-visited', 'skipped' => 'is-skipped'];
    $rows = collect($rows)->filter(fn ($r) => $r->school)->values();
    $item = function ($r) use ($nearSchool, $insp, $label, $tone, $online) {
        $here = $nearSchool && $nearSchool === (int) $r->school_id;
        $i = $insp?->get($r->officer_id.':'.$r->school_id);
        $state = $i ? ($i->status === \App\Enums\InspectionStatus::Draft ? ['is-started', 'bi-pencil-square', 'Inspecting'] : ['is-done', 'bi-check2-circle', 'Inspected']) : null;

        $draft = $i && $i->status === \App\Enums\InspectionStatus::Draft;
        $st = match (true) {
            $here && $draft => 'st-live',
            $here => 'st-near',
            $draft => 'st-insp',
            (bool) $i => 'st-done', // 14-12-2026 (round 23): inspected (submitted) is coloured too
            default => '', // 14-12-2026 (round 21): only live / at school / inspecting are coloured
        };

        // 14-12-2026 (round 23): no status dot before the school name; the row background tells the state
        return '<li class="vsk-tdl-item '.$st.' '.($here ? 'is-here' : '').'">'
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
