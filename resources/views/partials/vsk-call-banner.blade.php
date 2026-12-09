{{-- 09-12-2026: a video call (VSK ↔ CRCC) is open to join now: shown on every page but Video Calls --}}
@php $other = $call->otherParty(auth()->user()); @endphp
<div class="call-banner" role="status">
    <span class="call-dot" aria-hidden="true"></span>
    <i class="bi {{ $call->platformIcon() }}" aria-hidden="true"></i>
    <span class="flex-grow-1 min-w-0">Video call with <b>{{ $other?->name }}</b> is open now <span class="text-nowrap">({{ $call->platformLabel() }} · {{ $call->scheduled_at->format('H:i') }})</span></span>
    <a href="{{ route('vsk-calls.join', $call) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success" data-no-loader><i class="bi bi-box-arrow-up-right"></i>Join</a>
    <a href="{{ route('vsk-calls.index') }}" class="btn btn-sm btn-light">Video Calls</a>
</div>
