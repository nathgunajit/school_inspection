{{--
    15-12-2026 (round 34, user request "Blank Inspection Form PDF: fix the design, display according to the question list" +
    "the School Inspection Report in the same design, like the inspection form"): one section (step) of the paper form, blank
    or filled, shared by inspections/blank-form and inspections/pdf so both follow QuestionnaireDefinition the same way.
    Numbering: the section is the step's display number (steps()[$n]['no']), its questions {no}.1, {no}.2 … in the order of the
    question list; hidden questions (no longer asked) are left out; group headings (QD::GROUPS) and, on the blank form, the
    calculated boxes (QD::CALC_BOXES) sit at their place. A heading is kept on the page of its first row (.keep).
    Vars: $n, $meta (steps()[$n]), optional $answers / $remarks / $inspection (filled; null = blank), $school, optional
    $photoLabels (blank, last step), $newpage, $count (text on the right of the heading). Section 2 of the report starts with
    the four figure boxes (partials/form/figures).
--}}
@php
    use App\Models\InspectionAbsentTeacher as AT;
    use App\Models\InspectionClassroomObservation as CO;
    use App\Questionnaire\QuestionnaireDefinition as QD;
    $answers ??= null;
    $remarks ??= [];
    $filled = $answers !== null;
    $no = $meta['no'];
    $note = QD::PAPER_INTROS[$n] ?? QD::STEP_INTROS[$n] ?? '';
    $breakdown = array_merge(QD::TEACHER_BREAKDOWN_CODES, QD::TOTALS_ONLY_CODES);
    $qs = collect(QD::questions()[$n] ?? [])
        // the report of an older inspection keeps the V10 totals it was filled with (TSI_14 / TSI_15)
        ->filter(fn ($q) => $filled && $n === 2 && in_array($q['code'], $breakdown, true)
            ? in_array($q['code'], QD::shownBreakdownCodes($answers), true) : empty($q['hidden']))
        ->values();
    $cols = '<tr class="cols"><td class="no"></td><td class="q"></td><td class="a"></td></tr>';
    $tlmCol = \App\Models\TlmItem::asked();
    $absentRows = 10; // blank form: one page with the heading
    $classRows = 7;
    $absents = $filled ? $inspection->absentTeachers : collect();
    $classes = $filled ? $inspection->classroomObservations : collect();
    $keepTable = ! $filled || ($n === 3 ? $absents->count() <= 8 : $classes->count() <= 5);
    $isLast = $n === array_key_last(QD::steps());
@endphp
<div class="keep {{ ! empty($newpage) ? 'newpage' : '' }}">
<table class="h"><tr><td class="n">{{ $no }}</td><td class="t">{{ $meta['title'] }}</td><td class="c">{{ $count ?? '' }}</td></tr></table><div class="h-rule"></div>
@if ($note && ! $filled)<div class="fnote">{{ $note }}</div>@endif
@if ($filled && $n === 2)
    @include('inspections.partials.form.figures')
@endif
@if ($isLast && ! $filled && ! empty($photoLabels))
    @include('inspections.partials.form.opts', ['opts' => $photoLabels, 'vertical' => true])
@endif

