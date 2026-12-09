{{--
    09-12-2026: VSK Inspection Verification form (VerificationController::edit). The CRCC's filed inspection, section by
    section: each item Correct / Not correct / Not checked (Not correct: the right value + a remark); the extra
    verification questions (VER_xx, TLM used / which TLM...); the result and an overall remark. Save draft at any time;
    Submit checks everything. resources/js/verification.js: show / hide the fix boxes and extra questions, "all correct"
    per section, progress. The inspection itself is never changed.
--}}
@php
    use App\Verification\VerificationDefinition as VD;
    $checks = $v->exists ? $v->checks() : [];
    $extra = $v->exists ? $v->extraAnswers() : [];
    $total = count(VD::itemKeys($sections));
    $callSel = $v->call ? $v->call->getRouteKey() : $callKey;
@endphp
<x-layouts.app title="Verify inspection">
    <form method="POST" action="{{ route('verifications.save', $inspection) }}" data-verify-form novalidate>
        @csrf @method('PUT')

        <section class="card rp-card mb-3">
            <div class="rp-card-head"><span class="rp-card-icon tone-green"><i class="bi bi-patch-check"></i></span>
                <h3><small>VSK</small>Inspection Verification</h3>
                <span class="rp-count">{{ $v->exists ? 'Draft' : 'New' }}</span></div>
            <div class="rp-card-body">
                <div class="row g-3 align-items-center">
                    <div class="col-md-7">
                        <div class="fw-semibold">{{ $inspection->school?->name }} <span class="text-secondary fw-normal text-sm">({{ $inspection->school?->udise_code }})</span></div>
                        <div class="text-sm text-secondary">{{ $inspection->cluster?->label }} · {{ $inspection->block?->label }} · Inspected {{ $inspection->inspection_date?->format('d-m-Y') }}</div>
                        <div class="mt-1"><x-call-party :user="$inspection->officer" /></div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label text-sm mb-1" for="vf-call">Verified on the video call <span class="opt">optional</span></label>
                        <select id="vf-call" name="call" class="form-select">
                            <option value="">Not linked to a call</option>
                            @foreach ($calls as $c)
                                <option value="{{ $c->getRouteKey() }}" @selected($callSel === $c->getRouteKey())>{{ $c->scheduled_at->format('d-m-Y H:i') }} · {{ $c->platformLabel() }} · {{ \App\Models\VskCall::STATUSES[$c->status] ?? $c->status }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="text-xs text-secondary mt-3 mb-0"><i class="bi bi-lock me-1"></i>Check each item with the CRCC (on the call, from the photos or the registers). Your verification is kept separately: the CRCC's inspection is <b>not changed</b>.</p>
                <a href="{{ route('inspections.show', $inspection) }}" class="btn btn-sm btn-light mt-2"><i class="bi bi-file-earmark-text"></i>Open the report</a>
            </div>
        </section>

        @if ($errors->any())
            <div class="alert alert-danger text-sm" role="alert"><i class="bi bi-exclamation-triangle me-1"></i>
                {{ $errors->first('items') ?: 'Some answers are missing.' }} Items to fix are marked in red.</div>
        @endif

        {{-- Sections of the filed inspection --}}
        @foreach ($sections as $sk => $sec)
            @php $open = $loop->first || collect(array_keys($sec['items']))->contains(fn ($k) => $errors->has('item.'.$k.'.status') || $errors->has('item.'.$k.'.remark')); @endphp
            <section class="card mb-3" data-vf-section>
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-link p-0 text-start text-decoration-none fw-semibold flex-grow-1" data-bs-toggle="collapse" data-bs-target="#vf-{{ $sk }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="vf-{{ $sk }}">
                        <i class="bi {{ $sec['icon'] }} me-1 text-primary"></i>{{ $sec['title'] }}
                        <span class="badge rounded-pill text-bg-light border ms-1" data-vf-count>{{ count($sec['items']) }}</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-soft-success" data-vf-all-correct="#vf-{{ $sk }}"><i class="bi bi-check2-all"></i>All correct</button>
                </div>
                <div class="collapse {{ $open ? 'show' : '' }}" id="vf-{{ $sk }}">
                    <div class="card-body py-1">
                        @foreach ($sec['items'] as $k => $it)
                            @php
                                $id = 'vf-'.md5($k);
                                $c = $checks[$k] ?? null;
                                $st = $c?->status;
                                $bad = $errors->has('item.'.$k.'.status') || $errors->has('item.'.$k.'.remark');
                            @endphp
                            <div class="vf-row {{ $st ? 'is-'.$st : '' }} {{ $bad ? 'border-start border-3 border-danger ps-2' : '' }}" data-vf-row>
                                <div class="d-flex flex-wrap align-items-start gap-2">
                                    @if (! empty($it['photo']))
                                        <a href="{{ route('evidence.show', $it['photo']) }}" target="_blank" rel="noopener" data-no-loader class="flex-shrink-0">
                                            <img src="{{ route('evidence.show', [$it['photo'], 'size' => 'thumb']) }}" alt="{{ $it['label'] }}" width="72" height="54" class="rounded object-fit-cover" loading="lazy" decoding="async"></a>
                                    @endif
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="text-sm">{{ $it['label'] }}</div>
                                        <div class="vf-filed text-sm">{{ $it['filed'] }}</div>
                                    </div>
                                    <div class="vf-toggle" role="radiogroup" aria-label="Check: {{ $it['label'] }}">
                                        <input type="radio" class="btn-check" name="item[{{ $k }}][status]" id="{{ $id }}-c" value="correct" @checked($st === 'correct')>
                                        <label class="btn btn-outline-success vf-ok" for="{{ $id }}-c" title="Correct"><i class="bi bi-check-lg"></i><span class="visually-hidden">Correct</span></label>
                                        <input type="radio" class="btn-check" name="item[{{ $k }}][status]" id="{{ $id }}-x" value="incorrect" @checked($st === 'incorrect')>
                                        <label class="btn btn-outline-danger vf-bad" for="{{ $id }}-x" title="Not correct"><i class="bi bi-x-lg"></i><span class="visually-hidden">Not correct</span></label>
                                        <input type="radio" class="btn-check" name="item[{{ $k }}][status]" id="{{ $id }}-n" value="not_checked" @checked($st === 'not_checked')>
                                        <label class="btn btn-outline-secondary vf-na" for="{{ $id }}-n" title="Not checked"><i class="bi bi-dash-lg"></i><span class="visually-hidden">Not checked</span></label>
                                    </div>
                                </div>
                                <div class="vf-fix row g-2" data-vf-fix @if ($st !== 'incorrect') hidden @endif>
                                    @unless (str_starts_with($k, 'photo:') || str_starts_with($k, 'absent:') || str_starts_with($k, 'class:'))
                                        <div class="col-md-5">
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
                                    @endunless
                                    <div class="col">
                                        <label class="form-label text-xs mb-1" for="{{ $id }}-r">What is not correct</label>
                                        <input id="{{ $id }}-r" name="item[{{ $k }}][remark]" class="form-control form-control-sm @error('item.'.$k.'.remark') is-invalid @enderror" maxlength="{{ VD::REMARK_MAX }}" value="{{ $c?->remark }}" placeholder="What the CRCC / the photo / the register shows">
                                        @error('item.'.$k.'.remark')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endforeach

        {{-- Extra verification questions --}}
        <section class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-question-circle me-1 text-primary"></i>Verification questions <span class="text-secondary fw-normal text-sm">ask the CRCC</span></div>
            <div class="card-body">
                @foreach (VD::extra() as $code => $q)
                    @php $val = $extra[$code] ?? null; $eid = 'vx-'.$code; @endphp
                    <div class="mb-3" data-vf-extra="{{ $code }}" @if (! empty($q['show_if'])) data-show-if="{{ $q['show_if'][0] }}" data-show-values="{{ implode(',', $q['show_if'][1]) }}" @if (! VD::shown($q, $extra)) hidden @endif @endif>
                        @if ($q['type'] === 'radio')
                            <div class="form-label text-sm mb-1 {{ $errors->has('extra.'.$code) ? 'text-danger' : '' }}">{{ $q['label'] }}</div>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($q['options'] as $ok => $ol)
                                    <input type="radio" class="btn-check" name="extra[{{ $code }}]" id="{{ $eid }}-{{ $ok }}" value="{{ $ok }}" @checked($val === $ok)>
                                    <label class="btn btn-sm btn-outline-primary" for="{{ $eid }}-{{ $ok }}">{{ $ol }}</label>
                                @endforeach
                            </div>
                        @elseif ($q['type'] === 'multi')
                            <div class="form-label text-sm mb-1 {{ $errors->has('extra.'.$code) ? 'text-danger' : '' }}">{{ $q['label'] }}</div>
                            @if (! empty($q['hint']))<div class="text-xs text-secondary mb-1">{{ $q['hint'] }}</div>@endif
                            @if ($tlm)
                                <div class="row row-cols-1 row-cols-md-2 g-1">
                                    @foreach ($tlm as $tid => $tl)
                                        <div class="col"><div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="extra[{{ $code }}][]" id="{{ $eid }}-{{ $tid }}" value="{{ $tid }}" @checked(in_array((string) $tid, (array) $val, true))>
                                            <label class="form-check-label text-sm" for="{{ $eid }}-{{ $tid }}">{{ $tl }}</label>
                                        </div></div>
                                    @endforeach
                                </div>
                            @else
                                <div class="text-xs text-secondary">No TLM items in the TLM Master for this school: write them below.</div>
                            @endif
                        @elseif ($q['type'] === 'textarea')
                            <label class="form-label text-sm mb-1" for="{{ $eid }}">{{ $q['label'] }}</label>
                            <textarea id="{{ $eid }}" name="extra[{{ $code }}]" rows="2" maxlength="{{ VD::REMARK_MAX }}" class="form-control">{{ $val }}</textarea>
                        @else
                            <label class="form-label text-sm mb-1 {{ $errors->has('extra.'.$code) ? 'text-danger' : '' }}" for="{{ $eid }}">{{ $q['label'] }}</label>
                            <input id="{{ $eid }}" name="extra[{{ $code }}]" type="{{ $q['type'] === 'date' ? 'date' : 'text' }}" maxlength="{{ VD::VALUE_MAX }}" class="form-control" value="{{ $val }}" style="max-width: {{ $q['type'] === 'date' ? '12rem' : '100%' }}">
                        @endif
                        @error('extra.'.$code)<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Result --}}
        <section class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-flag me-1 text-primary"></i>Result</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-2">
                    @foreach (VD::RESULTS as $rk => $rl)
                        <input type="radio" class="btn-check" name="result" id="vr-{{ $rk }}" value="{{ $rk }}" @checked($v->result === $rk)>
                        <label class="btn btn-outline-{{ ['verified' => 'success', 'verified_with_corrections' => 'warning', 'not_verified' => 'danger'][$rk] }}" for="vr-{{ $rk }}"><i class="bi {{ VD::RESULT_ICONS[$rk] }}"></i>{{ $rl }}</label>
                    @endforeach
                </div>
                @error('result')<div class="text-danger text-sm mb-2">{{ $message }}</div>@enderror
                <label class="form-label text-sm mb-1" for="vr-remark">Overall remark <span class="opt">needed unless Verified</span></label>
                <textarea id="vr-remark" name="overall_remark" rows="3" maxlength="2000" class="form-control @error('overall_remark') is-invalid @enderror" placeholder="What was found, what the CRCC must correct, by when…">{{ $v->overall_remark }}</textarea>
                @error('overall_remark')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </section>

        <div class="vf-bar">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="flex-grow-1" style="min-width: 10rem">
                    <div class="text-xs text-secondary mb-1"><span data-vf-done>0</span> of {{ $total }} items checked</div>
                    <div class="progress vf-progress" role="progressbar" aria-label="Items checked"><div class="progress-bar bg-success" data-vf-bar style="width: 0%"></div></div>
                </div>
                <button class="btn btn-light" name="action" value="save"><i class="bi bi-floppy"></i>Save draft</button>
                <button class="btn btn-primary" name="action" value="submit"><i class="bi bi-send-check"></i>Submit</button>
            </div>
        </div>
    </form>
    @push('scripts')
        @vite('resources/js/verification.js')
    @endpush
</x-layouts.app>
