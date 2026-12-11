{{-- 09-12-2026 (user request "VSK user and name also"): the other person on a video call: type badge (VSK / CRCC, in the user-type colour) and name; :online shows the green "Online now" dot (App\Support\UserPresence) --}}
@props(['user', 'cluster' => null, 'online' => false])
@if ($user)
    <span {{ $attributes->merge(['class' => 'call-party']) }}>
        <span class="lvl-badge lvl-{{ $user->level->tone() }}"><i class="bi {{ $user->level->icon() }}" aria-hidden="true"></i>{{ \App\Models\VskCall::roleOf($user) }}</span>
        <span class="fw-semibold">{{ $user->name }}</span>@if ($online)<span class="online-chip" title="Signed in now"><span class="online-dot" aria-hidden="true"></span>Online</span>@endif @if ($cluster)<span class="text-secondary fw-normal text-sm"> · {{ $cluster }}</span>@endif
    </span>
@endif