@if ($n === 3)
    @if (! $keepTable)</div>@endif
    @if ($filled && $absents->isEmpty())
        <div class="fempty">{{ \App\Questionnaire\InspectionValidator::allTeachersPresent($answers) || \App\Questionnaire\InspectionValidator::absentLimit($answers) === 0 ? 'All teachers present (no absent teacher).' : 'No absent teachers recorded.' }}</div>
    @else
        {{-- one tick column per teacher type, so every row is one line --}}
        @php $tick = fn ($on) => '<table class="chk ctr"><tr><td class="bxc'.($on ? ' on' : '').'">'.($on ? '✔' : '').'</td></tr></table>'; @endphp
        <table class="ft abs {{ $filled ? '' : 'blank' }}">
            <thead><tr><th class="c" style="width:6%" rowspan="2">Sl.</th><th style="width:27%" rowspan="2">Name of the teacher</th><th class="c" colspan="3" style="width:27%">Type (tick one)</th>
                <th style="width:{{ $filled ? 18 : 14 }}%" rowspan="2">Reason {{ $filled ? 'for absence' : '(code)' }}</th><th style="width:{{ $filled ? 22 : 26 }}%" rowspan="2">Remarks</th></tr>
                <tr>@foreach (AT::TYPES as $tk => $tl)<th class="c sub" style="width:9%">{{ str_replace(' Teacher', '', $tl) }}</th>@endforeach</tr></thead>
            <tbody>
            @if ($filled)
                @foreach ($absents as $i => $t)
                    <tr><td class="sl">{{ $i + 1 }}</td><td><b>{{ $t->teacher_name }}</b><div class="small">{{ $t->typeLabel() }}</div></td>
                        @foreach (AT::TYPES as $tk => $tl)<td class="c">{!! $tick($t->teacher_type === $tk) !!}</td>@endforeach
                        <td>@if ($t->reason)<b>{{ $t->reason }}</b> · @endif{{ $t->reasonLabel() }}</td><td>{{ $t->remarks ?: '—' }}</td></tr>
                @endforeach
            @else
                @for ($r = 1; $r <= $absentRows; $r++)
                    <tr><td class="sl">{{ $r }}</td><td></td>@foreach (AT::TYPES as $tk => $tl)<td class="c">{!! $tick(false) !!}</td>@endforeach<td></td><td></td></tr>
                @endfor
            @endif
            </tbody>
        </table>
        @unless ($filled)
            <div class="legend"><b>Reason codes:</b>
                @foreach (AT::REASONS as $code => $label)<b>{{ $code }}</b> {{ trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $label)) }}@if (! $loop->last) · @endif @endforeach</div>
        @endunless
    @endif
    @if ($keepTable)</div>@endif
