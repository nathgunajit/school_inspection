{{-- Report (filled form), section 2: the automatic totals as four figure boxes (the blank form prints them as boxes to
     add up and write). Vars: $answers. Moved from inspections/pdf on 15-12-2026 (round 34). The .figs CSS is in inspections/pdf. --}}
@php
    use App\Questionnaire\InspectionValidator as V;
    use App\Questionnaire\QuestionnaireDefinition as QD;
    $totS = QD::totalStudents($answers); $totT = QD::totalTeachers($answers); $bd = QD::teacherBreakdown($answers); $fa = QD::withDefaults($answers);
    $absT = V::absentLimit($answers);
@endphp
<table class="figs"><tr>
    <td class="fig"><div class="lbl">Total students</div><div class="big">{{ $totS ?? '—' }}</div><div class="small">Present {{ $fa['TSI_01'] ?? '—' }} · Absent {{ $fa['TSI_02'] ?? '—' }}</div></td>
    <td class="fig hi"><div class="lbl">Total teachers</div><div class="big">{{ $totT ?? '—' }}</div><div class="small">Present {{ $fa['TSI_09'] ?? '—' }}</div></td>
    <td class="fig"><div class="lbl">Trained / Untrained</div><div class="big">{{ $bd ? $bd['trained'].' / '.$bd['untrained'] : '—' }}</div><div class="small">@if ($bd && $bd['split'])Male {{ $bd['male'] }} · Female {{ $bd['female'] }}@else of {{ $bd['sum'] ?? '—' }} counted @endif</div></td>
    <td class="fig hi {{ $absT ? 'warn' : '' }}"><div class="lbl">Absent today</div><div class="big">{{ $absT ?? '—' }}</div><div class="small">Total teachers − Present</div></td>
</tr></table>
<div style="height:2.4mm"></div>
