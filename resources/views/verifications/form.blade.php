{{--
    09-12-2026: VSK Inspection Verification form (VerificationController::edit). The CRCC's filed inspection, section by
    section: each item Correct / Not correct / Not checked (Not correct: the right value + a remark), only the questions the
    CRCC answered (VerificationDefinition::sections()); each class observed (rating, remark, TLM); the extra verification
    questions (VER_xx); the result and an overall remark. Save draft at any time; Submit checks everything. The inspection
    itself is never changed. 10-12-2026 (later, user request "on VSK review the previous questions also, roll back"): the
    class-monitoring-only form of earlier that day is rolled back to this one; rows saved with it still show on the
    verification page / report / PDF (verifications/partials/monitor-list).
    09-12-2026 (user request "verify the data during the call, the form open on one side"): opened from "Join & verify"
    ($activeCall), a call bar on top (Rejoin call, Phone, WhatsApp, Finish call), the call beside the form and autosave.
    resources/js/verification.js: fix boxes, extra questions, "all correct", progress, confirmation, autosave.
--}}
@php
    use App\Verification\VerificationDefinition as VD;
    $checks = $v->exists ? $v->checks() : [];
    $extra = $v->exists ? $v->extraAnswers() : [];
    $classAns = $v->exists ? $v->classAnswers() : [];
    $total = count(VD::itemKeys($sections)) + count($classes);
    $me = auth()->user();
    // 09-12-2026 (user request "video frame within the page: the form on one side, the call on the other"): a Jitsi call on
    // a server that allows framing (Video Call Settings check) shows next to the form; otherwise the side window
    $embed = $activeCall && $activeCall->canEmbed();
    $statusUi = ['correct' => ['Correct', 'bi-check-lg', 'ok'], 'incorrect' => ['Not correct', 'bi-x-lg', 'bad'], 'not_checked' => ['Not checked', 'bi-dash-lg', 'na']];
    $resultHelp = ['verified' => 'Confirmed on the call.', 'verified_with_corrections' => 'Mostly right; some corrections.', 'not_verified' => 'Could not be confirmed.'];
