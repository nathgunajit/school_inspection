{{--
    09-12-2026: VSK follow-up on a CRCC inspection. Everyone who can see the report reads the notes; a VSK user of the
    district (policy vskNote) adds a general remark and details on the questions answered No, and edits / deletes their
    own notes. The inspection's own answers and remarks are never changed. Needs $vskNotes, $vskQuestions, $inspection.
--}}
@php
    $canVsk = auth()->user()->can('vskNote', $inspection);
    $byCode = $vskNotes->groupBy(fn ($n) => $n->question_code ?? '_');
@endphp
@if ($canVsk || $vskNotes->isNotEmpty())
<section class="card rp-card mb-4" id="rp-vsk">
    <div class="rp-card-head"><span class="rp-card-icon tone-orange"><i class="bi bi-headset"></i></span><h3><small>VSK</small>Follow-up</h3>
        <span class="rp-count">{{ $vskNotes->count() }} note(s)</span></div>
    <div class="rp-card-body">
        <p class="text-xs text-secondary mb-3"><i class="bi bi-lock me-1"></i>Notes by the VSK (Vidya Samiksha Kendra) after talking to the CRCC. The inspection itself is not changed.</p>

        {{-- General remarks --}}
        <h4 class="h6 mb-2">General remarks</h4>
        @foreach ($byCode->get('_', collect()) as $n)
            @include('inspections.partials.vsk-note', ['n' => $n, 'canVsk' => $canVsk])
        @endforeach
        @if ($canVsk)
            <form method="POST" action="{{ route('vsk-notes.store', $inspection) }}" class="mb-3">
                @csrf
                <label class="form-label text-sm mb-1" for="vsk-general">Add a remark</label>
                <textarea id="vsk-general" name="body" rows="2" maxlength="2000" class="form-control mb-2" required placeholder="What the CRCC said, the action agreed, the date to check again…"></textarea>
                <div class="text-end"><button class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i>Add remark</button></div>
            </form>
        @elseif ($byCode->get('_', collect())->isEmpty())
            <div class="text-sm text-secondary mb-3">No general remark.</div>
        @endif

        {{-- Questions answered No --}}
        <h4 class="h6 mb-2 mt-3">Questions answered No <span class="text-secondary fw-normal text-sm">({{ count($vskQuestions) }})</span></h4>
        @forelse ($vskQuestions as $code => $q)
            @php $notes = $byCode->get($code, collect()); @endphp
            @continue(! $canVsk && $notes->isEmpty())
            <div class="vsk-q border rounded-3 p-2 mb-2">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div class="text-sm fw-semibold">{{ $q['label'] }}</div>
                    <span class="badge-soft badge-soft-danger">{{ $q['answer'] }}</span>
                </div>
                @foreach ($notes as $n)
                    @include('inspections.partials.vsk-note', ['n' => $n, 'canVsk' => $canVsk])
                @endforeach
                @if ($canVsk)
                    <button type="button" class="btn btn-sm btn-link px-0" data-bs-toggle="collapse" data-bs-target="#vsk-add-{{ $code }}" aria-expanded="false" aria-controls="vsk-add-{{ $code }}"><i class="bi bi-plus-lg"></i>Add detail</button>
                    <form method="POST" action="{{ route('vsk-notes.store', $inspection) }}" class="collapse" id="vsk-add-{{ $code }}">
                        @csrf
                        <input type="hidden" name="question_code" value="{{ $code }}">
                        <label class="form-label text-sm mb-1" for="vsk-b-{{ $code }}">Detail for "{{ $q['label'] }}"</label>
                        <textarea id="vsk-b-{{ $code }}" name="body" rows="2" maxlength="2000" class="form-control mb-2" required placeholder="Reason, action agreed, by when…"></textarea>
                        <div class="text-end"><button class="btn btn-sm btn-primary">Save detail</button></div>
                    </form>
                @endif
            </div>
        @empty
            <div class="text-sm text-secondary">No question was answered No.</div>
        @endforelse
    </div>
</section>
@endif
