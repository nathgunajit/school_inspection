{{-- 09-12-2026 (user request "send the link"): Send on WhatsApp to the other person on $call, as $me (the message: time, platform, agenda, join link) --}}
@php $to = $call->otherParty($me); @endphp
@if ($to?->mobile && $call->vsk_user_id === $me->id){{-- the VSK books, so the VSK sends the link --}}
    <a href="{{ $call->whatsappUrl($to, $me) }}" target="_blank" rel="noopener" class="btn btn-sm btn-soft-success" data-no-loader title="Send the call link to {{ $to->name }} on WhatsApp"><i class="bi bi-whatsapp"></i>Send link</a>
@endif
