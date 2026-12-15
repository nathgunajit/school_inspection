{{-- Paper form tick boxes with their labels as table cells (DomPDF keeps a cell box and its label on one line).
     Vars: $opts (value => label, or a plain list of labels), optional $on (the chosen values; null = blank form, every box
     empty), optional $vertical (one option per line; default: side by side only for short lists such as Yes / No).
     15-12-2026 (round 34): one partial for the blank form and the filled report. A chosen option prints ✔ in a blue box and a
     bold label coloured by its tone (QuestionnaireDefinition::tone). --}}
@php
    $opts = (array) $opts;
    $on = isset($on) ? array_map('strval', (array) $on) : null;
    $vertical ??= count($opts) > 3 || mb_strlen(implode('', $opts)) > 26; // 15-12-2026: Yes / No / Not Applicable, Satisfactory / Unsatisfactory on one line
    $toneCls = fn ($v) => match (\App\Questionnaire\QuestionnaireDefinition::tone($v)) { 'tone-good' => ' tg', 'tone-mid' => ' tm', 'tone-bad' => ' tb', default => '' };
    $cells = [];
    foreach ($opts as $value => $label) {
        $hit = $on !== null && in_array((string) $value, $on, true);
        $cells[] = $on === null
            ? '<td class="bxc"></td><td class="ol">'.e($label).'</td>'
            : '<td class="bxc'.($hit ? ' on' : '').'">'.($hit ? '✔' : '').'</td><td class="ol'.($hit ? ' on'.$toneCls($value) : ($on ? ' off' : '')).'">'.e($label).'</td>';
    }
@endphp
<table class="chk">
    @if ($vertical)
        @foreach ($cells as $c)<tr>{!! $c !!}</tr>@endforeach
    @else
        <tr>{!! implode('', $cells) !!}<td></td></tr>
    @endif
</table>
