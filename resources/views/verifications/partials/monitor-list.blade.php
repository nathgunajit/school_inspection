{{-- 10-12-2026: a verification's class monitoring rows, read only. $rows (InspectionVerification::monitorRows()), $tlm (VD::tlmOptions()). --}}
@php use App\Verification\VerificationDefinition as VD; @endphp
<ul class="vf-mon-list">
    @foreach ($rows as $r)
        @php $cal = $r['calendar'] ?? null; @endphp
        <li>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="vf-mon-no">{{ $loop->iteration }}</span>
                <b class="text-sm">{{ VD::rowTitle($r) }}</b>
                @if ($cal)
                    <span class="badge-soft {{ ['yes' => 'badge-soft-success', 'partly' => 'badge-soft-warning', 'no' => 'badge-soft-danger'][$cal] ?? '' }} ms-auto"><i class="bi bi-calendar3 me-1"></i>Academic Calendar: {{ VD::CALENDAR[$cal] ?? $cal }}</span>
                @endif
            </div>
            <dl class="vf-mon-dl">
                <dt>Lesson</dt><dd>{{ $r['lesson'] ?: '—' }}</dd>
                <dt>TLM</dt><dd>{{ VD::rowTlm($r, $tlm) }}</dd>
                @if (filled($r['recommend'] ?? null))<dt>Recommendation</dt><dd style="white-space: pre-line">{{ $r['recommend'] }}</dd>@endif
            </dl>
        </li>
    @endforeach
</ul>
