{{--
    09-12-2026 (user request "Clusters & CRCCs: Inspections opens a popup list"): the last CRCC inspections of a cluster or a
    block (VskController::inspectionsPopup), loaded into #vsk-insp-modal by vsk-calls.js. Verify / Report for submitted ones.
--}}
@php
    use App\Enums\InspectionStatus as IS;
    $stTone = [IS::Draft->value => ['badge-soft-warning', 'In progress'], IS::Submitted->value => ['badge-soft-success', 'Submitted'],
        IS::Unlocked->value => ['badge-soft-primary', 'Unlocked']];
@endphp
@if ($rows->isEmpty())
    <div class="text-center py-4 text-secondary"><i class="bi bi-clipboard-x fs-2 d-block mb-2"></i>No CRCC inspection here yet.</div>
@else
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 vsk-insp-table">
            <thead><tr><th>Date</th><th>School</th><th>CRCC</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    @php $sv = $r->status instanceof IS ? $r->status->value : (string) $r->status; $done = in_array($sv, [IS::Submitted->value, IS::Unlocked->value], true); @endphp
                    <tr>
                        <td class="text-nowrap">{{ $r->inspection_date?->format('d-m-Y') }}</td>
                        <td><div class="fw-semibold">{{ $r->school_name }}</div><div class="text-xs text-secondary">{{ $r->school_udise }}</div>@include('vsk.partials.insp-distance', ['insp' => $r, 'radius' => $startRadius])</td>
                        <td class="text-sm">{{ $r->officer_name }}</td>
                        <td class="text-nowrap">
                            <span class="badge-soft {{ $stTone[$sv][0] ?? 'badge-soft-secondary' }}">{{ $stTone[$sv][1] ?? ucfirst($sv) }}</span>
                            @if ($done)
                                @if ((int) $r->verified)<span class="badge-soft badge-soft-success ms-1"><i class="bi bi-patch-check-fill"></i> Verified</span>
                                @else<span class="badge-soft badge-soft-danger ms-1">To verify</span>@endif
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if ($done)
                                <a href="{{ route('verifications.edit', $r) }}" class="btn btn-sm {{ (int) $r->verified ? 'btn-light' : 'btn-primary' }}"><i class="bi bi-patch-check"></i>{{ (int) $r->verified ? 'View' : 'Verify' }}</a>
                                <a href="{{ route('inspections.show', $r) }}" class="btn btn-sm btn-light" title="Open the inspection report"><i class="bi bi-file-earmark-text"></i><span class="d-none d-lg-inline">Inspection report</span></a>
                            @else
                                <span class="text-xs text-secondary">Being inspected</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
<div class="text-end mt-3"><a href="{{ $fullList }}" class="btn btn-sm btn-soft-primary"><i class="bi bi-box-arrow-up-right"></i>Open the full list</a></div>
