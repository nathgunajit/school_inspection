{{--
    10-12-2026 (user request "VSK: video call on one side, a query form on the other during the inspection on the video
    call"; choice: a fixed question checklist): App\Verification\CallChecklist, Yes / No / N/A with a short remark per
    question, saved with the call (VskCallController::checklist). Autosaved by the Call room's script on change; the Save
    button works without it. Expects $call.
    11-12-2026 (round 14): each question a wizard-style row. 14-12-2026 (round 22): question cards, a progress bar, the
    remark off until its Remark button is pressed (hidden and disabled, so not sent); a saved remark starts open.
    14-12-2026 (round 33, user request "VSK user: Ask the CRCC form more attractive design and creative"; choice: colour
    cards + progress ring): a progress ring with the count in the head, "All Yes" (fills the unanswered questions) and
    "Next" (goes to the next unanswered one); each card takes the colour of its answer (is-a-yes / is-a-no / is-a-na: green,
    red, grey edge and tint), a large icon chip and big pill answers. The field names (cl[CQ_xx][a|r]), the autosave and
    the codes are unchanged.
    15-12-2026 (round 34, user request "more relevant questions for the video call: classroom, subject lesson, academic,
    classroom activity, TLM used"): the questions in groups (CallChecklist::grouped()), each with a heading and its own
    "n / m" count (kept live by the room script, [data-cl-group]).
--}}
@php
    $CL = \App\Verification\CallChecklist::class;
    $saved = $CL::clean($call->checklist ?? []);
    $tone = fn ($v) => \App\Questionnaire\QuestionnaireDefinition::tone($v);
    $total = count($CL::QUESTIONS);
    $answered = count(array_filter(array_column($saved, 'a')));
    $circ = 2 * M_PI * 20; // ring radius 20 in a 48 × 48 box
    $n = 0;
@endphp
<form method="POST" action="{{ route('vsk-calls.checklist', $call) }}" class="call-cl is-r33" data-call-checklist>
    @csrf @method('PATCH')
    <div class="call-cl-head">
        <div class="call-cl-ring" role="img" aria-label="{{ $answered }} of {{ $total }} answered" data-cl-ring data-circ="{{ round($circ, 2) }}">
            <svg viewBox="0 0 48 48" aria-hidden="true">
                <circle cx="24" cy="24" r="20" class="trk" />
                <circle cx="24" cy="24" r="20" class="val" data-cl-ring-val stroke-dasharray="{{ round($circ, 2) }}"
                        stroke-dashoffset="{{ round($circ * (1 - $answered / max(1, $total)), 2) }}" />
            </svg>
            <span class="call-cl-ring-n" aria-live="polite"><b data-cl-count>{{ $answered }}</b><small>/<span data-cl-total>{{ $total }}</span></small></span>
        </div>
        <div class="min-w-0 flex-grow-1">
            <h3>Ask the CRCC</h3>
            <div class="text-xs text-secondary">Tap an answer while you talk; it is saved with the call.</div>
        </div>
        <div class="call-cl-tools">
            <button type="button" class="call-cl-tool is-yes" data-cl-all-yes title="Answer every question not answered yet with Yes"><i class="bi bi-check2-all"></i><span>All Yes</span></button>
            <button type="button" class="call-cl-tool" data-cl-next title="Go to the next question not answered yet"><i class="bi bi-arrow-down-circle"></i><span>Next</span></button>
        </div>
    </div>
    <div class="call-cl-list">
        @foreach ($CL::grouped() as $gk => [$gTitle, $gIcon, $gQs])
            @php $gDone = count(array_filter(array_intersect_key($saved, $gQs), fn ($r) => $r['a'])); @endphp
            <div class="call-cl-group" data-cl-group="{{ $gk }}" id="clg-{{ $gk }}">
                <span class="call-cl-group-ico" aria-hidden="true"><i class="bi {{ $gIcon }}"></i></span>
                <h4>{{ $gTitle }}</h4>
                <span class="call-cl-group-n {{ $gDone === count($gQs) ? 'is-full' : '' }}" data-cl-group-n><b>{{ $gDone }}</b>/{{ count($gQs) }}</span>
            </div>
        @foreach ($gQs as $code => [$q, $qi])
            @php $row = $saved[$code] ?? ['a' => null, 'r' => '']; $id = 'cl-'.strtolower($code); $n++; $hasR = $row['r'] !== ''; @endphp
            <div data-cl-in="{{ $gk }}" class="q-block call-cl-item is-r33 {{ $row['a'] ? 'is-answered is-a-'.$row['a'] : '' }}" data-cl-item id="{{ $id }}">
                <div class="call-cl-q">
                    <span class="call-cl-qi" aria-hidden="true"><i class="bi {{ $qi }}"></i><span class="call-cl-qn">{{ $n }}</span></span>
                    <span class="q-text">{{ $q }}</span>
                    <button type="button" class="call-cl-rbtn {{ $hasR ? 'is-on' : '' }}" data-cl-remark-toggle aria-controls="{{ $id }}-rbox" aria-expanded="{{ $hasR ? 'true' : 'false' }}" title="{{ $hasR ? 'Remove the remark' : 'Add a remark' }}"><i class="bi bi-pencil-square"></i><span>Remark</span></button>
                </div>
                <div class="choice-group seg call-cl-ans" role="radiogroup" aria-label="{{ $q }}">
                    @foreach ($CL::ANSWERS as $av => $al)
                        <input type="radio" name="cl[{{ $code }}][a]" id="{{ $id }}-{{ $av }}" value="{{ $av }}" @checked($row['a'] === $av)>
                        <label for="{{ $id }}-{{ $av }}" class="{{ $tone($av) }}"><i class="bi {{ ['yes' => 'bi-hand-thumbs-up', 'no' => 'bi-hand-thumbs-down', 'na' => 'bi-dash-circle'][$av] ?? 'bi-circle' }}" aria-hidden="true"></i>{{ $al }}</label>
                    @endforeach
                </div>
                <div class="q-extra call-cl-extra" id="{{ $id }}-rbox" @unless ($hasR) hidden @endunless>
                    <label class="visually-hidden" for="{{ $id }}-r">Remark: {{ $q }}</label>
                    <input id="{{ $id }}-r" name="cl[{{ $code }}][r]" value="{{ $row['r'] }}" maxlength="{{ $CL::REMARK_MAX }}" class="form-control form-control-sm call-cl-remark" placeholder="Remark" @unless ($hasR) disabled @endunless>
                </div>
            </div>
        @endforeach
        @endforeach
    </div>
    <div class="call-cl-foot">
        <span class="text-xs text-secondary" data-cl-status>@if ($call->checklist_at)<i class="bi bi-cloud-check"></i> Saved {{ $call->checklist_at->format('h:i A') }}@endif</span>
        <button class="btn btn-sm btn-primary ms-auto"><i class="bi bi-save"></i>Save</button>
    </div>
</form>