@endphp
<x-layouts.app title="Verify inspection">
    {{-- Call bar: the call is open in the side window --}}
    @if ($activeCall)
        <div class="vf-callbar" data-vf-callbar>
            <span class="call-dot" aria-hidden="true"></span>
            <div class="min-w-0 flex-grow-1">
                <div class="fw-semibold text-truncate"><span data-callbar-title>On call with</span> <x-call-party :user="$inspection->officer" :online="$online" /></div>
                <div class="text-xs vf-callbar-sub"><i class="bi {{ $activeCall->platformIcon() }}"></i> {{ $activeCall->platformLabel() }} · {{ \App\Support\CallTime::label($activeCall->scheduled_at) }}
                    </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if ($embed)
                    <button type="button" class="btn btn-sm btn-light d-none d-lg-inline-flex" data-vf-rejoin><i class="bi bi-arrow-repeat"></i>Rejoin call</button>
                    <a href="{{ route('vsk-calls.join', $activeCall) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success d-lg-none" data-no-loader><i class="bi bi-camera-video"></i>Open call</a>
                @else
                    <button type="button" class="btn btn-sm btn-light" data-call-side="{{ route('vsk-calls.join', $activeCall) }}"><i class="bi bi-layout-split"></i>Rejoin call</button>
                @endif
                {{-- 11-12-2026 (round 15): no Phone button (video calls only) --}}
                @include('vsk.partials.call-share', ['call' => $activeCall, 'me' => $me])
                <form method="POST" action="{{ route('vsk-calls.update', $activeCall) }}" class="d-inline" data-vf-finish data-call-end>
                    @csrf @method('PATCH')
                    <input type="hidden" name="action" value="complete">
                    <input type="hidden" name="return" value="verify">{{-- 14-12-2026 (round 22) --}}
                    <input type="hidden" name="outcome" value="">
                    <button class="btn btn-sm btn-warning" title="Saves the draft and marks the call completed (the overall remark is the call outcome)"><i class="bi bi-camera-video-off"></i>Finish call</button>
                </form>
            </div>
        </div>
    @endif

    {{-- 10-12-2026: the split shows for every open call (lg and up): the call inside, or its window's pane (vsk/partials/call-pane).
         11-12-2026 (round 13, user request "one side the video frame within the website, the other side the questions"): always
         two sides; without an open call here the video side is the CRCC with the call actions (verifications/partials/video-idle) --}}
    @php $split = $activeCall || $inspection->officer; @endphp
    @if ($split)<div class="vf-split {{ $activeCall ? '' : 'is-idle' }}" data-vf-split>@endif
    <form method="POST" action="{{ route('verifications.save', $inspection) }}" class="vf-page" data-verify-form @if ($activeCall) data-autosave @endif @if ($embed) data-vf-embed @endif novalidate>
        @csrf @method('PUT')

        {{-- Hero: the inspection being verified, progress --}}
        <section class="vf-hero mb-3">
            <div class="vf-hero-main">
                <div class="vf-eyebrow"><i class="bi bi-patch-check"></i>VSK · Inspection Verification <span class="vf-state">{{ $v->exists ? 'Draft' : 'New' }}</span></div>
                <h2 class="vf-school">{{ $inspection->school?->name }} <span>({{ $inspection->school?->udise_code }})</span></h2>
                <div class="vf-meta">
                    <span><i class="bi bi-pin-map"></i>{{ $inspection->cluster?->label }} · {{ $inspection->block?->label }}</span>
                    <span><i class="bi bi-calendar-check"></i>Inspected {{ $inspection->inspection_date?->format('d-m-Y') }}</span>
                </div>
                <div class="mt-2"><x-call-party :user="$inspection->officer" :online="$online" /></div>
                <div class="d-flex flex-wrap align-items-end gap-2 mt-3">
                    {{-- 10-12-2026 (round 10, user request "Verify: Schedule a call if not scheduled, else Reschedule; Call / Video call
                         option"): the call actions with the CRCC; the call the verification is linked to stays a small line --}}
                    {{-- 11-12-2026 (round 13): the call actions moved to the video side (verifications/partials/video-idle) --}}
                    <div class="vf-call-link">
                        <div class="vf-call-auto {{ $autoCall ? 'is-linked' : '' }}" data-vf-call-auto>
                            @if ($autoCall)
                                <input type="hidden" name="call" value="{{ $autoCall->getRouteKey() }}">
                                <span class="text-xs text-secondary"><i class="bi bi-link-45deg"></i>Linked call: {{ $autoCall->scheduled_at->format('d-m-Y H:i') }} · {{ $autoCall->platformLabel() }} · {{ \App\Models\VskCall::STATUSES[$autoCall->status] ?? $autoCall->status }}</span>
                            @else
                                <span class="text-xs text-secondary"><i class="bi bi-camera-video-off"></i> Not verified on a video call yet</span>
                            @endif
                        </div>
                    </div>
                    <a href="{{ route('inspections.show', $inspection) }}" class="btn btn-sm btn-light ms-auto" target="_blank" rel="noopener" data-no-loader><i class="bi bi-file-earmark-text"></i>Open the report</a>
                </div>
            </div>
            @if ($total)
            <div class="vf-ring" aria-hidden="true">
                <svg viewBox="0 0 120 120"><circle class="vf-ring-bg" cx="60" cy="60" r="52"/><circle class="vf-ring-fg" cx="60" cy="60" r="52" data-vf-ring/></svg>
                <div class="vf-ring-txt"><b data-vf-done>0</b><span>of {{ $total }}</span><small>reviewed</small></div>
            </div>
            @endif
        </section>
        @if ($total)
        <p class="text-xs text-secondary mb-3"><i class="bi bi-lock me-1"></i>Every item starts as <b>Not checked</b>. Mark what you confirm with the CRCC (on the call, from the photos or the registers) as Correct or Not correct, and add a remark where needed. Your verification is kept separately: the CRCC's inspection is <b>not changed</b>.</p>
        @else
        {{-- 10-12-2026 (round 6): questions + result only; the video call is how the school is verified --}}
        <p class="text-xs text-secondary mb-3"><i class="bi bi-camera-video me-1"></i>Ask these on the video call. The inspection is <b>not changed</b>.</p>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger text-sm" role="alert"><i class="bi bi-exclamation-triangle me-1"></i>
                {{ $errors->first('items') ?: 'Some answers are missing.' }} Items to fix are marked in red.</div>
        @endif

        {{-- Section tabs (sticky): done / total per section. 09-12-2026 (later, user request "Verify inspection: tabs shown by
             default and working properly"): real tabs, always shown; one section at a time, Previous / Next under each
             (verification.js). Without JS every section stays on the page. --}}
        {{-- 10-12-2026 (round 10): no tabs in questions-only mode: one simple form --}}
        @unless (VD::questionsOnly())
        <nav class="vf-tabs" id="vf-tabs" role="tablist" aria-label="Sections">
            @foreach ($sections as $sk => $sec)
                <a href="#vf-{{ $sk }}" class="vf-tab" role="tab" aria-controls="vf-{{ $sk }}" data-vf-tab="vf-{{ $sk }}"><i class="bi {{ $sec['icon'] }}"></i>{{ $sec['title'] }} <span class="vf-tab-count" data-vf-tab-count>0/{{ count($sec['items']) }}</span></a>
            @endforeach
            @if ($classes)
                <a href="#vf-classes" class="vf-tab" role="tab" aria-controls="vf-classes" data-vf-tab="vf-classes"><i class="bi bi-easel2"></i>Classroom monitoring <span class="vf-tab-count" data-vf-tab-count>0/{{ count($classes) }}</span></a>
            @endif
            <a href="#vf-questions" class="vf-tab" role="tab" aria-controls="vf-questions" data-vf-tab="vf-questions"><i class="bi bi-question-circle"></i>Questions</a>
            <a href="#vf-result" class="vf-tab" role="tab" aria-controls="vf-result" data-vf-tab="vf-result"><i class="bi bi-flag"></i>Result</a>
        </nav>
        @endunless

        {{-- Sections of the filed inspection --}}
        @foreach ($sections as $sk => $sec)
            <section class="vf-section" id="vf-{{ $sk }}" data-vf-section data-vf-pane="{{ $sec['title'] }}" role="tabpanel">
                <header class="vf-section-head">
                    <span class="vf-section-icon"><i class="bi {{ $sec['icon'] }}"></i></span>
                    <h3>{{ $sec['title'] }} <span class="vf-section-count" data-vf-count>{{ count($sec['items']) }} items</span></h3>
                    <button type="button" class="btn btn-sm btn-soft-success ms-auto" data-vf-all-correct="#vf-{{ $sk }}"><i class="bi bi-check2-all"></i>All correct</button>
                </header>
                @foreach ($sec['items'] as $k => $it)
                    @php
                        $id = 'vf-'.md5($k);
                        $c = $checks[$k] ?? null;
                        $st = $c?->status ?? 'not_checked'; // 09-12-2026 (user request): every item starts as Not checked
                        $bad = $errors->has('item.'.$k.'.status') || $errors->has('item.'.$k.'.remark');
                        $canFix = ! (str_starts_with($k, 'photo:') || str_starts_with($k, 'absent:') || str_starts_with($k, 'class:'));
                    @endphp
                    <div class="vf-item {{ $st ? 'is-'.$st : '' }} {{ $bad ? 'is-error' : '' }}" data-vf-row>
                        <div class="vf-item-main">
                            @if (! empty($it['photo']))
                                <a href="{{ route('evidence.show', $it['photo']) }}" target="_blank" rel="noopener" data-no-loader class="vf-thumb">
                                    <img src="{{ route('evidence.show', [$it['photo'], 'size' => 'thumb']) }}" alt="{{ $it['label'] }}" width="84" height="63" loading="lazy" decoding="async"></a>
                            @endif
                            <div class="vf-item-text">
                                <div class="vf-q">{{ $it['label'] }}</div>
                                <div class="vf-filed">{{ $it['filed'] }}</div>
                            </div>
                            <div class="vf-seg" role="radiogroup" aria-label="Check: {{ $it['label'] }}">
                                @foreach ($statusUi as $sv => [$sl, $si, $sc])
                                    <input type="radio" class="btn-check" name="item[{{ $k }}][status]" id="{{ $id }}-{{ $sc }}" value="{{ $sv }}" @checked($st === $sv)>
                                    <label class="vf-seg-{{ $sc }}" for="{{ $id }}-{{ $sc }}" title="{{ $sl }}"><i class="bi {{ $si }}"></i><span>{{ $sl }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        <div class="vf-item-foot">
                            {{-- 09-12-2026 (user request): the remark is offered once the item is marked Correct (Not correct opens it at once) --}}
                            <button type="button" class="vf-remark-btn" data-vf-remark-btn @if ($st !== 'correct' || filled($c?->remark)) hidden @endif><i class="bi bi-chat-left-text"></i>Add remark</button>
                        </div>
                        <div class="vf-fix row g-2" data-vf-fix @if ($st !== 'incorrect' && blank($c?->remark)) hidden @endif>
                            @if ($canFix)
                                <div class="col-md-5" data-vf-value @if ($st !== 'incorrect') hidden @endif>
                                    <label class="form-label text-xs mb-1" for="{{ $id }}-v">Correct value</label>
                                    @if (! empty($it['options']))
                                        <select id="{{ $id }}-v" name="item[{{ $k }}][value]" class="form-select form-select-sm">
                                            <option value="">Choose</option>
                                            @foreach ($it['options'] as $o)<option value="{{ $o }}" @selected($c?->value === $o)>{{ $o }}</option>@endforeach
                                        </select>
                                    @else
                                        <input id="{{ $id }}-v" name="item[{{ $k }}][value]" class="form-control form-control-sm" maxlength="{{ VD::VALUE_MAX }}" value="{{ $c?->value }}"
                                               @if (! empty($it['number'])) type="number" min="0" inputmode="numeric" @endif>
                                    @endif
                                </div>
                            @endif
                            <div class="col">
                                <label class="form-label text-xs mb-1" for="{{ $id }}-r" data-vf-remark-label>{{ $st === 'incorrect' ? 'What is not correct' : 'Remark' }}</label>
                                <input id="{{ $id }}-r" name="item[{{ $k }}][remark]" class="form-control form-control-sm @error('item.'.$k.'.remark') is-invalid @enderror" maxlength="{{ VD::REMARK_MAX }}" value="{{ $c?->remark }}" placeholder="What the CRCC / the photo / the register shows">
                                @error('item.'.$k.'.remark')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                @endforeach
            </section>
        @endforeach

        {{-- 09-12-2026 (user request "satisfactory / not satisfactory, TLM list and ECCE list, class room properly monitored"):
             each observed class rated by the VSK, the TLM seen ticked (the CRCC's filed items pre-ticked), a remark /
             recommendation (needed when Not satisfactory) --}}
        @if ($classes)
            <section class="vf-section" id="vf-classes" data-vf-section data-vf-pane="Classroom monitoring" role="tabpanel">
                <header class="vf-section-head">
                    <span class="vf-section-icon tone-green"><i class="bi bi-easel2"></i></span>
                    <h3>Classroom monitoring <span class="vf-section-count">{{ count($classes) }} {{ count($classes) === 1 ? 'class' : 'classes' }} · watch on the call</span></h3>
                    <span class="vf-class-tally ms-auto" data-vf-class-tally aria-live="polite"></span>
                </header>
                @if ($errors->has('classes'))<div class="alert alert-danger text-sm py-2"><i class="bi bi-exclamation-triangle me-1"></i>{{ $errors->first('classes') }}</div>@endif
                @foreach ($classes as $uid => $cl)
                    @php
                        $ca = $classAns[$uid] ?? ['rating' => null, 'remark' => null, 'tlm' => null];
                        $seen = $ca['tlm'] ?? $cl['filed']; // never saved: the CRCC's filed items, pre-ticked
                        $cid = 'vfc-'.md5($uid);
                        $cBad = $errors->has('class.'.$uid.'.rating') || $errors->has('class.'.$uid.'.remark');
                    @endphp
                    <div class="vf-item vf-class {{ $ca['rating'] === 'satisfactory' ? 'is-correct' : ($ca['rating'] === 'not_satisfactory' ? 'is-incorrect' : '') }} {{ $cBad ? 'is-error' : '' }}" data-vf-row data-vf-class>
                        <div class="vf-item-main">
                            <span class="vf-class-badge" aria-hidden="true">{{ preg_replace('/^Class\s+/', '', $cl['class']) }}</span>
                            <div class="vf-item-text">
                                <div class="vf-q">{{ $cl['label'] }}@if ($cl['teacher'])<span class="text-secondary fw-normal"> · {{ $cl['teacher'] }}</span>@endif</div>
                                <div class="vf-class-filed">
                                    <span class="vf-chip-filed">Filed by CRCC</span>
                                    <span class="vf-fchip {{ $cl['participation_ok'] ? 'is-ok' : 'is-bad' }}"><i class="bi bi-people"></i>Participation: {{ $cl['participation'] }}</span>
                                    <span class="vf-fchip"><i class="bi bi-easel"></i>TLM: {{ $cl['filed_text'] }}</span>
                                    @if ($cl['remarks'])<span class="vf-fchip"><i class="bi bi-chat-left-quote"></i>{{ $cl['remarks'] }}</span>@endif
                                </div>
                            </div>
                            <div class="vf-seg vf-seg-2" role="radiogroup" aria-label="Class monitoring: {{ $cl['label'] }}">
                                <input type="radio" class="btn-check" name="class[{{ $uid }}][rating]" id="{{ $cid }}-ok" value="satisfactory" @checked($ca['rating'] === 'satisfactory')>
                                <label class="vf-seg-ok" for="{{ $cid }}-ok"><i class="bi bi-hand-thumbs-up"></i><span>Satisfactory</span></label>
                                <input type="radio" class="btn-check" name="class[{{ $uid }}][rating]" id="{{ $cid }}-bad" value="not_satisfactory" @checked($ca['rating'] === 'not_satisfactory')>
                                <label class="vf-seg-bad" for="{{ $cid }}-bad"><i class="bi bi-hand-thumbs-down"></i><span>Not satisfactory</span></label>
                            </div>
                        </div>
                        @error('class.'.$uid.'.rating')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror

                        @if ($cl['lists'])
                            <div class="vf-tlm-lists">
                                @foreach ($cl['lists'] as $lk => $list)
                                    <fieldset class="vf-tlm is-{{ $lk }}">
                                        <legend><i class="bi {{ $list['icon'] }}"></i>{{ $list['label'] }} <span>tick what you see used on camera</span></legend>
                                        <div class="vf-tlm-chips">
                                            @foreach ($list['items'] as $tid => $tname)
                                                @php $filed = in_array((int) $tid, $cl['filed'], true); @endphp
                                                <input type="checkbox" class="btn-check" name="class[{{ $uid }}][tlm][]" id="{{ $cid }}-t{{ $tid }}" value="{{ $tid }}" @checked(in_array((int) $tid, $seen, true))>
                                                <label for="{{ $cid }}-t{{ $tid }}" class="vf-tlm-chip {{ $filed ? 'is-filed' : '' }}" title="{{ $filed ? 'Filed by the CRCC' : 'Not filed by the CRCC' }}"><i class="bi bi-check-lg"></i>{{ $tname }}@if ($filed)<small>filed</small>@endif</label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endforeach
                            </div>
                        @elseif (! $cl['tlm_asked'])
                            <div class="text-xs text-secondary mt-2"><i class="bi bi-info-circle me-1"></i>TLM is asked for Class I–V only.</div>
                        @endif

                        <div class="mt-2">
                            <label class="form-label text-xs mb-1" for="{{ $cid }}-r">Remark / recommendation</label>
                            <textarea id="{{ $cid }}-r" name="class[{{ $uid }}][remark]" rows="2" maxlength="{{ VD::REMARK_MAX }}" class="form-control form-control-sm @error('class.'.$uid.'.remark') is-invalid @enderror"
                                      placeholder="What you saw in the class and what the teacher / CRCC should do" @required($ca['rating'] === 'not_satisfactory') data-vf-class-remark>{{ $ca['remark'] }}</textarea>
                            @error('class.'.$uid.'.remark')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- Extra verification questions. 10-12-2026 (round 10, user request "simple direct form, no Next; questions on classroom
             monitoring, subject, academic calendar, lesson plan…"): one card per group (VD::groupedExtra()), all on one page --}}
        <section class="vf-section vf-qwrap" id="vf-questions" data-vf-pane="Questions" role="tabpanel">
            @foreach (VD::groupedExtra() as $gk => $grp)
                @continue(! $grp['questions'])
                <div class="vf-group" data-vf-group="{{ $grp['title'] }}">
                    <header class="vf-section-head vsk-h">
                        <span class="vf-section-icon vsk-ic tone-{{ ['checklist' => 'teal', 'call' => 'blue', 'class' => 'violet', 'fln' => 'orange', 'tlm' => 'orange', 'academic' => 'teal', 'facilities' => 'green', 'records' => 'slate', 'safety' => 'green', 'overall' => 'blue'][$gk] ?? 'blue' }}"><i class="bi {{ $grp['icon'] }}"></i></span>
                        <h3>{{ $grp['title'] }} <span class="vf-section-count">{{ count($grp['questions']) }} {{ count($grp['questions']) === 1 ? 'question' : 'questions' }}</span></h3>
                    </header>
                    {{-- 11-12-2026 (round 14, user request "Verify inspection more attractive and elegant; Yes / No / NA the same
                         design as the inspecting officer"): each question is a wizard row (inspections/partials/question):
                         .q-block with a numbered .q-no (a tick once answered), short choices beside it in a .choice-group.seg
                         coloured by QuestionnaireDefinition::tone(); longer lists and ticks below. Hooks for verification.js
                         (.vf-question, .vf-q, data-vf-*) are kept. --}}
                    <div class="vf-questions vf-qrows">
                        @foreach ($grp['questions'] as $code => $q)
                            @php
                                $val = $extra[$code] ?? ($cqPrefill[$code] ?? null); $eid = 'vx-'.$code; $qBad = $errors->has('extra.'.$code);
                                $mOpts = $q['type'] === 'multi' ? ($q['options'] ?? $tlm) : [];
                                $rOpts = $q['type'] === 'radio' ? $q['options'] : [];
                                $inline = $rOpts && count($rOpts) <= 3 && collect($rOpts)->every(fn ($l) => mb_strlen($l) <= 16);
                                $answered = is_array($val) ? $val !== [] : filled($val);
                                $qNo = ($qNo ?? 0) + 1;
                            @endphp
                            <div class="vf-question q-block {{ $inline ? 'q-inline' : '' }} {{ $answered ? 'is-answered' : '' }} {{ $qBad ? 'is-error has-error' : '' }} {{ ! empty($q['highlight']) ? 'is-key' : '' }}" data-vf-extra="{{ $code }}" @if (! empty($q['required'])) data-vf-required="{{ $q['label'] }}" @endif @if (! empty($q['show_if'])) data-show-if="{{ $q['show_if'][0] }}" data-show-values="{{ implode(',', $q['show_if'][1]) }}" @if (! VD::shown($q, $extra)) hidden @endif @endif>
                                <div class="q-label">
                                    <span class="q-no" aria-hidden="true"><span class="n">{{ $qNo }}</span><i class="bi bi-check-lg"></i></span>
                                    @if (in_array($q['type'], ['radio', 'multi'], true))
                                        <span class="q-text vf-q">@if (! empty($q['icon']))<i class="bi {{ $q['icon'] }} vf-q-ic" aria-hidden="true"></i>@endif{{ $q['label'] }}@if (! empty($q['required']))<span class="q-req">*</span>@endif
                                            @if ($q['type'] === 'multi')<span class="opt">tick all that apply</span>@endif
                                            @if (! empty($q['hint']))<small class="q-hint">{{ $q['hint'] }}</small>@endif</span>
                                    @else
                                        <label class="q-text vf-q mb-0" for="{{ $eid }}">{{ $q['label'] }}</label>
                                    @endif
                                </div>
                                <div class="q-input">
                                @if ($q['type'] === 'radio')
                                    <div class="choice-group {{ $inline ? 'seg' : '' }}" role="radiogroup" aria-label="{{ $q['label'] }}">
                                        @foreach ($rOpts as $ok => $ol)
                                            <input type="radio" name="extra[{{ $code }}]" id="{{ $eid }}-{{ $ok }}" value="{{ $ok }}" @checked($val === (string) $ok)>
                                            <label class="{{ ['t-ok' => 'tone-good', 't-bad' => 'tone-bad', 't-warn' => 'tone-mid'][VD::tone((string) $ok)] ?? '' }}" for="{{ $eid }}-{{ $ok }}">{{ $ol }}</label>
                                        @endforeach
                                    </div>
                                @elseif ($q['type'] === 'multi')
                                    @if ($mOpts)
                                        <div class="choice-group" role="group" aria-label="{{ $q['label'] }}">
                                            @foreach ($mOpts as $tid => $tl)
                                                <input type="checkbox" name="extra[{{ $code }}][]" id="{{ $eid }}-{{ $tid }}" value="{{ $tid }}" @checked(in_array((string) $tid, array_map('strval', (array) $val), true))>
                                                <label for="{{ $eid }}-{{ $tid }}"><i class="bi bi-check2"></i>{{ $tl }}</label>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="text-xs text-secondary">No TLM items in the TLM Master for this school: write them below.</div>
                                    @endif
                                @elseif ($q['type'] === 'textarea')
                                    <textarea id="{{ $eid }}" name="extra[{{ $code }}]" rows="2" maxlength="{{ VD::REMARK_MAX }}" class="form-control">{{ $val }}</textarea>
                                @else
                                    <input id="{{ $eid }}" name="extra[{{ $code }}]" type="{{ $q['type'] === 'date' ? 'date' : 'text' }}" maxlength="{{ VD::VALUE_MAX }}" class="form-control" value="{{ $val }}" style="max-width: {{ $q['type'] === 'date' ? '12rem' : '100%' }}">
                                @endif
                                @error('extra.'.$code)<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        {{-- Result --}}
        <section class="vf-section" id="vf-result" data-vf-pane="Result" role="tabpanel">
            <header class="vf-section-head vsk-h">
                <span class="vf-section-icon vsk-ic tone-green"><i class="bi bi-flag-fill"></i></span>
                <h3>Result <span class="vf-section-count">review, choose, submit</span></h3>
            </header>
            {{-- 09-12-2026 (user request "Result section more user friendly before submit"): a live summary and a suggested result --}}
            <div class="vf-summary" data-vf-summary @if (! $total) hidden @endif>
                <div class="vf-sum is-ok"><b data-sum="correct">0</b><span>Correct</span></div>
                <div class="vf-sum is-bad"><b data-sum="incorrect">0</b><span>Not correct</span></div>
                <div class="vf-sum is-na"><b data-sum="not_checked">0</b><span>Not checked</span></div>
                @if ($classes)
                    <div class="vf-sum is-ok"><b data-sum="class_ok">0</b><span>Classes satisfactory</span></div>
                    <div class="vf-sum is-bad"><b data-sum="class_bad">0</b><span>Classes not satisfactory</span></div>
                @endif
            </div>
            <ul class="vf-todo" data-vf-todo hidden></ul>
            <div class="text-xs text-secondary mb-2" data-vf-suggest hidden><i class="bi bi-lightbulb me-1"></i>Suggested: <b data-vf-suggest-label></b> <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-vf-suggest-use>Use it</button></div>
            <div class="vf-results">
                @foreach (VD::RESULTS as $rk => $rl)
                    <input type="radio" class="btn-check" name="result" id="vr-{{ $rk }}" value="{{ $rk }}" @checked($v->result === $rk)>
                    <label class="vf-result-card is-{{ $rk }}" for="vr-{{ $rk }}">
                        <i class="bi {{ VD::RESULT_ICONS[$rk] }}"></i><b>{{ $rl }}</b><small>{{ $resultHelp[$rk] }}</small>
                    </label>
                @endforeach
            </div>
            @error('result')<div class="text-danger text-sm mt-2" data-vf-err>{{ $message }}</div>@enderror
            <label class="form-label text-sm mt-3 mb-1" for="vr-remark">Overall remark <span class="opt">needed unless Verified</span></label>
            <textarea id="vr-remark" name="overall_remark" rows="3" maxlength="2000" class="form-control @error('overall_remark') is-invalid @enderror" placeholder="What was found, what the CRCC must correct, by when…" data-vf-overall>{{ $v->overall_remark }}</textarea>
            @error('overall_remark')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </section>

        <div class="vf-bar">
            <div class="vf-bar-progress" @if (! $total) style="visibility:hidden" @endif>
                <div class="text-xs text-secondary mb-1"><span data-vf-done>0</span> of {{ $total }} reviewed (Correct / Not correct / class rated)
                    <span class="vf-autosave ms-2" data-vf-autosave aria-live="polite">@if ($activeCall)<i class="bi bi-cloud-check"></i>Autosave on @endif</span></div>
                <div class="progress vf-progress" role="progressbar" aria-label="Items checked"><div class="progress-bar bg-success" data-vf-bar style="width: 0%"></div></div>
            </div>
            <button class="btn btn-light" name="action" value="save"><i class="bi bi-floppy"></i>Save draft</button>
            <button class="btn btn-primary" name="action" value="submit" data-vf-submit><i class="bi bi-eye-fill"></i>Review &amp; submit</button>
        </div>
    </form>
    @if ($activeCall)
        @include('vsk.partials.call-pane', ['call' => $activeCall, 'other' => $inspection->officer])
    @elseif ($inspection->officer)
        @include('verifications.partials.video-idle')
    @endif
    @if ($split)</div>@endif

    {{-- 10-12-2026 (round 10): the call popups for Schedule call / Reschedule --}}
    @if (! $openCall && $inspection->officer)@include('vsk.partials.schedule-modal', ['choices' => collect([[$inspection->officer->name, $inspection->officer]]), 'pick' => true, 'todaySchools' => collect()])@endif
    @include('vsk.partials.reschedule-modal')
    @if (! $openCall && $inspection->officer)
        <form method="POST" action="{{ route('vsk-calls.store') }}" id="vf-callnow" target="_blank" class="d-none" data-no-loader>
            @csrf
            <input type="hidden" name="with" value="{{ $inspection->officer->getRouteKey() }}">
            <input type="hidden" name="inspection" value="{{ $inspection->getRouteKey() }}">
            <input type="hidden" name="when" value="now">
            <input type="hidden" name="platform" value="{{ \App\Models\VideoCallSetting::current()->default_platform }}">
            <input type="hidden" name="agenda" value="{{ \App\Models\VskCall::agendaFor($inspection) }}">
        </form>
    @endif

    {{-- 09-12-2026: confirm before submitting (summary, result, what is still missing) --}}
    <div class="modal fade" id="vf-confirm" tabindex="-1" aria-labelledby="vf-confirm-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="vf-confirm-title"><i class="bi bi-eye-fill me-2 text-primary"></i>Review before you submit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="vf-confirm-result" data-vf-confirm-result></div>
                    <div class="vf-summary vf-summary-sm" data-vf-confirm-sum></div>
                    <ul class="vf-todo" data-vf-confirm-todo hidden></ul>
                    {{-- 10-12-2026 (round 10, user request "view before submit"): every answer by group (verification.js previewHtml()) --}}
                    <div class="vf-preview" data-vf-confirm-answers></div>
                    @if ($embed)
                        <div class="alert alert-info text-sm py-2 mt-2 mb-0 d-flex flex-wrap align-items-center gap-2"><i class="bi bi-camera-video"></i>Submitting leaves this page, so the call panel closes.
                            <button type="button" class="btn btn-sm btn-light" data-vf-popout data-call-side="{{ route('vsk-calls.join', $activeCall) }}"><i class="bi bi-box-arrow-up-right"></i>Continue the call in a window</button></div>
                    @endif
                    <p class="text-xs text-secondary mb-0 mt-2"><i class="bi bi-lock me-1"></i>After submitting, the verification is shown on the report; you can reopen it to change it.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep editing</button>
                    <button type="button" class="btn btn-primary" data-vf-confirm-go><i class="bi bi-send-check"></i>Submit now</button>
                </div>
            </div>
        </div>
    </div>
    @push('scripts')
        @vite('resources/js/verification.js')
    @endpush
</x-layouts.app>