@elseif ($n === 4)
    @if (! $keepTable)</div>@endif
    @if ($filled && $classes->isEmpty())
        <div class="fempty">No classroom records.</div>
    @else
        @php $span = $tlmCol ? 6 : 5; @endphp
        <table class="ft cls {{ $filled ? '' : 'blank' }}">
            <thead><tr><th class="c" style="width:6%">Sl.</th><th style="width:{{ $tlmCol ? 19 : 25 }}%">Name of the teacher</th><th class="c" style="width:10%">Class</th><th style="width:{{ $tlmCol ? 15 : 21 }}%">Subject</th>
                <th style="width:{{ $tlmCol ? 13 : 16 }}%">Use of TLM / ECCE<br><small>(Class 1–5 only)</small></th>@if ($tlmCol)<th style="width:17%">TLM items used</th>@endif<th style="width:{{ $tlmCol ? 20 : 22 }}%">Participation</th></tr></thead>
            <tbody>
            @if ($filled)
                @foreach ($classes as $i => $c)
                    @php $groups = $tlmCol ? $c->tlmGroups() : []; $na = ! $c->tlm_used && ! CO::tlmAllowed($c->class); @endphp
                    <tr><td class="sl" rowspan="2">{{ $i + 1 }}</td><td><b>{{ $c->teacher_name }}</b></td><td class="c"><b>{{ CO::CLASSES[$c->class] ?? $c->class }}</b></td><td>{{ $c->subject }}</td>
                        <td>@if ($na)<span class="napp">N/A</span>@else @include('inspections.partials.form.opts', ['opts' => ['yes' => 'Yes', 'no' => 'No'], 'on' => [$c->tlm_used ? 'yes' : 'no'], 'vertical' => true])@endif</td>
                        @if ($tlmCol)<td>@forelse ($groups as $g)<div class="small"><b>{{ $g['short'] }}:</b> {{ implode(', ', $g['items']) }}</div>@empty — @endforelse</td>@endif
                        <td>@include('inspections.partials.form.opts', ['opts' => CO::PARTICIPATION, 'on' => [$c->participation], 'vertical' => true])</td></tr>
                    <tr class="rm"><td colspan="{{ $span }}"><b>Remarks:</b> {{ $c->remarks ?: '—' }}</td></tr>
                @endforeach
            @else
                @for ($r = 1; $r <= $classRows; $r++)
                    <tr><td class="sl" rowspan="2">{{ $r }}</td><td></td><td></td><td></td>
                        <td>@include('inspections.partials.form.opts', ['opts' => ['Yes', 'No'], 'vertical' => false])</td>
                        @if ($tlmCol)<td><div class="wl">FLN:</div><div class="wl ecce">ECCE:</div></td>@endif
                        <td>@include('inspections.partials.form.opts', ['opts' => CO::PARTICIPATION, 'vertical' => true])</td></tr>
                    <tr class="rm"><td colspan="{{ $span }}"><b>Remarks:</b></td></tr>
                @endfor
            @endif
            </tbody>
        </table>
        {{-- 05-12-2026 (user request): the classes of the school's category --}}
        @unless ($filled)<div class="legend"><b>Classes:</b> {{ implode(', ', array_keys(CO::classesFor($school))) }}@if ($tlmCol) · FLN and ECCE TLM item names are listed in the app (step {{ $no }}, “Which TLM was used?”).@endif</div>@endunless
    @endif
    @if ($keepTable)</div>@endif
@elseif ($qs->isEmpty())
    </div>
@else
    {{-- the heading stays with the first question (and its group heading); the rest follow in a second table --}}
    <table class="fq">{!! $cols !!}
    @foreach ($qs as $i => $q)
        @if ($i === 1)</table></div><table class="fq">{!! $cols !!}@endif
        @php $lead = isset(QD::GROUPS[$q['code']]) || (! $filled && QD::calcBoxes('before', $q['code'])); @endphp
        {{-- a group heading (and a box placed before the question) is kept on the page of its first question: one nested block --}}
        @if ($lead)<tr class="blk"><td colspan="3"><table class="fq">{!! $cols !!}@endif
        @if (isset(QD::GROUPS[$q['code']]))<tr class="grp"><td colspan="3">{{ QD::GROUPS[$q['code']][0] }}</td></tr>@endif
        @unless ($filled)@foreach (QD::calcBoxes('before', $q['code']) as $cb)@include('inspections.partials.form.calc', ['cb' => $cb])@endforeach @endunless
        @include('inspections.partials.form.question', ['q' => $q, 'no' => $no.'.'.($i + 1)])
        @if ($lead)</table></td></tr>@endif
        @unless ($filled)@foreach (QD::calcBoxes('after', $q['code']) as $cb)@include('inspections.partials.form.calc', ['cb' => $cb])@endforeach @endunless
    @endforeach
    </table>
    @if ($qs->count() === 1)</div>@endif
@endif

@if ($n === 6)
    {{-- Suggestions (asked with School Governance) --}}
    <div class="keep">
    <table class="fq" style="margin-top:2.4mm">{!! $cols !!}<tr class="grp"><td colspan="3">Suggestions{{ $filled ? '' : ' (optional, up to '.config('inspection.max_suggestions').')' }}</td></tr></table>
    @if ($filled)
        @php $sug = $inspection->remarks->where('type', 'suggestion')->values(); @endphp
        @if ($sug->isNotEmpty())
            <table class="ft"><thead><tr><th class="c" style="width:7%">Sl.</th><th style="width:93%">Suggestion</th></tr></thead>
                @foreach ($sug as $i => $sg)<tr><td class="sl">{{ $i + 1 }}</td><td>{{ $sg->body }}</td></tr>@endforeach
            </table>
        @else
            <div class="fempty">No suggestions recorded.</div>
        @endif
    @else
        @for ($k = 1; $k <= config('inspection.max_suggestions'); $k++)<div class="txt"></div>@endfor
    @endif
    </div>
@endif
