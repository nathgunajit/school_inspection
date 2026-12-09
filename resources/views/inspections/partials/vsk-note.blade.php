{{-- 09-12-2026: one VSK follow-up note; its author (a VSK user who may still write notes here) edits or deletes it --}}
@php $own = $canVsk && $n->user_id === auth()->id(); @endphp
<div class="vsk-note bg-light rounded-3 p-2 mb-2">
    <div class="text-sm" style="white-space: pre-line">{{ $n->body }}</div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-1">
        <span class="text-xs text-secondary"><i class="bi bi-headset me-1"></i>{{ $n->user_id === auth()->id() ? 'You' : $n->author?->name }} (VSK) · {{ $n->created_at->format('d-m-Y H:i') }}@if ($n->updated_at->gt($n->created_at)) · edited @endif</span>
        @if ($own)
            <span class="d-flex gap-1">
                <button type="button" class="btn btn-sm btn-link py-0" data-bs-toggle="collapse" data-bs-target="#vsk-edit-{{ $n->id }}" aria-expanded="false" aria-controls="vsk-edit-{{ $n->id }}">Edit</button>
                <form method="POST" action="{{ route('vsk-notes.destroy', $n) }}" data-confirm="Delete this note?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger py-0">Delete</button></form>
            </span>
        @endif
    </div>
    @if ($own)
        <form method="POST" action="{{ route('vsk-notes.update', $n) }}" class="collapse mt-2" id="vsk-edit-{{ $n->id }}">
            @csrf @method('PUT')
            <label class="visually-hidden" for="vsk-e-{{ $n->id }}">Edit note</label>
            <textarea id="vsk-e-{{ $n->id }}" name="body" rows="2" maxlength="2000" class="form-control mb-2" required>{{ $n->body }}</textarea>
            <div class="text-end"><button class="btn btn-sm btn-primary">Save</button></div>
        </form>
    @endif
</div>
