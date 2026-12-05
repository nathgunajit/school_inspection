@php
    use App\Models\InspectionAbsentTeacher as AT;
    use App\Models\InspectionClassroomObservation as CO;
    use App\Models\InspectionFundPosition as FP;

    $meta = $steps[$step];
    $lastStep = count($steps);
    $mandatory = config('inspection.mandatory_photos');
    $catLabels = $photoCategories->pluck('label', 'code');
    $warnings = $progress['warnings'][$step] ?? [];

    // Presentation only: short guidance per step and group headings, shared with the paper form (QuestionnaireDefinition)
    $intro = \App\Questionnaire\QuestionnaireDefinition::STEP_INTROS;
    $groups = \App\Questionnaire\QuestionnaireDefinition::GROUPS;
    $groupHead = fn ($code) => isset($groups[$code])
        ? '<div class="q-group"><span class="q-group-icon"><i class="bi '.$groups[$code][1].'"></i></span><span>'.e($groups[$code][0]).'</span></div>'
        : '';
    $clientConfig = [
        'step' => $step,
        'inspectionKey' => $inspection->getRouteKey(), // offline storage key (T2)
        'saveUrl' => route('inspections.answers', $inspection),
        'progressUrl' => route('inspections.progress', $inspection),
        'evidenceUrl' => route('evidence.store', $inspection),
        'loginUrl' => route('login'),
        'questions' => (object) collect($questions)->keyBy('code')->all(),
        'answers' => (object) $answers,
        'evidence' => $inspection->evidence->map->toClientArray()->values(),
        'teachers' => $teacherRows,
        'classrooms' => $classroomRows,
        'funds' => $fundRows,
        'absentLimit' => $absentLimit ?? null,
        'tlmItems' => $tlmItems ?? [],
        'tlmClasses' => \App\Models\InspectionClassroomObservation::CLASSES,
        'tlmClasses5' => \App\Models\InspectionClassroomObservation::TLM_CLASSES, // 05-12-2026: TLM / ECCE only for Class I–V
        'tlmLists' => \App\Models\TlmItem::LISTS, // Modification V10: FLN and ECCE shown as two blocks
        'missing' => $progress['missing'],
        'mandatory' => $mandatory,
        'maxPhotos' => config('inspection.evidence.max_photos'),
        'maxDocuments' => config('inspection.evidence.max_documents'),
        'absentNames' => $inspection->absentTeachers->pluck('teacher_name')->values(), // 26-11-2026: an absent teacher cannot be observed (step 4)
        'maxSide' => config('inspection.evidence.photo_max_side_px'),
        'shortSide' => config('inspection.evidence.photo_short_side_px'), // 27-11-2026: standard 1600 × 1200
        'photoMaxKb' => config('inspection.evidence.photo_max_kb'),
        'stamp' => ['udise' => $inspection->school->udise_code, 'school' => $inspection->school->name, 'officer' => $inspection->officer->name],
    ];
