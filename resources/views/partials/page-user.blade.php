{{-- 25-11-2026, one user per browser (session-guard.js): who this page belongs to; a guest page says so --}}
@if ($pageUser = auth()->user())
    <meta name="si-user" content="{{ \App\Support\PageUser::token($pageUser) }}">
    {{-- base64, so the officer's own name is never page text (own-name rule, 25-11-2026) --}}
    <meta name="si-user-name" content="{{ base64_encode($pageUser->name) }}">
    {{-- 04-12-2026: the "my location" pin on the maps shows the officer's photo (map-common.js), initials when there is none --}}
    <meta name="si-user-photo" content="{{ $pageUser->photoUrl() }}">
    <meta name="si-user-initials" content="{{ $pageUser->initials() }}">
@else
    <meta name="si-guest" content="1">
@endif
<meta name="si-login-url" content="{{ route('login') }}">
