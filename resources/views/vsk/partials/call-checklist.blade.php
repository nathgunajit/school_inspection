{{--
    10-12-2026 (user request "VSK: video call on one side, a query form on the other during the inspection on the video
    call"; choice: a fixed question checklist): App\Verification\CallChecklist, Yes / No / N/A with a short remark per
    question, saved with the call (VskCallController::checklist). Autosaved by the Call room's script on change; the Save
    button works without it. Expects $call.
--}}
@php
    $CL = \App\Verification\CallChecklist::class;
    $saved = $CL::clean($call->checklist ?? []);
    $tone = ['yes' => 'ok', 'no' => 'bad', 'na' => 'na'];
    $icon = ['yes' => 'bi-check-lg', 'no' => 'bi-x-lg', 'na' => 'bi-dash-lg'];
@endphp
<form method="POST" action="{{ route('vsk-calls.checklist', $call) }}" class="call-cl" data-call-checklist>
    @csrf @method('PATCH')
    <div class="call-cl-head">
        <span class="call-cl-ico"><i class="bi bi-ui-checks"></i></span>
        <div class="min-w-0 flex-grow-1">
            <h3>Ask the CRCC</h3>
            <div class="text-xs text-secondary">Tap an answer while you talk; it is saved with the call.</div>
        </div>
        <div class="call-cl-progress" aria-live="polite">
            <b data-cl-count>{{ count(array_filter(array_column($saved, 'a'))) }}</b>/{{ count($CL::QUESTIONS) }}
        </div>
    </div>
    <ol class="call-cl-list">
        @foreach ($CL::QUESTIONS as $code => [$q, $qi])
            @php $row = $saved[$code] ?? ['a' => null, 'r' => '']; $id = 'cl-'.strtolower($code); @endphp
            <li class="call-cl-item {{ $row['a'] ? 'is-'.$tone[$row['a']] : '' }}" data-cl-item>
                <div class="call-cl-q">
                    <span class="call-cl-qi"><i class="bi {{ $qi }}"></i></span>
                    <span class="flex-grow-1">{{ $q }}</span>
                    <div class="vf-seg" role="radiogroup" aria-label="{{ $q }}">
                        @foreach ($CL::ANSWERS as $av => $al)
                            <input type="radio" class="btn-check" name="cl[{{ $code }}][a]" id="{{ $id }}-{{ $av }}" value="{{ $av }}" @checked($row['a'] === $av)>
                            <label class="vf-seg-{{ $tone[$av] }}" for="{{ $id }}-{{ $av }}" title="{{ $al }}"><i class="bi {{ $icon[$av] }}"></i><span>{{ $al }}</span></label>
                        @endforeach
                    </div>
                </div>
                <label class="visually-hidden" for="{{ $id }}-r">Remark: {{ $q }}</label>
                <input id="{{ $id }}-r" name="cl[{{ $code }}][r]" value="{{ $row['r'] }}" maxlength="{{ $CL::REMARK_MAX }}" class="form-control form-control-sm call-cl-remark" placeholder="Remark (optional)">
            </li>
        @endforeach
    </ol>
    <div class="call-cl-foot">
        <span class="text-xs text-secondary" data-cl-status>@if ($call->checklist_at)<i class="bi bi-cloud-check"></i> Saved {{ $call->checklist_at->format('h:i A') }}@endif</span>
        <button class="btn btn-sm btn-primary ms-auto"><i class="bi bi-save"></i>Save</button>
    </div>
</form>