@endphp
<x-layouts.app :title="'Inspection · '.$meta['short']" :back="route(auth()->user()->can('own_lists') ? 'inspections.mine' : 'inspections.area')">
    @include('inspections.partials.stepper', ['current' => $step])

    <div class="row justify-content-center">
        <div class="col-xl-10">
            <div class="card wizard-card" data-enhance-selects>
                <div class="wizard-head">
                    <span class="step-icon"><i class="bi {{ $meta['icon'] }}"></i></span>
                    <div class="min-w-0 flex-grow-1">
                        <div class="wizard-kicker">Step {{ $step }} of {{ $lastStep }}</div>
                        <h2 class="wizard-title">{{ $meta['title'] }}</h2>
                        <p class="wizard-intro">{{ $intro[$step] ?? '' }}</p>
                    </div>
                </div>
                <div class="card-body wizard-body">

                    {{-- Modification V11 item 4: answers copied from the school's previous inspection --}}
                    @if ($inspection->prefilled_from_id && in_array($step, \App\Services\InspectionPrefill::BANNER_STEPS, true) && ($src = $inspection->prefilledFrom))
                        <div class="prefill-note mt-3"><i class="bi bi-arrow-repeat"></i>
                            <div><strong>Filled from the last visit on {{ \Illuminate\Support\Carbon::parse($src->inspection_date)->format('d-m-Y') }}{{ $src->inspection_no ? ' ('.$src->inspection_no.')' : '' }}.</strong>
                                @if ($step === 4)
                                    The classrooms observed last time are listed below. Edit each row with today's observation, or remove it.
                                @else
                                    Check each answer and change what is different today.
                                @endif
                                @if ($step === 2)<span class="d-block">Students present / absent are not copied, and Teachers present starts at 0: enter today's figures. The Teachers Absentee Form starts blank.</span>@endif</div>
                        </div>
                    @endif
                    <div id="step-warnings">
                        @foreach ($warnings as $w)
                            <div class="alert alert-warning text-sm py-2 mt-3 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>{{ $w }}</div>
                        @endforeach
                    </div>

                    {{-- ============ STEP 1: info card + condition questions ============ --}}
                    @if ($step === 1)
                        <div class="info-card mt-2 mb-1">
                            <div><span>Officer</span><strong>{{ $inspection->officer_id === auth()->id() ? 'You' : $inspection->officer->name }}</strong><small>{{ $inspection->officer->designation_label ?? $inspection->officer->level->label() }}</small></div>
                            <div><span>School</span><strong>{{ $inspection->school->name }}</strong><small class="font-monospace">UDISE {{ $inspection->school->udise_code }}</small></div>
                            {{-- 28-11-2026: the school category on the inspection form --}}
                            <div><span>School category</span><strong>{{ $inspection->school->category?->label ?? 'Not set' }}</strong></div>
                            <div><span>Date &amp; time</span><strong>{{ $inspection->started_at->format('d M Y, h:i A') }}</strong><small>Recorded by server</small></div>
                            <div><span>Location</span>
                                @if ($inspection->start_lat)
                                    <strong>{{ number_format($inspection->start_lat, 5) }}, {{ number_format($inspection->start_lng, 5) }}</strong>
                                    <small>@if (($d = $inspection->distanceFromSchool($inspection->start_lat, $inspection->start_lng)) !== null){{ $d < 1000 ? $d.' m' : round($d / 1000, 1).' km' }} from school @else {{ $inspection->school->block?->label }} @endif</small>
                                @else <strong class="text-warning">Not captured</strong><small>{{ $inspection->school->block?->label }}</small> @endif
                            </div>
                        </div>
                        {{-- Modification V11 item 2 --}}
                        <a href="{{ route('schools.blank-form', $inspection->school) }}" class="paper-form-link text-xs" data-no-loader>
                            <i class="bi bi-file-earmark-arrow-down"></i>No internet? Download the paper form (PDF)</a>
                    @endif

                    @if ($step === 2)
                        <div class="row g-0 num-grid">
                            @foreach ($questions as $i => $q)
                                @if ($groupHead($q['code']))<div class="col-12">{!! $groupHead($q['code']) !!}</div>@endif
                                @if ($q['code'] === 'TSI_04')
                                    {{-- Modification V9: only the total, above the teacher numbers it adds up --}}
                                    <div class="col-12"><div class="auto-total at-total-only is-highlight" data-auto-total="teachers" aria-live="polite">
                                        <span class="at-icon"><i class="bi bi-calculator"></i></span>
                                        <span class="at-label">Total teachers<small>Regular + Contractual + SSA + Provincialised + Newly accorded tutors · calculated automatically</small></span>
                                        <span class="at-parts"><span data-at-extra></span></span>
                                        <span class="at-value" data-at="total">–</span>
                                    </div></div>
                                @endif
                                <div class="col-md-6">@include('inspections.partials.question', ['q' => $q, 'n' => $i + 1])</div>
                                {{-- Automatic totals (display only, nothing extra is stored) --}}
                                @if ($q['code'] === 'TSI_02')
                                    <div class="col-12"><div class="auto-total" data-auto-total="students" aria-live="polite">
                                        <span class="at-icon"><i class="bi bi-calculator"></i></span>
                                        <span class="at-label">Total students<small>Present + Absent · calculated automatically</small></span>
                                        <span class="at-parts"><span>Present <b data-at="present">–</b></span><span>Absent <b data-at="absent">–</b></span><span data-at-extra></span></span>
                                        <span class="at-value" data-at="total">–</span>
                                    </div></div>
                                @elseif ($q['code'] === 'TSI_13')
                                    {{-- 23-11-2026: totals of trained / untrained and male / female (Trained + Untrained must be equal to Total teachers, blocking rule). --}}
                                    {{-- Calculated automatically; a blank count is 0. Cells come from QuestionnaireDefinition::CALC_BOXES, shared with the paper form. --}}
                                    @php $bdBox = \App\Questionnaire\QuestionnaireDefinition::calcBoxes('after', 'TSI_13')[0]; $bdIcons = ['trained' => 'bi-patch-check', 'untrained' => 'bi-patch-question', 'male' => 'bi-gender-male', 'female' => 'bi-gender-female']; @endphp
                                    <div class="col-12"><div class="auto-total at-breakdown" data-auto-total="breakdown" aria-live="polite">
                                        <div class="bd-head">
                                            <span class="at-icon"><i class="bi bi-calculator"></i></span>
                                            <span class="at-label">{{ $bdBox['label'] }}<small>Calculated automatically · {{ $bdBox['formula'] }}</small></span>
                                        </div>
                                        <div class="bd-grid">
                                            @foreach ($bdBox['cells'] as $k => [$l, $f])
                                                <div class="bd-cell bd-{{ $k }}"><span class="bd-name"><i class="bi {{ $bdIcons[$k] }}"></i>{{ $l }}</span><b data-at="{{ $k }}">–</b><small>{{ $f }}</small></div>
                                            @endforeach
                                        </div>
                                        <div class="bd-foot"><span class="bd-status" data-at-extra></span><span class="bd-sum">Teachers counted <b data-at="sum">–</b></span></div>
                                    </div></div>
                                    {{-- 23-11-2026: after the trained / untrained calculation, highlighted. Total - Present decides step 3 (absent teacher details, or nothing to fill) --}}
                                    <div class="col-12"><div class="auto-total at-absent is-highlight" data-auto-total="absent" aria-live="polite">
                                        <span class="at-icon"><i class="bi bi-person-x"></i></span>
                                        <span class="at-label">Teachers absent today<small>Total teachers − Present · calculated automatically</small></span>
                                        <span class="at-parts"><span>Total teachers <b data-at="ttotal">–</b></span><span>Present <b data-at="present">–</b></span></span>
                                        <span class="at-value" data-at="total">–</span>
                                        <span class="at-next" data-at-extra></span>
                                    </div></div>
                                @endif
                            @endforeach
                        </div>
                    @elseif ($step !== 3 && $step !== $lastStep) {{-- step 3 has no questions (ABS_00 hidden); the last step's (NET_02) go into the Declaration section below the photos --}}
                        @foreach ($questions as $i => $q)
                            {!! $groupHead($q['code']) !!}
                            @include('inspections.partials.question', ['q' => $q, 'n' => $i + 1])
                        @endforeach
                    @endif

                    {{-- ============ STEP 3: Teachers absentee (repeating) ============ --}}
                    @if ($step === 3)
                        @php
                            // Step 3 follows step 2 (21-11-2026): absent = Total teachers - Present; exactly that many rows
                            $tTotal = \App\Questionnaire\QuestionnaireDefinition::totalTeachers($answers);
                            $tPresent = $answers['TSI_09'] ?? null;
                        @endphp
                        @if ($absentLimit === null)
                            <div class="absent-state is-wait" data-absent-state>
                                <span class="as-icon"><i class="bi bi-hourglass-split"></i></span>
                                <div class="as-text"><strong>Enter the teacher numbers on step 2 first</strong>
                                    <span>Total teachers and Teachers present decide how many absent teachers to record here.</span></div>
                                <a href="{{ route('inspections.step', [$inspection, 2]) }}" class="btn btn-soft-primary"><i class="bi bi-arrow-left"></i>Go to step 2</a>
                            </div>
                        @elseif ($absentLimit === 0)
                            <div class="absent-state is-ok" data-absent-state>
                                <span class="as-icon"><i class="bi bi-person-check"></i></span>
                                <div class="as-text"><strong>All teachers present today</strong>
                                    <span>Total {{ $tTotal }} · Present {{ $tPresent }} (step 2). Nothing to fill in this step.</span></div>
                                <a href="{{ route('inspections.step', [$inspection, 4]) }}" class="btn btn-success"><span>Continue</span><i class="bi bi-arrow-right"></i></a>
                            </div>
                        @else
                            <div class="absent-state is-need" data-absent-state>
                                <span class="as-icon"><i class="bi bi-person-x"></i></span>
                                <div class="as-text"><strong>{{ $absentLimit }} teacher{{ $absentLimit === 1 ? '' : 's' }} absent today</strong>
                                    <span>Total {{ $tTotal }} − Present {{ $tPresent }} (step 2). Add the details of each absent teacher.</span></div>
                                <span class="as-pill" data-absent-progress>0 / {{ $absentLimit }}</span>
                            </div>
                        @endif
                        <div class="rs-head {{ $absentLimit ? '' : 'd-none' }}" data-absent-head>
                            <div class="q-group"><span class="q-group-icon"><i class="bi bi-person-x"></i></span><span>Absent teachers</span></div>
                            <span class="rs-count" data-count="teachers">0</span>
                        </div>
                        <div id="teacher-list" class="rs-list"></div>
                        <div class="absent-tally d-none" data-absent-tally aria-live="polite"></div>
                        <form id="teacher-form" class="row-form {{ $absentLimit ? '' : 'd-none' }}" data-url="{{ route('inspections.teachers.store', $inspection) }}" novalidate>
                            <div class="row-form-title"><span class="rf-icon"><i class="bi bi-person-plus"></i></span>
                                <span data-form-title data-add="Add an absent teacher" data-edit="Edit absent teacher">Add an absent teacher</span></div>
                            <div class="row g-2">
                                <div class="col-md-6"><label class="form-label text-sm" for="t_name">Teacher's name <span class="req">*</span></label>{{-- V11 item 3: names already recorded for this school --}}<div class="ac-wrap" data-ac data-ac-icon="bi-person" data-ac-free="off" data-url="{{ route('inspections.teacher-names', $inspection) }}"><input id="t_name" name="teacher_name" class="form-control" maxlength="120" placeholder="Full name · earlier names of this school are suggested" autocomplete="off" required role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="t_name_list"><div class="ac-list d-none" id="t_name_list" role="listbox" aria-label="Teacher names recorded for this school"></div></div></div>
                                <div class="col-md-6"><label class="form-label text-sm" for="t_type">Teacher's type <span class="req">*</span></label>
                                    <select id="t_type" name="teacher_type" class="form-select" required><option value="">Select</option>@foreach (AT::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label text-sm" for="t_reason">Reason for absence <span class="req">*</span></label>
                                    <select id="t_reason" name="reason" class="form-select" required><option value="">Select</option>@foreach (AT::REASONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label text-sm" for="t_remarks">Remarks</label><input id="t_remarks" name="remarks" class="form-control" maxlength="500" placeholder="Optional"></div>
                            </div>
                            <div class="form-error d-none" data-form-error></div>
                            <div class="row-form-actions">
                                <button type="button" class="btn btn-light d-none" data-cancel-edit><i class="bi bi-x-lg"></i>Cancel</button>
                                <button class="btn btn-primary row-form-btn" data-add-label="Add teacher" data-edit-label="Update teacher"><i class="bi bi-plus-lg"></i><span>Add teacher</span></button>
                            </div>
                        </form>
                    @endif

                    {{-- ============ STEP 4: Classroom performance (repeating) ============ --}}
                    @if ($step === 4)
                        <div class="rs-head">
                            <div class="q-group"><span class="q-group-icon"><i class="bi bi-easel"></i></span><span>Classrooms observed</span></div>
                            <span class="rs-count" data-count="classrooms">0</span>
                        </div>
                        <div id="classroom-list" class="rs-list"></div>
                        <form id="classroom-form" class="row-form" data-url="{{ route('inspections.classrooms.store', $inspection) }}" novalidate>
                            <div class="row-form-title"><span class="rf-icon"><i class="bi bi-journal-plus"></i></span>
                                <span data-form-title data-add="Add a classroom observation" data-edit="Edit classroom observation">Add a classroom observation</span></div>
                            <div class="row g-2">
                                <div class="col-md-6"><label class="form-label text-sm" for="c_name">Name of the teacher <span class="req">*</span></label>{{-- V11 item 3: names already recorded for this school --}}<div class="ac-wrap" data-ac data-ac-icon="bi-person" data-ac-free="off" data-url="{{ route('inspections.teacher-names', [$inspection, 'present' => 1]) }}"><input id="c_name" name="teacher_name" class="form-control" maxlength="120" placeholder="Full name · earlier names of this school are suggested" autocomplete="off" required role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="c_name_list"><div class="ac-list d-none" id="c_name_list" role="listbox" aria-label="Teacher names recorded for this school"></div></div></div>
                                <div class="col-6 col-md-3"><label class="form-label text-sm" for="c_class">Class <span class="req">*</span></label>
                                    {{-- 05-12-2026 (user request): only the classes of the school's category (CO::classesFor) --}}
                                    <select id="c_class" name="class" class="form-select" required><option value="">Select</option>@foreach ($classOptions ?? CO::CLASSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                    @if (count($classOptions ?? CO::CLASSES) < count(CO::CLASSES))<div class="form-text text-xs" data-class-hint>{{ $classCategory ?? 'School category' }}:{{ CO::rangeLabel($classOptions) }}</div>@endif</div>
                                <div class="col-6 col-md-3"><label class="form-label text-sm" for="c_subject">Subject <span class="req">*</span></label>
                                    <div class="ac-wrap" data-ac data-url="{{ route('subjects.suggest') }}">
                                        <input id="c_subject" name="subject" class="form-control" maxlength="100" placeholder="Type to search" required autocomplete="off"
                                               role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="c_subject_list">
                                        <div class="ac-list d-none" id="c_subject_list" role="listbox" aria-label="Subject suggestions"></div>
                                    </div></div>
                                <div class="col-md-6" id="tlm-use"><label class="form-label text-sm d-block">Use of TLM / ECCE by teacher <span class="req">*</span></label>
                                    <div class="choice-group seg" data-field="tlm_used"><input type="radio" name="tlm_used" id="tlm_yes" value="yes" required><label for="tlm_yes" class="tone-good">Yes</label>
                                        <input type="radio" name="tlm_used" id="tlm_no" value="no"><label for="tlm_no" class="tone-bad">No</label></div></div>
                                {{-- FLN TLM master: which TLM items were used (shown when TLM = Yes and the class has items) --}}
                                <div class="col-12 d-none" id="tlm-items">
                                    <label class="form-label text-sm d-block">Which TLM / ECCE was used? <span class="req">*</span> <span class="text-xs text-secondary">tick all that apply</span></label>
                                    <div class="tlm-pick" role="group" aria-label="TLM items used" data-field="tlm_items" data-tlm-list></div>
                                </div>
                                {{-- 05-12-2026 (user request): TLM / ECCE is asked for Class I–V only --}}
                                <div class="col-md-6 d-none" id="tlm-class-note"><span class="form-label text-sm d-block">Use of TLM / ECCE by teacher</span><div class="tlm-na"><i class="bi bi-info-circle"></i>TLM / ECCE is for Class 1–5 only: not asked for this class.</div></div>
                                {{-- 28-11-2026: TLM lists are for lower primary (school categories with Class 1–5) --}}
                                <div class="col-12 d-none" id="tlm-none"><div class="text-xs text-secondary"><i class="bi bi-info-circle me-1"></i>No TLM list for this school's category: the FLN and ECCE TLM lists are for lower primary (Class 1–5).</div></div>
                                <div class="col-md-6"><label class="form-label text-sm d-block">Participation of students <span class="req">*</span></label>
                                    <div class="choice-group seg" data-field="participation">@foreach (CO::PARTICIPATION as $k => $l)<input type="radio" name="participation" id="part_{{ $k }}" value="{{ $k }}" required><label for="part_{{ $k }}" class="{{ $k === 'satisfactory' ? 'tone-good' : 'tone-bad' }}">{{ $l }}</label>@endforeach</div></div>
                                <div class="col-12"><label class="form-label text-sm" for="c_remarks">Remarks</label><input id="c_remarks" name="remarks" class="form-control" maxlength="500" placeholder="Optional"></div>
                            </div>
                            <div class="form-error d-none" data-form-error></div>
                            <div class="row-form-actions">
                                <button type="button" class="btn btn-light d-none" data-cancel-edit><i class="bi bi-x-lg"></i>Cancel</button>
                                <button class="btn btn-primary row-form-btn" data-add-label="Add classroom record" data-edit-label="Update record"><i class="bi bi-plus-lg"></i><span>Add classroom record</span></button>
                            </div>
                        </form>
                    @endif

                    {{-- ============ STEP 5: Fund received by year ============ --}}
                    @if ($step === 5)
                        <form id="fund-form" class="fund-form" data-url="{{ route('inspections.funds.store', $inspection) }}" novalidate>
                            <div class="fund-step"><span class="fund-step-no">1</span><span>Choose the financial year</span></div>
                            <div class="fy-chips" role="radiogroup" aria-label="Financial year" data-field="financial_year">
                                @foreach ($financialYears as $fy)
                                    <input type="radio" name="financial_year" id="fy_{{ $fy }}" value="{{ $fy }}">
                                    <label for="fy_{{ $fy }}" data-fy="{{ $fy }}"><span>{{ str_replace('FY-', '', $fy) }}</span><i class="bi bi-check-circle-fill" title="Saved"></i></label>
                                @endforeach
                            </div>

                            <div class="fund-step"><span class="fund-step-no">2</span><span>Enter the amounts <small>in lakh · e.g. 1.25 = ₹1,25,000 · leave blank if nil</small></span></div>
                            <div id="fund-empty-hint" class="fund-hint"><i class="bi bi-hand-index-thumb"></i>Select a year above to enter its amounts.</div>
                            <fieldset id="fund-amounts" class="d-none" disabled>
                                <div class="fund-table">
                                    <div class="fund-row fund-row-head" aria-hidden="true"><span>Fund head</span><span>Received</span><span>Expenditure</span><span>Balance</span></div>
                                    @foreach (FP::SOURCES as $src => [$srcLabel, $srcIcon, $srcHeads])
                                        <div class="fund-src src-{{ $src }}"><span class="fund-src-icon"><i class="bi {{ $srcIcon }}"></i></span>{{ $srcLabel }}</div>
                                        @foreach ($srcHeads as $key)
                                            @php [$headLabel, $rc, $ec] = FP::HEADS[$key]; @endphp
                                            <div class="fund-row src-{{ $src }}" data-head="{{ $key }}">
                                                <span class="fund-head">{{ FP::SHORT[$key] }}</span>
                                                @foreach ([[$rc, 'Received'], [$ec, 'Expenditure']] as [$col, $what])
                                                    <div class="fund-cell">
                                                        <label class="fund-cell-lbl" for="f_{{ $col }}">{{ $what }}</label>
                                                        <div class="fund-input"><input id="f_{{ $col }}" name="{{ $col }}" type="number" min="0" max="99999" step="0.01" inputmode="decimal" placeholder="0.00"
                                                            class="form-control" data-label="{{ $headLabel }} {{ strtolower($what) }}"><span>L</span></div>
                                                    </div>
                                                @endforeach
                                                <span class="fund-bal"><span class="fund-cell-lbl">Balance</span><span class="fund-amt">₹ <span data-bal>0.00</span> <em>L</em></span></span>
                                            </div>
                                        @endforeach
                                    @endforeach
                                    <div class="fund-row fund-row-total">
                                        <span class="fund-head">Total (₹ lakh)</span>
                                        <span><span class="fund-cell-lbl">Received</span><span data-total="r">0.00</span></span>
                                        <span><span class="fund-cell-lbl">Expenditure</span><span data-total="e">0.00</span></span>
                                        <span><span class="fund-cell-lbl">Balance</span><span data-total="b">0.00</span></span>
                                    </div>
                                </div>
                                {{-- Balance summary for the selected year (display only) --}}
                                <div class="fund-balance-card" id="fund-balance-card" aria-live="polite">
                                    <div class="fbc-year"><i class="bi bi-calendar3"></i><span>Balance for <b data-fbc-year>FY</b></span></div>
                                    <div class="fbc-figs">
                                        <div><small>Received</small><span>₹ <b data-fbc="r">0.00</b> L</span></div>
                                        <div><small>Expenditure</small><span>₹ <b data-fbc="e">0.00</b> L</span></div>
                                        <div class="fbc-bal"><small>Balance</small><span>₹ <b data-fbc="b">0.00</b> L</span></div>
                                    </div>
                                </div>
                                <div id="fund-warn" class="fund-warn d-none"><i class="bi bi-exclamation-triangle"></i><span></span></div>
                                <div class="form-error d-none" data-form-error></div>
                                <div class="fund-actions">
                                    <button type="button" class="btn btn-light" data-fund-clear><i class="bi bi-eraser"></i>Clear</button>
                                    <button class="btn btn-primary" id="fund-save"><i class="bi bi-check2"></i><span>Save year</span></button>
                                </div>
                            </fieldset>
                        </form>

                        <div class="rs-head mt-4">
                            <div class="q-group"><span class="q-group-icon"><i class="bi bi-cash-coin"></i></span><span>Saved years</span></div>
                            <span class="rs-count" data-count="funds">0</span>
                        </div>
                        <div id="fund-list" class="rs-list"></div>

                        {{-- Year-wise summary of every saved year (tap a row to open that year) --}}
                        <div id="fund-years" class="fund-years d-none">
                            <div class="q-group"><span class="q-group-icon"><i class="bi bi-table"></i></span><span>Year-wise summary <span class="text-secondary fw-normal text-lowercase">(₹ lakh)</span></span></div>
                            <div class="fy-table" role="table" aria-label="Year-wise fund summary">
                                <div class="fy-tr fy-th" role="row"><span role="columnheader">Financial year</span><span role="columnheader">Received</span><span role="columnheader">Expenditure</span><span role="columnheader">Balance</span></div>
                                <div data-fy-rows></div>
                                <div class="fy-tr fy-tfoot" role="row"><span role="cell">All years</span><span role="cell" data-fy-total="r"></span><span role="cell" data-fy-total="e"></span><span role="cell" data-fy-total="b"></span></div>
                            </div>
                        </div>
                    @endif

                    {{-- ============ STEP 6: suggestions after governance questions ============ --}}
                    @if ($step === 6)
                        <div class="q-group"><span class="q-group-icon"><i class="bi bi-lightbulb"></i></span><span>Suggestions <span class="text-secondary fw-normal text-lowercase">(optional · up to {{ config('inspection.max_suggestions') }})</span></span></div>
                        <div id="suggestions" data-url="{{ route('inspections.suggestions', $inspection) }}">
                            @php $sug = $inspection->remarks->where('type', 'suggestion')->pluck('body')->values(); @endphp
                            @for ($i = 0; $i < config('inspection.max_suggestions'); $i++)
                                <div class="sug-row"><span class="sug-no">{{ $i + 1 }}</span>
                                    <input class="form-control" maxlength="500" value="{{ $sug[$i] ?? '' }}" placeholder="Suggestion {{ $i + 1 }}" data-suggestion aria-label="Suggestion {{ $i + 1 }}"></div>
                            @endfor
                        </div>
                    @endif

                    {{-- ============ STEP 7: Photographs ============ --}}
                    @if ($step === $lastStep)
                        <div class="photo-note"><i class="bi bi-info-circle"></i><span>Photos are resized automatically (JPG, JPEG or PNG; up to 1600 px, {{ \App\Support\FileSize::human(config('inspection.evidence.photo_max_kb')) }}) and stamped with UDISE, school, date, time and location. Avoid close-ups of children.</span></div>
                        <div class="photo-slots">
                            @foreach ($mandatory as $cat => $min)
                                <div class="photo-slot" data-req-cat="{{ $cat }}" data-min="{{ $min }}">
                                    <div class="photo-slot-head">
                                        <div class="photo-slot-title"><i class="bi bi-circle me-1"></i><span>{{ $catLabels[$cat] ?? $cat }} <span class="req">*</span><small>Required · at least {{ $min }}</small></span></div>
                                        <div class="photo-slot-actions">
                                            <button type="button" class="btn btn-sm btn-soft-primary" data-camera data-category="{{ $cat }}" aria-label="Take photo"><i class="bi bi-camera"></i><span>Camera</span></button>
                                            <button type="button" class="btn btn-sm btn-light" data-gallery data-category="{{ $cat }}" aria-label="Upload from gallery (JPG, JPEG or PNG)" title="JPG, JPEG or PNG photo, max {{ \App\Support\FileSize::human(config('inspection.evidence.photo_max_kb')) }}"><i class="bi bi-images"></i><span>Gallery</span></button>
                                        </div>
                                    </div>
                                    <div class="photo-grid" data-photo-grid data-category="{{ $cat }}"></div>
                                </div>
                            @endforeach
                        </div>

                        <div class="q-group"><span class="q-group-icon"><i class="bi bi-images"></i></span><span>Additional photographs <span class="text-secondary fw-normal text-lowercase">(optional · up to {{ config('inspection.evidence.max_photos') }} in total)</span></span></div>
                        <div class="photo-grid mb-2" data-photo-grid data-extra>
                            <button type="button" class="photo-add" data-camera data-category-picker><i class="bi bi-camera"></i>Camera</button>
                            <button type="button" class="photo-add" data-gallery data-category="other" title="JPG, JPEG or PNG photo, max {{ \App\Support\FileSize::human(config('inspection.evidence.photo_max_kb')) }}"><i class="bi bi-images"></i>Gallery</button>
                        </div>

                        <div class="q-group"><span class="q-group-icon"><i class="bi bi-paperclip"></i></span><span>Supporting documents <span class="text-secondary fw-normal">(optional · PDF/JPG/PNG · max 5 MB · up to {{ config('inspection.evidence.max_documents') }})</span></span></div>
                        <div class="list-card border rounded-3 mb-2" id="doc-list"></div>
                        <label class="btn btn-soft-primary btn-sm"><i class="bi bi-paperclip"></i>Attach document
                            <input type="file" id="doc-input" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="d-none"></label>

                        {{-- 28-11-2026: Declaration section, the last part of the form, only when step 1 says there is no internet (NET_01 = Yes) --}}
                        @php $declQs = collect($questions)->filter(fn ($q) => \App\Questionnaire\InspectionValidator::visible($q, $answers))->values(); @endphp
                        @if ($declQs->isNotEmpty())
                            <section class="decl-card mt-4" id="declaration">
                                <div class="q-group"><span class="q-group-icon"><i class="bi bi-pen"></i></span><span>Declaration <span class="text-secondary fw-normal">(no internet at the school · required)</span></span></div>
                                <ol class="decl-steps text-sm">
                                    <li><b>Download the declaration form.</b> It holds everything you entered in this inspection, the declaration and the signature boxes.</li>
                                    <li>Print it, sign it, and get it <b>signed and sealed by the Block / District officer</b>.</li>
                                    <li>Scan the signed form as a <b>PDF</b>, tick <b>I declare</b> below and attach the PDF.</li>
                                </ol>
                                @foreach ($declQs as $i => $q)
                                    @include('inspections.partials.question', ['q' => $q, 'n' => $i + 1])
                                @endforeach
                            </section>
                        @endif
                    @endif

                    <input type="file" id="gallery-input" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="d-none">
                </div>
            </div>

            <div class="action-bar">
                @if ($step > 1)
                    <a href="{{ route('inspections.step', [$inspection, $step - 1]) }}" class="btn btn-light action-back"><i class="bi bi-arrow-left"></i><span class="d-none d-sm-inline">Back</span></a>
                @endif
                <div class="action-status">
                    @php $left = count($progress['missing'][$step] ?? []); @endphp
                    <span id="step-missing" class="{{ $left ? '' : 'is-done' }}">{{ $left ? $left.' left in this step' : 'Step complete' }}</span>
                </div>
                @if ($step < $lastStep)
                    <a href="{{ route('inspections.step', [$inspection, $step + 1]) }}" class="btn btn-primary action-next" data-next
                       @if ($step === 2) data-step3-href="{{ route('inspections.step', [$inspection, 3]) }}" data-step4-href="{{ route('inspections.step', [$inspection, 4]) }}" @endif>Next<i class="bi bi-arrow-right"></i></a>
                @else
                    <a href="{{ route('inspections.review', $inspection) }}" class="btn btn-primary action-next" data-next><i class="bi bi-flag"></i>Review</a>
                @endif
            </div>

            @if ($inspection->status->value === 'draft')
                <div class="text-center mt-3">
                    <button class="btn btn-link btn-sm text-danger" data-bs-toggle="modal" data-bs-target="#cancelModal"><i class="bi bi-trash"></i>Cancel this draft</button>
                </div>
            @endif
        </div>
    </div>

    {{-- Unanswered items when leaving a step --}}
    <div class="modal fade" id="missingModal" tabindex="-1" aria-labelledby="missing-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm-wide"><div class="modal-content missing-modal">
            <div class="modal-body">
                <div class="missing-icon"><i class="bi bi-list-check"></i></div>
                <h5 class="modal-title text-center mb-1" id="missing-title"><span id="missing-count">0</span> item(s) still to fill</h5>
                <p class="text-center text-secondary text-sm mb-2">You can continue and come back later. All items are needed before you submit.</p>
                <ul class="missing-list" id="missing-list"></ul>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light flex-fill" data-missing-continue>Continue anyway</button>
                <button type="button" class="btn btn-primary flex-fill" data-missing-show><i class="bi bi-search"></i>Show me</button>
            </div>
        </div></div>
    </div>

    {{-- Cancel draft modal --}}
    <div class="modal fade" id="cancelModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form method="POST" action="{{ route('inspections.cancel', $inspection) }}" class="modal-content">
            @csrf
            <div class="modal-header border-0"><h5 class="modal-title">Cancel draft?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body pt-0"><label class="form-label" for="cancel_reason">Reason</label><input id="cancel_reason" name="reason" class="form-control" required maxlength="255"></div>
            <div class="modal-footer border-0"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep draft</button><button class="btn btn-danger">Cancel draft</button></div>
        </form></div>
    </div>

    @include('inspections.partials.camera', ['photoCategories' => $photoCategories])

    @push('scripts')
        <script>window.SI = {!! json_encode($clientConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!};</script>
        @vite(['resources/js/wizard.js', 'resources/js/camera.js'])
    @endpush
</x-layouts.app>
