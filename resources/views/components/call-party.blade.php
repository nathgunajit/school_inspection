{{-- 09-12-2026 (user request "VSK user and name also"): the other person on a video call: type badge (VSK / CRCC, in the user-type colour) and name --}}
@props(['user', 'cluster' => null])
@if ($user)
    <span {{ $attributes->merge(['class' => 'call-party']) }}>
        <span class="lvl-badge lvl-{{ $user->level->tone() }}"><i class="bi {{ $user->level->icon() }}" aria-hidden="true"></i>{{ \App\Models\VskCall::roleOf($user) }}</span>
        <span class="fw-semibold">{{ $user->name }}</span>@if ($cluster)<span class="text-secondary fw-normal text-sm"> · {{ $cluster }}</span>@endif
    </span>
@endif
