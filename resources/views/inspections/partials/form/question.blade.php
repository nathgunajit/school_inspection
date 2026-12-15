{{-- Paper form: one question row (No. / Question / Answer), blank or filled.
     Vars: $q (QuestionnaireDefinition question), $no ("2.3"), optional $answers (code => value; null = blank form), $remarks.
     15-12-2026 (round 34): shared by the blank form and the report (was partials/blank-question). Filled: the chosen boxes are
     ticked, numbers sit in their box, text on its line, the remark under it. A question whose show_if / enable_if is not met
     is still printed (same numbering as the form), muted, with "Not applicable". --}}
@php
    use App\Questionnaire\InspectionValidator as V;
    use App\Questionnaire\QuestionnaireDefinition as QD;
    $optLabels = fn ($q, $vals) => implode(' / ', array_map(fn ($v) => $q['options'][$v] ?? ucfirst($v), (array) $vals));
    $filled = isset($answers);
    $val = $filled ? ($answers[$q['code']] ?? null) : null;
    $has = $val !== null && $val !== '' && $val !== [];
    $applies = ! $filled || (V::visible($q, $answers) && V::enabled($q, $answers));
    $remark = $filled ? trim((string) ($remarks[$q['code']] ?? '')) : '';
    $choice = in_array($q['type'], ['radio', 'select', 'multi'], true);
@endphp
<tr class="qr {{ $applies ? '' : 'na' }}">
    <td class="no">{{ $no }}</td>
    <td class="q">{{ $q['label'] }}@if (! $filled && ! empty($q['required'])) <span class="req">*</span>@endif
        @if ($cond = $q['show_if'] ?? $q['enable_if'] ?? null)
            @php $cq = QD::find($cond[0]); @endphp
            <div class="cond">→ Answer only if “{{ $cq['label'] ?? $cond[0] }}” is {{ $cq ? $optLabels($cq, $cond[1]) : implode(' / ', $cond[1]) }}</div>
        @endif
        @if (! $filled && ! empty($q['hint']))<div class="hint">{{ $q['hint'] }}</div>@endif</td>
    <td class="a">
        @if (! $applies && ! $has)
            <span class="napp">Not applicable</span>
        @elseif ($choice)
            @include('inspections.partials.form.opts', ['opts' => $q['options'], 'on' => $filled ? (array) $val : null, 'vertical' => null])
            @if ($q['type'] === 'multi' && ! $filled && count($q['options']) > 1)<div class="multi">Tick all that apply</div>@endif
            @if ($filled && ! $has)<div class="nans">Not answered</div>@endif
            @if ($remark !== '')<div class="rmk-v">Remarks: {{ $remark }}</div>
            @elseif (! $filled && ! empty($q['remarks_if']))<div class="rmk">Remarks ({{ ! empty($q['remarks_optional']) ? 'optional, ' : '' }}if {{ $optLabels($q, $q['remarks_if']) }}):<div class="txt"></div></div>@endif
        @elseif ($q['type'] === 'number')
            <table class="nb"><tr><td class="nbx">{{ $filled ? (QD::withDefaults($answers)[$q['code']] ?? '') : '' }}</td></tr></table>
        @elseif ($filled)
            <div class="txtv">{{ $has ? (is_array($val) ? implode(', ', $val) : $val) : '—' }}</div>
            @if ($remark !== '')<div class="rmk-v">Remarks: {{ $remark }}</div>@endif
        @else
            <div class="txt"></div><div class="txt"></div>
        @endif
    </td>
</tr>
